<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Enums\AcademicSemester;
use App\Enums\ApprovalStageStatus;
use App\Models\LoaAttachment;
use App\Models\LoaRequest;
use App\Services\CertificateOfReturnPdfGenerator;
use App\Services\LoaPdfGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LoaRequestController extends Controller
{
    public function pipeline(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        $user = auth()->user();

        if ($user->role->is(\App\Enums\UserRole::Administrator)) {
            return redirect()->route('staff.profile');
        }

        // ── Filters ───────────────────────────────────────────────────────────
        $filterStatus = $request->string('status')->toString() ?: null;
        $filterDept   = $request->integer('department_id') ?: null;
        $filterSearch = trim($request->string('search')->toString()) ?: null;

        $validStatuses = ['submitted', 'approved', 'returned', 'rejected', 'discontinued', 'overdue', 'extension'];
        if ($filterStatus && ! in_array($filterStatus, $validStatuses, true)) {
            $filterStatus = null;
        }

        // Dept Head and Program Coordinator are locked to their assigned scope
        $isDh = $user->role->is(\App\Enums\UserRole::DepartmentHead)
            || $user->role->is(\App\Enums\UserRole::ProgramCoordinator);
        if ($isDh) {
            $filterDept = null; // scope handled by scopeForUser
        }

        $baseScope = LoaRequest::query()
            ->scopeForUser($user)
            ->withoutSuperseded()
            ->when($filterDept && ! $isDh, fn ($q) => $q->where('department_id', $filterDept))
            ->when($filterSearch, fn ($q) => $q->where(function ($q2) use ($filterSearch) {
                $q2->where('full_name', 'like', "%{$filterSearch}%")
                   ->orWhere('student_id', 'like', "%{$filterSearch}%")
                   ->orWhere('control_number', 'like', "%{$filterSearch}%");
            }));

        $tabCounts = [
            'all'          => (clone $baseScope)->where('status', '!=', 'draft')->count(),
            'submitted'    => (clone $baseScope)->where('status', 'submitted')->count(),
            'approved'     => (clone $baseScope)->where('status', 'approved')->count(),
            'returned'     => (clone $baseScope)->whereNotNull('returned_at')->count(),
            'overdue'      => (clone $baseScope)->overdue()->count(),
            'rejected'     => (clone $baseScope)->where('status', 'rejected')->count(),
            'discontinued' => (clone $baseScope)->where('status', 'discontinued')->count(),
            'extension'    => (clone $baseScope)->where('is_extension', true)->where('status', '!=', 'draft')->count(),
        ];

        $loas = (clone $baseScope)
            ->with(['department', 'program', 'parentLoa', 'extensions', 'programCoordinatorActor', 'deptHeadActor', 'sasoActor', 'campusDirectorActor', 'rejectedByActor'])
            ->when($filterStatus, fn ($q) => $q->applyStatusFilter($filterStatus), fn ($q) => $q->where('status', '!=', 'draft'))
            ->latest('submitted_at')
            ->paginate(25)
            ->withQueryString();

        $departments = \App\Models\Department::query()->orderBy('name')->get(['id', 'code', 'name']);

        return view('staff.pipeline', compact(
            'user', 'loas', 'departments', 'isDh',
            'filterStatus', 'filterDept', 'filterSearch', 'tabCounts',
        ));
    }

    public function pdf(LoaRequest $loaRequest): HttpResponse
    {
        abort_unless(auth()->user()->canViewLoaRequest($loaRequest), 403);

        // Only allow download if fully approved
        abort_unless($loaRequest->status === 'approved', 403, 'PDF is only available after full approval.');

        $generator = new LoaPdfGenerator();
        $pdfContent = $generator->generate($loaRequest);

        $filename = 'LOA-' . $loaRequest->control_number . '.pdf';

        return response($pdfContent, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    public function certificatePdf(LoaRequest $loaRequest): HttpResponse
    {
        abort_unless(auth()->user()->canViewLoaRequest($loaRequest), 403);

        abort_unless($loaRequest->returned_at !== null, 403, 'Certificate of Return is only available after student is marked as returned.');

        $generator = new CertificateOfReturnPdfGenerator();
        $pdfContent = $generator->generate($loaRequest);

        $filename = 'Certificate-of-Return-' . $loaRequest->control_number . '.pdf';

        return response($pdfContent, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }

    public function show(LoaRequest $loaRequest): View|RedirectResponse
    {
        $user = auth()->user();
        abort_unless(
            $user->canViewLoaRequest($loaRequest),
            403,
            match (true) {
                $user->role->is(\App\Enums\UserRole::ProgramCoordinator) => 'Program Coordinators can only view LOA requests from their assigned program (' . ($user->program?->code ?? 'your program') . ').',
                $user->role->is(\App\Enums\UserRole::DepartmentHead) && (int) $loaRequest->department_id !== (int) $user->department_id => 'Department Heads can only view LOA requests from their own department (' . ($user->department?->name ?? 'your department') . ').',
                $user->role->is(\App\Enums\UserRole::DepartmentHead) => 'This application is still at the Program Coordinator stage and is not yet visible to the Department Head.',
                $user->role->is(\App\Enums\UserRole::SasoOfficer) => 'This application has not reached SASO yet. Prior stage approvals must be completed first.',
                $user->role->is(\App\Enums\UserRole::CampusDirector) => 'This application has not reached the Campus Director yet. Prior stage approvals must be completed first.',
                default => 'You do not have permission to view this application.',
            }
        );

        $loaRequest->load([
            'department',
            'program',
            'attachments',
            'parentLoa',
            'programCoordinatorActor',
            'deptHeadActor',
            'sasoActor',
            'campusDirectorActor',
            'rejectedByActor',
            'discontinuedByActor',
            'returnedByActor',
            'didNotEnrollByActor',
            'encodedByActor',
            'extensions',
            'rejectionHistory.rejectedByActor',
        ]);

        // Smart back URL — return to wherever the user came from (dashboard, pipeline, or reports).
        $referer = request()->headers->get('referer', '');
        if (str_contains($referer, '/staff/dashboard')) {
            $backUrl = $referer;
        } elseif (str_contains($referer, '/staff/pipeline')) {
            $backUrl = $referer;
        } elseif (str_contains($referer, '/staff/reports')) {
            $backUrl = $referer;
        } else {
            $backUrl = route('staff.dashboard');
        }

        $expectedReturn = $loaRequest->expectedReturnTerm();

        return view('staff.loa-show', [
            'loa'     => $loaRequest,
            'backUrl' => $backUrl,
            'academicYears' => AcademicSemester::yearOptions(
                $loaRequest->did_not_enroll_academic_year ?? $expectedReturn['year'] ?? null
            ),
            'semesters' => AcademicSemester::cases(),
            'expectedReturn' => $expectedReturn,
        ]);
    }

    public function attachment(Request $request, LoaRequest $loaRequest, LoaAttachment $attachment): StreamedResponse
    {
        // All authenticated staff can view attachments — only DH is dept-scoped.
        // The dept.scope middleware already blocked cross-dept DH before reaching here.
        abort_unless(auth()->user()->canViewLoaRequest($loaRequest), 403);
        abort_unless($attachment->loa_request_id === $loaRequest->id, 404);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        if ($request->boolean('download')) {
            return Storage::disk('local')->download($attachment->path, $attachment->original_name);
        }

        $ext = strtolower(pathinfo($attachment->original_name, PATHINFO_EXTENSION));
        $previewMimeMap = [
            'pdf'  => 'application/pdf',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'gif'  => 'image/gif',
        ];

        $storedMime = strtolower((string) $attachment->mime_type);
        if ($storedMime === 'image/jpg') {
            $storedMime = 'image/jpeg';
        }

        $mimeType = $previewMimeMap[$ext]
            ?? (in_array($storedMime, array_values($previewMimeMap), true) ? $storedMime : null);

        if (! $mimeType) {
            return Storage::disk('local')->download($attachment->path, $attachment->original_name);
        }

        return Storage::disk('local')->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    public function approve(Request $request, LoaRequest $loaRequest): RedirectResponse
    {
        $user = $request->user();
        $stageKey = $loaRequest->roleStageKey($user);

        // If this user already approved their stage (e.g. duplicate POST from rapid double-click or reload), redirect cleanly
        if ($stageKey && $loaRequest->stageStatus($stageKey)?->is(ApprovalStageStatus::Approved)) {
            return redirect()
                ->route('staff.pipeline', $request->only(['status', 'department_id', 'search']))
                ->with('status', "LOA {$loaRequest->control_number} approved by {$user->role->label()}.");
        }

        $this->authorize('approve', $loaRequest);

        $loaRequest->markApprovedBy($user);

        return redirect()->route('staff.pipeline', $request->only(['status', 'department_id', 'search']))->with('status', "LOA {$loaRequest->control_number} approved by {$user->role->label()}.");
    }

    public function reject(Request $request, LoaRequest $loaRequest): RedirectResponse
    {
        $user = $request->user();
        $stageKey = $loaRequest->roleStageKey($user);

        // If already rejected by an approving officer, handle duplicate POST cleanly
        if ($stageKey && $loaRequest->status === 'rejected') {
            return redirect()->route('staff.pipeline', $request->only(['status', 'department_id', 'search']))
                ->with('status', "LOA {$loaRequest->control_number} has already been rejected.");
        }

        $this->authorize('reject', $loaRequest);

        $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ], [
            'reason.required' => 'A rejection reason is required.',
        ]);

        $loaRequest->markRejectedBy($user, $request->input('reason'));

        return redirect()->route('staff.pipeline', $request->only(['status', 'department_id', 'search']))->with('status', "LOA {$loaRequest->control_number} rejected by {$user->role->label()}.");
    }

    public function reopen(Request $request, LoaRequest $loaRequest): RedirectResponse
    {
        // If already re-approved / active in review, redirect cleanly
        if ($loaRequest->status !== 'rejected') {
            return redirect()
                ->route('staff.loa.show', $loaRequest)
                ->with('status', "Application {$loaRequest->control_number} has been re-approved and returned to review.");
        }

        $this->authorize('reopen', $loaRequest);

        $loaRequest->undoRejection($request->user());

        return redirect()
            ->route('staff.loa.show', $loaRequest)
            ->with('status', "Application {$loaRequest->control_number} has been re-approved and returned to review.");
    }

    public function discontinue(Request $request, LoaRequest $loaRequest): RedirectResponse
    {
        $user = $request->user();

        // If already discontinued, redirect cleanly
        if ($loaRequest->status === 'discontinued') {
            return redirect()->route('staff.loa.show', $loaRequest)
                ->with('status', "LOA {$loaRequest->control_number} marked as discontinued.");
        }

        $this->authorize('discontinue', $loaRequest);

        $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ], [
            'reason.required' => 'A reason for discontinuation is required.',
        ]);

        $user = $request->user();
        $emailed = $loaRequest->markDiscontinued($user, $request->input('reason'));

        $message = "LOA {$loaRequest->control_number} marked as discontinued.";
        $message .= $emailed
            ? " The student was emailed at {$loaRequest->email}."
            : ' The student email could not be sent. They can still check status with their control number.';

        return redirect()
            ->route('staff.loa.show', $loaRequest)
            ->with('status', $message);
    }

    public function markReturned(Request $request, LoaRequest $loaRequest): RedirectResponse
    {
        // If already marked returned, redirect cleanly
        if ($loaRequest->returned_at !== null) {
            return redirect()
                ->route('staff.loa.show', $loaRequest)
                ->with('status', "LOA {$loaRequest->control_number} marked as returned.");
        }

        $this->authorize('markReturned', $loaRequest);

        $loaRequest->markReturned($request->user());

        return redirect()
            ->route('staff.loa.show', $loaRequest)
            ->with('status', "LOA {$loaRequest->control_number} marked as returned. This is a LeaveFlow record, not an enrollment check.");
    }

    public function markDidNotEnroll(Request $request, LoaRequest $loaRequest): RedirectResponse
    {
        // If already recorded as did not enroll, redirect cleanly
        if ($loaRequest->did_not_enroll_at !== null) {
            return redirect()
                ->route('staff.loa.show', $loaRequest)
                ->with('status', "LOA {$loaRequest->control_number} recorded as did not enroll for {$loaRequest->didNotEnrollTermLabel()}.");
        }

        $this->authorize('markDidNotEnroll', $loaRequest);

        $validated = $request->validate([
            'academic_year' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! AcademicSemester::isValidYear(is_string($value) ? $value : null)) {
                    $fail('Choose a valid school year, e.g. 2026-2027.');
                }
            }],
            'semester' => ['required', \Illuminate\Validation\Rule::enum(AcademicSemester::class)],
        ]);

        $loaRequest->markDidNotEnroll(
            $request->user(),
            $validated['academic_year'],
            AcademicSemester::from($validated['semester']),
        );

        return redirect()
            ->route('staff.loa.show', $loaRequest)
            ->with('status', "LOA {$loaRequest->control_number} recorded as did not enroll for {$loaRequest->didNotEnrollTermLabel()}. This is a LeaveFlow note, not an SIS record.");
    }

    public function sendExceededNotice(LoaRequest $loaRequest): RedirectResponse
    {
        $this->authorize('sendExceededNotice', $loaRequest);

        $sent = $loaRequest->sendExceededNotice();

        if (! $sent) {
            return redirect()
                ->route('staff.loa.show', $loaRequest)
                ->with('error', "Exceeded Leave notice email could not be sent to {$loaRequest->email}. Check mail settings or logs.");
        }

        return redirect()
            ->route('staff.loa.show', $loaRequest)
            ->with('status', "Exceeded Leave notice emailed to {$loaRequest->full_name} ({$loaRequest->email}).");
    }
}
