<?php

namespace App\Http\Controllers\Staff;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\StudentWhitelist;
use App\Services\StudentWhitelistService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentWhitelistController extends Controller
{
    public function index(Request $request): View
    {
        $this->registrar();

        $students = $this->filtered($request)
            ->orderBy('student_id')
            ->paginate(50)
            ->withQueryString();

        return view('staff.student-whitelist', [
            'students' => $students,
            'totalCount' => StudentWhitelist::query()->count(),
            'search' => $request->string('q')->toString(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->registrar();

        $students = $this->filtered($request)->orderBy('student_id')->get();

        return response()->streamDownload(function () use ($students): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['student_id', 'first_name', 'middle_name', 'last_name', 'email', 'contact_number']);
            foreach ($students as $student) {
                fputcsv($out, [
                    $student->student_id,
                    $student->first_name,
                    $student->middle_name,
                    $student->last_name,
                    $student->email,
                    $student->contact_number,
                ]);
            }
            fclose($out);
        }, 'student-list.csv', ['Content-Type' => 'text/csv']);
    }

    public function preview(Request $request, StudentWhitelistService $service): RedirectResponse
    {
        $this->registrar();

        $request->validate([
            'csv' => ['required', 'file', 'extensions:csv,txt,xlsx', 'max:5120'],
        ], [
            'csv.required' => 'Please choose a file to upload.',
            'csv.extensions' => 'Please upload an Excel Workbook or a CSV file.',
        ]);

        $this->forgetPreview();

        try {
            $summary = $service->preview($request->file('csv'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['csv' => $e->getMessage()]);
        }

        $file = $request->file('csv');
        $token = Str::random(40);
        $extension = strtolower($file->getClientOriginalExtension() ?: 'csv');
        $path = $file->storeAs('student-list-previews', $token.'.'.$extension, 'local');

        $request->session()->put('student_list_preview', [
            'token' => $token,
            'path' => $path,
            'name' => $file->getClientOriginalName(),
            'added' => $summary['added'],
            'updated' => $summary['updated'],
            'skipped' => $summary['skipped'],
            'rows' => array_slice($summary['rows'], 0, 30),
            'row_count' => count($summary['rows']),
        ]);

        return redirect()->route('staff.students.preview.show');
    }

    public function showPreview(Request $request): View|RedirectResponse
    {
        $this->registrar();

        $preview = $request->session()->get('student_list_preview');
        if (! is_array($preview) || ! Storage::disk('local')->exists($preview['path'] ?? '')) {
            return redirect()
                ->route('staff.students.index')
                ->withErrors(['csv' => 'That file preview expired. Choose the file again.']);
        }

        return view('staff.student-whitelist-preview', ['preview' => $preview]);
    }

    public function store(Request $request, StudentWhitelistService $service): RedirectResponse
    {
        $this->registrar();

        if ($request->hasFile('csv')) {
            $request->validate([
                'csv' => ['required', 'file', 'extensions:csv,txt,xlsx', 'max:5120'],
            ], [
                'csv.required' => 'Please choose a file to upload.',
                'csv.extensions' => 'Please upload an Excel Workbook or a CSV file.',
            ]);

            return $this->finishImport($service, $request->file('csv'));
        }

        $preview = $request->session()->get('student_list_preview');
        $token = $request->string('preview_token')->toString();

        if (! is_array($preview) || ! hash_equals((string) ($preview['token'] ?? ''), $token)) {
            return redirect()
                ->route('staff.students.index')
                ->withErrors(['csv' => 'That file preview expired. Choose the file again.']);
        }

        $absolute = Storage::disk('local')->path($preview['path']);
        $upload = new UploadedFile($absolute, $preview['name'], null, null, true);

        return $this->finishImport($service, $upload);
    }

    public function destroy(StudentWhitelist $student): RedirectResponse
    {
        $this->registrar();

        $label = $student->student_id;
        $student->delete();

        return back()->with('status', "Removed {$label} from the student list.");
    }

    private function finishImport(StudentWhitelistService $service, UploadedFile $upload): RedirectResponse
    {
        try {
            $summary = $service->import($upload);
        } catch (InvalidArgumentException $e) {
            $this->forgetPreview();

            return redirect()
                ->route('staff.students.index')
                ->withErrors(['csv' => $e->getMessage()]);
        }

        $this->forgetPreview();

        $message = sprintf(
            'Upload complete: %d added, %d updated, %d skipped. Existing students were kept.',
            $summary['added'],
            $summary['updated'],
            $summary['skipped']
        );

        return redirect()->route('staff.students.index')->with('status', $message);
    }

    private function filtered(Request $request): Builder
    {
        return StudentWhitelist::query()
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.trim($request->string('q')->toString()).'%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('student_id', 'like', $term)
                        ->orWhere('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('email', 'like', $term);
                });
            });
    }

    private function forgetPreview(): void
    {
        $preview = session()->pull('student_list_preview');
        if (is_array($preview) && filled($preview['path'] ?? null)) {
            Storage::disk('local')->delete($preview['path']);
        }
    }

    private function registrar(): \App\Models\User
    {
        $user = auth()->user();
        if (! $user || ! $user->role->is(UserRole::Registrar)) {
            abort(403, 'Only the Registrar can manage the official student list.');
        }

        return $user;
    }
}
