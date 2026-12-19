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
        $this->authorizeSaso();

        $students = $this->filtered($request)
            ->orderBy('student_id')
            ->paginate(50)
            ->withQueryString();

        $programs = \App\Models\Program::query()->orderBy('code')->get(['id', 'code', 'name']);

        return view('staff.student-whitelist', [
            'students'        => $students,
            'totalCount'      => StudentWhitelist::query()->count(),
            'search'          => trim($request->string('q')->toString()),
            'selectedProgram' => trim($request->string('program')->toString()),
            'programs'        => $programs,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorizeSaso();

        $students = $this->filtered($request)->orderBy('student_id')->get();

        return response()->streamDownload(function () use ($students): void {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Microsoft Excel opens ñ / Ñ and accents properly
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['student_id', 'last_name', 'first_name', 'middle_name', 'gender', 'program', 'email', 'contact_number']);
            foreach ($students as $student) {
                fputcsv($out, [
                    $student->student_id,
                    $student->last_name,
                    $student->first_name,
                    $student->middle_name,
                    $student->gender,
                    $student->program,
                    $student->email,
                    $student->contact_number,
                ]);
            }
            fclose($out);
        }, 'student-list.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function storeManual(Request $request): RedirectResponse
    {
        $this->authorizeSaso();

        $attributes = $this->validateAndNormalizeStudent($request);

        StudentWhitelist::create($attributes);

        return redirect()->route('staff.students.index')
            ->with('status', "Student {$attributes['student_id']} ({$attributes['first_name']} {$attributes['last_name']}) added to the official list.");
    }

    public function updateManual(Request $request, StudentWhitelist $student): RedirectResponse
    {
        $this->authorizeSaso();

        $attributes = $this->validateAndNormalizeStudent($request, $student);

        $student->update($attributes);

        return redirect()->route('staff.students.index')
            ->with('status', "Student {$attributes['student_id']} ({$attributes['first_name']} {$attributes['last_name']}) updated.");
    }

    /**
     * Validate required student directory fields, normalize values, and guard against duplicates.
     *
     * @return array{student_id: string, first_name: string, middle_name: string, last_name: string, gender: string, program: string, email: ?string}
     */
    private function validateAndNormalizeStudent(Request $request, ?StudentWhitelist $ignoreStudent = null): array
    {
        $validated = $request->validate([
            'student_id'  => ['required', 'string', 'max:30'],
            'first_name'  => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name'   => ['required', 'string', 'max:100'],
            'gender'      => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                $normalized = strtolower(trim((string) $value));
                if (! in_array($normalized, ['male', 'female'], true)) {
                    $fail('Please select a valid gender (Male or Female).');
                }
            }],
            'program'     => ['required', 'string', 'max:100'],
            'email'       => ['nullable', 'email', 'max:255'],
        ], [
            'student_id.required' => 'Student ID is required.',
            'last_name.required'  => 'Last name is required.',
            'first_name.required' => 'First / Given name is required.',
            'gender.required'     => 'Gender is required.',
            'program.required'    => 'Program / Course is required.',
        ]);

        $normalizedId = \App\Support\StudentId::normalize($validated['student_id']);
        if ($normalizedId === null) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'student_id' => 'Student ID must follow the EVSU format YYYY-NNNNN (8 to 10 digits, e.g. 2022-10842).',
            ]);
        }

        $firstName  = \App\Support\PersonName::collapse($validated['first_name']);
        $middleName = \App\Support\PersonName::normalizeMiddle($validated['middle_name'] ?? null) ?? '';
        $lastName   = \App\Support\PersonName::collapse($validated['last_name']);
        $gender     = ucfirst(strtolower(trim($validated['gender'])));
        $program    = \App\Support\PersonName::collapse($validated['program']);
        $email      = trim($validated['email'] ?? '') ?: null;

        $duplicateIdQuery = StudentWhitelist::query()->where('student_id', $normalizedId);
        if ($ignoreStudent) {
            $duplicateIdQuery->where('id', '!=', $ignoreStudent->id);
        }

        if ($duplicateIdQuery->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'student_id' => "Student ID {$normalizedId} already exists in the official list.",
            ]);
        }

        $duplicatePerson = $this->findDuplicateIdentity(
            $firstName,
            $middleName,
            $lastName,
            $program,
            $ignoreStudent?->id,
        );

        if ($duplicatePerson) {
            $formattedName = \App\Support\PersonName::formatLastFirst(
                $duplicatePerson->first_name,
                $duplicatePerson->middle_name,
                $duplicatePerson->last_name,
            );

            throw \Illuminate\Validation\ValidationException::withMessages([
                'student_id' => "Duplicate student record: {$formattedName} ({$duplicatePerson->program}) already exists under Student ID {$duplicatePerson->student_id}.",
            ]);
        }

        return [
            'student_id'  => $normalizedId,
            'first_name'  => $firstName,
            'middle_name' => $middleName,
            'last_name'   => $lastName,
            'gender'      => $gender,
            'program'     => $program,
            'email'       => $email,
        ];
    }

    private function findDuplicateIdentity(
        string $firstName,
        string $middleName,
        string $lastName,
        string $program,
        ?int $ignoreId = null,
    ): ?StudentWhitelist {
        $norm = fn (?string $val) => mb_strtolower(\App\Support\PersonName::collapse($val), 'UTF-8');

        $targetFirst  = $norm($firstName);
        $targetMiddle = $norm(\App\Support\PersonName::normalizeMiddle($middleName));
        $targetLast   = $norm($lastName);
        $targetProg   = $norm($program);

        $candidates = StudentWhitelist::query()
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->whereRaw('LOWER(TRIM(last_name)) = ?', [$targetLast])
            ->whereRaw('LOWER(TRIM(first_name)) = ?', [$targetFirst])
            ->get();

        foreach ($candidates as $candidate) {
            $candProg = $norm($candidate->program);
            if ($candProg !== '' && $targetProg !== '' && $candProg !== $targetProg) {
                continue;
            }

            $candMiddle = $norm(\App\Support\PersonName::normalizeMiddle($candidate->middle_name));
            if ($targetMiddle === '' || $candMiddle === '' || $targetMiddle === $candMiddle) {
                return $candidate;
            }
        }

        return null;
    }

    public function preview(Request $request, StudentWhitelistService $service): RedirectResponse
    {
        $this->authorizeSaso();

        $request->validate([
            'csv' => ['required', 'file', 'extensions:csv,txt,xlsx,xls', 'max:5120'],
        ], [
            'csv.required' => 'Please choose a file to upload.',
            'csv.extensions' => 'Please upload an Excel Workbook (.xlsx) or a CSV file.',
        ]);

        $this->forgetPreview();

        try {
            $summary = $service->preview($request->file('csv'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['csv' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors([
                'csv' => 'The uploaded Excel/CSV file could not be read. Try saving it as a standard Excel Workbook (.xlsx) or CSV UTF-8 (.csv).',
            ]);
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
        $this->authorizeSaso();

        $preview = $request->session()->get('student_list_preview');
        if (! is_array($preview) || ! Storage::disk('local')->exists($preview['path'] ?? '')) {
            return redirect()->route('staff.students.index');
        }

        return view('staff.student-whitelist-preview', ['preview' => $preview]);
    }

    public function store(Request $request, StudentWhitelistService $service): RedirectResponse
    {
        $this->authorizeSaso();

        if ($request->hasFile('csv')) {
            $request->validate([
                'csv' => ['required', 'file', 'extensions:csv,txt,xlsx,xls', 'max:5120'],
            ], [
                'csv.required' => 'Please choose a file to upload.',
                'csv.extensions' => 'Please upload an Excel Workbook (.xlsx) or a CSV file.',
            ]);

            return $this->finishImport($service, $request->file('csv'));
        }

        $preview = $request->session()->get('student_list_preview');
        $token = $request->string('preview_token')->toString();

        if (! is_array($preview) || ! hash_equals((string) ($preview['token'] ?? ''), $token)) {
            return redirect()
                ->route('staff.students.index')
                ->with('status', 'This preview was already saved or has expired.');
        }

        $absolute = Storage::disk('local')->path($preview['path']);
        $upload = new UploadedFile($absolute, $preview['name'], null, null, true);

        return $this->finishImport($service, $upload);
    }

    public function destroy(StudentWhitelist $student): RedirectResponse
    {
        $this->authorizeSaso();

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
        } catch (\Throwable $e) {
            report($e);
            $this->forgetPreview();

            return redirect()
                ->route('staff.students.index')
                ->withErrors([
                    'csv' => 'The uploaded Excel/CSV file could not be imported. Try saving it as a standard Excel Workbook (.xlsx) or CSV UTF-8 (.csv).',
                ]);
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
        $search  = trim($request->string('q')->toString());
        $program = trim($request->string('program')->toString());

        $programMatch = null;
        if ($program !== '') {
            $programMatch = \App\Models\Program::query()
                ->where('code', $program)
                ->orWhere('name', $program)
                ->first(['code', 'name']);
        }

        return StudentWhitelist::query()
            ->when($search !== '', function ($q) use ($search) {
                $tokens = preg_split('/[\s,]+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                foreach ($tokens as $token) {
                    $term = '%'.$token.'%';
                    $q->where(function ($inner) use ($term) {
                        $inner->where('student_id', 'like', $term)
                            ->orWhere('first_name', 'like', $term)
                            ->orWhere('middle_name', 'like', $term)
                            ->orWhere('last_name', 'like', $term)
                            ->orWhere('program', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    });
                }
            })
            ->when($program !== '', function ($q) use ($program, $programMatch) {
                $q->where(function ($inner) use ($program, $programMatch) {
                    $inner->where('program', $program)
                        ->orWhere('program', 'like', $program.' %');

                    if ($programMatch) {
                        $inner->orWhere('program', $programMatch->code)
                            ->orWhere('program', 'like', $programMatch->code.' %')
                            ->orWhere('program', 'like', '%'.$programMatch->name.'%');
                    }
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

    private function authorizeSaso(): \App\Models\User
    {
        $user = auth()->user();
        if (! $user || ! in_array($user->role, [UserRole::SasoOfficer, UserRole::Administrator], true)) {
            abort(403, 'Only the Student Affairs and Services Office (SASO) can manage the official student list.');
        }

        return $user;
    }
}
