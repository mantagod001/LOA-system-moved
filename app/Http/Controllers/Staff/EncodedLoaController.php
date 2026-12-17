<?php

namespace App\Http\Controllers\Staff;

use App\Enums\AcademicSemester;
use App\Enums\ApprovalStageStatus;
use App\Enums\AttachmentCategory;
use App\Enums\ParentRelationship;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Mail\LoaApprovedMail;
use App\Models\Department;
use App\Models\LoaAccessToken;
use App\Models\LoaRequest;
use App\Models\Program;
use App\Models\StudentWhitelist;
use App\Models\User;
use App\Support\StudentId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EncodedLoaController extends Controller
{
    public function create(): View
    {
        $this->authorizeSaso();

        return view('staff.loa-encode', [
            'departments'          => Department::query()->orderBy('name')->get(),
            'programs'             => Program::query()->orderBy('name')->get(['id', 'department_id', 'code', 'name']),
            'relationships'        => ParentRelationship::cases(),
            'attachmentCategories' => AttachmentCategory::cases(),
            'academicYears'        => AcademicSemester::yearOptions(null, 3),
            'semesters'            => AcademicSemester::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $saso = $this->authorizeSaso();

        $validated = $request->validate([
            'student_id'              => ['required', 'string', 'max:30'],
            'first_name'              => ['required', 'string', 'max:100'],
            'middle_name'             => ['nullable', 'string', 'max:100'],
            'last_name'               => ['required', 'string', 'max:100'],
            'email'                   => ['required', 'email:rfc', 'max:255'],
            'department_id'           => ['required', 'exists:departments,id'],
            'program_id'              => [
                'required',
                Rule::exists('programs', 'id')->where('department_id', $request->integer('department_id')),
            ],
            'year_level'              => ['required', 'string', 'max:20'],
            'academic_year'           => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! AcademicSemester::isValidYear(is_string($value) ? $value : null)) {
                    $fail('Choose a valid school year, e.g. 2025-2026.');
                }
            }],
            'semester'                => ['required', Rule::enum(AcademicSemester::class)],
            'start_date'              => ['required', 'date'],
            'return_date'             => ['required', 'date', 'after:start_date'],
            'reason'                  => ['required', 'string', 'max:5000'],
            'parent_first_name'       => ['required', 'string', 'max:100'],
            'parent_middle_name'      => ['nullable', 'string', 'max:100'],
            'parent_last_name'        => ['required', 'string', 'max:100'],
            'parent_relationship'     => ['required', Rule::enum(ParentRelationship::class)],
            'parent_phone'            => ['required', 'string', 'regex:/^[0-9]{3}-[0-9]{3}-[0-9]{4}$/'],
            'attachments'             => ['nullable', 'array', 'max:10'],
            'attachments.*'           => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'attachment_categories'   => ['nullable', 'array', 'max:10'],
            'attachment_categories.*' => ['nullable', 'string', Rule::enum(AttachmentCategory::class)],
        ], [
            'department_id.required'       => 'Please select a department.',
            'program_id.required'          => 'Please select an academic program.',
            'year_level.required'          => 'Please select a year level.',
            'start_date.required'          => 'Please enter the leave start date.',
            'return_date.required'         => 'Please enter the expected return date.',
            'return_date.after'            => 'The expected return date must be after the start date.',
            'parent_phone.regex'           => 'Enter a valid 10-digit Philippine mobile number, e.g. 917-123-4567.',
        ]);

        $normalizedId = StudentId::normalize($validated['student_id']);
        if ($normalizedId === null) {
            return back()
                ->withInput()
                ->withErrors(['student_id' => 'Student number must follow the format YYYY-NNNNN, e.g. 2021-12345.']);
        }

        if ($existing = LoaRequest::activeForStudentId($normalizedId)) {
            return back()
                ->withInput()
                ->withErrors(['student_id' => "Student {$normalizedId} already has an active LOA ({$existing->control_number}) in LeaveFlow."]);
        }

        $markReturned = $request->boolean('already_returned');
        if ($markReturned && now()->parse($validated['return_date'])->toDateString() > now()->toDateString()) {
            return back()
                ->withInput()
                ->withErrors(['already_returned' => 'A student cannot be marked as returned before their expected return date.']);
        }

        $email = strtolower(trim($validated['email']));
        $phone = preg_replace('/[\s\-]/', '', $validated['parent_phone']);
        $phone = '+63' . ltrim($phone, '0');
        $now = now();

        $loa = DB::transaction(function () use ($request, $validated, $normalizedId, $email, $phone, $saso, $now, $markReturned): LoaRequest {
            $dept = \App\Models\Department::query()->find($validated['department_id']);
            $needsCoordinator = strtoupper((string) $dept?->code) === LoaRequest::EDUCATION_DEPARTMENT_CODE;

            $programCoordinator = $needsCoordinator
                ? User::query()
                    ->where('role', UserRole::ProgramCoordinator->value)
                    ->where('program_id', $validated['program_id'])
                    ->orderByRaw('CASE WHEN invitation_accepted_at IS NOT NULL THEN 0 ELSE 1 END')
                    ->latest('id')
                    ->first()
                : null;

            $deptHead = User::query()
                ->where('role', UserRole::DepartmentHead->value)
                ->where('department_id', $validated['department_id'])
                ->orderByRaw('CASE WHEN invitation_accepted_at IS NOT NULL THEN 0 ELSE 1 END')
                ->latest('id')
                ->first();

            $campusDirector = User::query()
                ->where('role', UserRole::CampusDirector->value)
                ->orderByRaw('CASE WHEN invitation_accepted_at IS NOT NULL THEN 0 ELSE 1 END')
                ->latest('id')
                ->first();

            $fullName = LoaRequest::composeName(
                $validated['first_name'],
                $validated['middle_name'] ?? null,
                $validated['last_name'],
            );

            $token = LoaAccessToken::create([
                'student_id'   => $normalizedId,
                'first_name'   => $validated['first_name'],
                'middle_name'  => $validated['middle_name'] ?? null,
                'last_name'    => $validated['last_name'],
                'full_name'    => $fullName,
                'email'        => $email,
                'token_hash'   => hash('sha256', Str::random(40)),
                'expires_at'   => $now,
                'used_at'      => $now,
                'otp_verified' => true,
                'purpose'      => 'leave',
            ]);

            $loa = new LoaRequest([
                'loa_access_token_id'    => $token->id,
                'student_id'             => $normalizedId,
                'first_name'             => $validated['first_name'],
                'middle_name'            => $validated['middle_name'] ?? null,
                'last_name'              => $validated['last_name'],
                'full_name'              => $fullName,
                'email'                  => $email,
                'department_id'          => $validated['department_id'],
                'program_id'             => $validated['program_id'],
                'year_level'             => $validated['year_level'],
                'academic_year'          => $validated['academic_year'],
                'semester'               => $validated['semester'],
                'start_date'             => $validated['start_date'],
                'return_date'            => $validated['return_date'],
                'reason'                 => $validated['reason'],
                'parent_first_name'      => $validated['parent_first_name'],
                'parent_middle_name'     => $validated['parent_middle_name'] ?? null,
                'parent_last_name'       => $validated['parent_last_name'],
                'parent_relationship'    => ParentRelationship::from($validated['parent_relationship'])->label(),
                'parent_phone'           => $phone,
                'status'                     => 'approved',
                'submitted_at'               => $now,
                'program_coordinator_status' => $needsCoordinator ? ApprovalStageStatus::Approved : null,
                'program_coordinator_at'     => $needsCoordinator && $programCoordinator ? $now : null,
                'program_coordinator_by'     => $needsCoordinator ? $programCoordinator?->id : null,
                'dept_head_status'           => ApprovalStageStatus::Approved,
                'dept_head_at'           => $deptHead ? $now : null,
                'dept_head_by'           => $deptHead?->id,
                'saso_status'            => ApprovalStageStatus::Approved,
                'saso_at'                => $now,
                'saso_by'                => $saso->id,
                'campus_director_status' => ApprovalStageStatus::Approved,
                'campus_director_at'     => $campusDirector ? $now : null,
                'campus_director_by'     => $campusDirector?->id,
                'encoded_by'             => $saso->id,
                'returned_at'            => $markReturned ? $now : null,
                'returned_by'            => $markReturned ? $saso->id : null,
            ]);
            $loa->assignControlNumber();
            $loa->save();

            $loa->storeUploadedAttachments(
                $request->file('attachments', []),
                $request->input('attachment_categories', []),
            );

            $prog = Program::find($validated['program_id']);
            $programLabel = filled($validated['year_level']) ? $validated['year_level'] : $prog?->code;

            $officialStudent = StudentWhitelist::findByStudentId($normalizedId);
            if ($officialStudent) {
                $updates = [];
                if (empty($officialStudent->email)) {
                    $updates['email'] = $email;
                }
                if (empty($officialStudent->program) && filled($programLabel)) {
                    $updates['program'] = $programLabel;
                }
                if (! empty($updates)) {
                    $officialStudent->update($updates);
                }
            } else {
                StudentWhitelist::create([
                    'student_id'  => $normalizedId,
                    'first_name'  => trim($validated['first_name']),
                    'middle_name' => trim($validated['middle_name'] ?? '') ?: null,
                    'last_name'   => trim($validated['last_name']),
                    'program'     => $programLabel,
                    'email'       => $email,
                ]);
            }

            return $loa;
        });

        $loa->load(['department', 'program', 'programCoordinatorActor', 'deptHeadActor', 'sasoActor', 'campusDirectorActor', 'encodedByActor', 'attachments']);

        $mailNotes = [];
        if ($request->boolean('notify_student')) {
            try {
                Mail::to($loa->email)->send(new LoaApprovedMail($loa));
                $mailNotes[] = "control number & approval PDF emailed to {$loa->email}";
            } catch (\Throwable $e) {
                report($e);
                $mailNotes[] = 'approval email could not be sent';
            }
        }

        if ($loa->isOverdue() && $request->boolean('send_exceeded_notice')) {
            if ($loa->sendExceededNotice()) {
                $mailNotes[] = 'exceeded return notice emailed';
            } else {
                $mailNotes[] = 'exceeded return notice email could not be sent';
            }
        }

        $statusMessage = "Encoded official LOA {$loa->control_number} for {$loa->full_name}.";
        if ($mailNotes !== []) {
            $statusMessage .= ' (' . ucfirst(implode('; ', $mailNotes)) . '.)';
        }

        return redirect()
            ->route('staff.loa.show', $loa)
            ->with('status', $statusMessage);
    }

    private function authorizeSaso(): User
    {
        $user = auth()->user();
        if (! $user || ! $user->role->is(UserRole::SasoOfficer)) {
            abort(403, 'Only SASO Officers can encode previous official LOA records.');
        }

        return $user;
    }
}
