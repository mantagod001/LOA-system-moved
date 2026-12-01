<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Enums\AcademicSemester;
use App\Enums\ApprovalStageStatus;
use App\Enums\AttachmentCategory;
use App\Enums\ParentRelationship;
use App\Mail\LoaSubmittedMail;
use App\Support\OutboundMail;
use App\Models\Department;
use App\Models\LoaAccessToken;
use App\Models\LoaRequest;
use App\Models\Program;
use App\Models\StudentWhitelist;
use App\Services\StudentWhitelistService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LoaFormController extends Controller
{
    public function show(string $token): View|RedirectResponse
    {
        $access = $this->resolveToken($token);

        if ($access instanceof RedirectResponse) {
            return $access;
        }

        if ($access->loaRequest?->isSubmitted()) {
            return redirect()->route('student.form.submitted', ['token' => $token]);
        }

        if ($redirect = $this->unlistedNewRequestRedirect($access)) {
            return $redirect;
        }

        $request = $access->loaRequest ?? $this->startDraft($access);

        if ($request instanceof RedirectResponse) {
            return $request;
        }

        if (! $request->isExtension() && ! $request->isUpdate()) {
            $this->prefillFromOfficialList($request, $access);
        }

        $request->load(['parentLoa', 'department', 'program']);
        $officialPrefill = ! $request->isExtension()
            && ! $request->isUpdate()
            && (filled($request->student_id)
                ? (bool) StudentWhitelist::findByStudentId($request->student_id)
                : (bool) StudentWhitelist::findByEmail($access->email));

        return view('student.form', [
            'token' => $token,
            'access' => $access,
            'loa' => $request,
            'parentLoa' => $request->parentLoa,
            'departments' => Department::query()->orderBy('name')->get(),
            'programs' => Program::query()->orderBy('name')->get(['id', 'department_id', 'code', 'name']),
            'relationships' => ParentRelationship::cases(),
            'attachmentCategories' => AttachmentCategory::cases(),
            'academicYears' => AcademicSemester::yearOptions($request->academic_year),
            'semesters' => AcademicSemester::cases(),
            'officialPrefill' => (bool) $officialPrefill,
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $access = $this->resolveToken($token);

        if ($access instanceof RedirectResponse) {
            return $access;
        }

        $loa = $access->loaRequest?->load('parentLoa');

        if ($loa?->isSubmitted()) {
            return redirect()->route('student.form.submitted', ['token' => $token]);
        }

        if ($redirect = $this->unlistedNewRequestRedirect($access)) {
            return $redirect;
        }

        if (! $loa) {
            return redirect()->route('student.form.show', ['token' => $token]);
        }

        $editableRules = [
            'start_date' => ['required', 'date'],
            'return_date' => ['required', 'date', 'after:start_date'],
            'reason' => ['required', 'string', 'max:5000'],
            'parent_first_name' => ['required', 'string', 'max:100'],
            'parent_middle_name' => ['nullable', 'string', 'max:100'],
            'parent_last_name' => ['required', 'string', 'max:100'],
            'parent_relationship' => ['required', Rule::enum(ParentRelationship::class)],
            'parent_phone' => ['required', 'string', 'regex:/^[0-9]{3}-[0-9]{3}-[0-9]{4}$/'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
            'attachment_categories' => ['nullable', 'array', 'max:10'],
            'attachment_categories.*' => ['nullable', 'string', Rule::enum(AttachmentCategory::class)],
        ];

        $identityRules = ($loa->isExtension() || $loa->isUpdate()) ? [] : [
            'student_id'  => ['required', 'string', 'regex:/^\d{4}-\d{4,6}$/'],
            'department_id' => ['required', 'exists:departments,id'],
            'program_id' => [
                'required',
                Rule::exists('programs', 'id')->where('department_id', $request->integer('department_id')),
            ],
            'year_level' => ['required', 'string', 'max:20'],
            'academic_year' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! AcademicSemester::isValidYear(is_string($value) ? $value : null)) {
                    $fail('Choose a valid school year, e.g. 2026-2027.');
                }
            }],
            'semester' => ['required', Rule::enum(AcademicSemester::class)],
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
        ];

        $validated = $request->validate(array_merge($identityRules, $editableRules), [
            'student_id.required'          => 'Please enter your student number.',
            'student_id.regex'             => 'Student number must follow the format YYYY-NNNNN, e.g. 2021-12345.',
            'first_name.required'          => 'Please enter your first name.',
            'last_name.required'           => 'Please enter your last name.',
            'department_id.required'       => 'Please select your department.',
            'program_id.required'          => 'Please select your academic program.',
            'year_level.required'          => 'Please select your year level.',
            'start_date.required'          => 'Please select the expected start date.',
            'return_date.required'         => 'Please select the expected return date.',
            'return_date.after'            => 'The return date must be after the start date.',
            'reason.required'              => 'Please provide a reason for your leave request.',
            'parent_first_name.required'   => 'Please enter the first name of your parent or guardian.',
            'parent_last_name.required'    => 'Please enter the last name of your parent or guardian.',
            'parent_relationship.required' => 'Please select your relationship with your parent or guardian.',
            'parent_phone.required'        => 'Please enter an active contact number for your parent or guardian.',
            'parent_phone.regex'           => 'Enter a valid 10-digit Philippine mobile number, e.g. 917-123-4567.',
        ]);

        if ($loa->isUpdate()) {
            $parent = $loa->parentLoa;
            if (! $parent?->return_date || ! $parent?->start_date) {
                return back()->withInput()->withErrors(['return_date' => 'The original leave could not be found.']);
            }

            $newReturn = now()->parse($validated['return_date'])->startOfDay();
            $currentReturn = $parent->return_date->copy()->startOfDay();
            $startDate = $parent->start_date->copy()->startOfDay();

            // Section 5.3: Early return date must be strictly earlier than current expected return date
            if ($newReturn->gte($currentReturn)) {
                return back()
                    ->withInput()
                    ->withErrors(['return_date' => 'The new return date must be earlier than your current expected return date (' . $parent->return_date->format('F j, Y') . ').']);
            }

            // Section 11: Minimum Leave of Absence duration is one (1) month from start date
            $minReturn = $startDate->copy()->addMonth();
            if ($newReturn->lt($minReturn)) {
                return back()
                    ->withInput()
                    ->withErrors(['return_date' => 'The minimum Leave of Absence period is one (1) month. Please select a valid leave duration.']);
            }

            $validated['start_date'] = $parent->start_date?->toDateString() ?? $validated['start_date'];
            $validated['student_id'] = $parent->student_id;
            $validated['department_id'] = $parent->department_id;
            $validated['program_id'] = $parent->program_id;
            $validated['year_level'] = $parent->year_level;
            $validated['academic_year'] = $parent->academic_year;
            $validated['semester'] = $parent->semester?->value;
            $validated['first_name'] = $parent->first_name ?: $loa->first_name;
            $validated['middle_name'] = $parent->middle_name ?: $loa->middle_name;
            $validated['last_name'] = $parent->last_name ?: $loa->last_name;
        } elseif ($loa->isExtension()) {
            $parent = $loa->parentLoa;
            if (! $parent?->return_date) {
                return back()->withInput()->withErrors(['return_date' => 'The original leave could not be found.']);
            }
            $minReturn = $parent->return_date->copy()->addMonth();
            $maxReturn = $parent->start_date?->copy()->addYear() ?? $parent->return_date->copy()->addYear();
            $newReturn = now()->parse($validated['return_date'])->startOfDay();

            // Section 11: Minimum extension period is one (1) month
            if ($newReturn->lt($minReturn)) {
                return back()
                    ->withInput()
                    ->withErrors(['return_date' => 'The minimum Leave of Absence period is one (1) month. Please select a valid leave duration.']);
            }

            // Section 6: Total leave duration cannot exceed one (1) year (12 months)
            if ($newReturn->gt($maxReturn)) {
                return back()
                    ->withInput()
                    ->withErrors(['return_date' => 'The total Leave of Absence period cannot exceed one (1) year (12 months) from the original start date.']);
            }

            $usedOtherLeaves = LoaRequest::cumulativeUsedMonths($parent->student_id, $parent->rootLoaId());
            $proposedMonths = round($parent->start_date->copy()->startOfDay()->floatDiffInMonths($newReturn), 1);
            if ($usedOtherLeaves + $proposedMonths > 12.0) {
                return back()
                    ->withInput()
                    ->withErrors(['return_date' => 'This extension would exceed the maximum allowable Leave of Absence limit of 12 months across your degree.']);
            }

            $validated['start_date'] = $parent->start_date?->toDateString() ?? $validated['start_date'];
            $validated['student_id'] = $parent->student_id;
            $validated['department_id'] = $parent->department_id;
            $validated['program_id'] = $parent->program_id;
            $validated['year_level'] = $parent->year_level;
            $validated['academic_year'] = $parent->academic_year;
            $validated['semester'] = $parent->semester?->value;
            $validated['first_name'] = $parent->first_name ?: $loa->first_name;
            $validated['middle_name'] = $parent->middle_name ?: $loa->middle_name;
            $validated['last_name'] = $parent->last_name ?: $loa->last_name;
        } else {
            $validated = $this->applyOfficialIdentity($validated, $access);

            $existing = LoaRequest::query()
                ->where('student_id', $validated['student_id'])
                ->where('id', '!=', $loa->id)
                ->blockingNewRequest()
                ->exists();

            if ($existing) {
                return back()
                    ->withInput()
                    ->withErrors(['student_id' => 'This student number already has an active LOA request. Only one request is allowed at a time.']);
            }

            if (LoaRequest::latestApprovedFor($validated['student_id'], $loa->email)) {
                return back()
                    ->withInput()
                    ->withErrors(['student_id' => 'This student number already has an approved leave. Use Extend leave if you need more time.']);
            }

            $start = now()->parse($validated['start_date'])->startOfDay();
            $return = now()->parse($validated['return_date'])->startOfDay();

            // Section 11: Strictly implement minimum LOA duration of one (1) month
            $minReturn = $start->copy()->addMonth();
            if ($return->lt($minReturn)) {
                return back()
                    ->withInput()
                    ->withErrors(['return_date' => 'The minimum Leave of Absence period is one (1) month. Please select a valid leave duration.']);
            }

            $maxReturn = $start->copy()->addYear();
            if ($return->gt($maxReturn)) {
                return back()
                    ->withInput()
                    ->withErrors(['return_date' => 'The approved leave period cannot exceed one year.']);
            }

            // Section 6: Deduct previously approved LOAs against the 12-month degree allowance
            $remaining = LoaRequest::remainingAllowableMonths($validated['student_id']);
            if ($remaining < 1.0) {
                return back()
                    ->withInput()
                    ->withErrors(['return_date' => 'You have reached the maximum allowable Leave of Absence limit of one (1) academic year (12 months).']);
            }

            $proposedMonths = round($start->floatDiffInMonths($return), 1);
            if ($proposedMonths > $remaining) {
                return back()
                    ->withInput()
                    ->withErrors(['return_date' => "This leave duration ({$proposedMonths} months) exceeds your remaining allowable LOA balance of {$remaining} months (12 months maximum across all leaves)."]);
            }
        }

        DB::transaction(function () use ($loa, $validated, $access, $request) {
            // Normalize phone to E.164-style +63xxxxxxxxxx
            $phone = preg_replace('/[\s\-]/', '', $validated['parent_phone']);
            $phone = ltrim($phone, '0');
            if (! str_starts_with($phone, '+63')) {
                $phone = '+63' . $phone;
            }

            $loa->fill([
                'student_id'          => $validated['student_id'],
                'first_name'          => $validated['first_name'],
                'middle_name'         => $validated['middle_name'] ?? null,
                'last_name'           => $validated['last_name'],
                'department_id'       => $validated['department_id'],
                'program_id'          => $validated['program_id'],
                'year_level'          => $validated['year_level'],
                'academic_year'       => $validated['academic_year'],
                'semester'            => $validated['semester'],
                'start_date'          => $validated['start_date'],
                'return_date'         => $validated['return_date'],
                'reason'              => $validated['reason'],
                'parent_first_name'   => $validated['parent_first_name'],
                'parent_middle_name'  => $validated['parent_middle_name'] ?? null,
                'parent_last_name'    => $validated['parent_last_name'],
                'parent_relationship' => ParentRelationship::from($validated['parent_relationship'])->label(),
                'parent_phone'        => $phone,
            ]);
            $loa->assignControlNumber();
            $loa->status = 'submitted';
            $loa->submitted_at = now();
            $loa->dept_head_status = ApprovalStageStatus::Pending;
            $loa->save();

            // Backfill student_id + split names onto the token for duplicate checks
            $access->update([
                'student_id'  => $validated['student_id'],
                'first_name'  => $validated['first_name'],
                'middle_name' => $validated['middle_name'] ?? null,
                'last_name'   => $validated['last_name'],
                'full_name'   => LoaRequest::composeName(
                    $validated['first_name'],
                    $validated['middle_name'] ?? null,
                    $validated['last_name'],
                ),
            ]);

            // Auto-update SASO directory if student had missing email or program
            if (filled($validated['student_id'])) {
                $officialStudent = \App\Models\StudentWhitelist::findByStudentId($validated['student_id']);
                if ($officialStudent) {
                    $updates = [];
                    if (empty($officialStudent->email) && filled($loa->email)) {
                        $updates['email'] = $loa->email;
                    }
                    if (empty($officialStudent->program) && filled($validated['program_id'])) {
                        $prog = \App\Models\Program::find($validated['program_id']);
                        if ($prog) {
                            $updates['program'] = $prog->code;
                        }
                    }
                    if (! empty($updates)) {
                        $officialStudent->update($updates);
                    }
                }
            }

            $categories = $request->input('attachment_categories', []);
            foreach ($request->file('attachments', []) as $index => $file) {
                if (! $file) {
                    continue;
                }

                $category = $categories[$index] ?? null;
                if (! $category || ! AttachmentCategory::tryFrom($category)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "attachment_categories.{$index}" => 'Choose a document type for each file.',
                    ]);
                }

                $path = $file->store('loa-attachments/'.$loa->id, 'local');

                $safeName = mb_substr(
                    preg_replace('/[^\w.\-_ ]/u', '_', basename((string) $file->getClientOriginalName())),
                    0, 255
                );

                $loa->attachments()->create([
                    'original_name' => $safeName ?: 'attachment',
                    'category'      => $category,
                    'path'          => $path,
                    'mime_type'     => $file->getMimeType() ?? 'application/octet-stream',
                    'size'          => $file->getSize(),
                ]);
            }

            $access->forceFill(['used_at' => now()])->save();

            // Clean up any stale unsubmitted drafts for this student so they don't linger
            LoaRequest::query()
                ->where('status', 'draft')
                ->where('id', '!=', $loa->id)
                ->where(function ($q) use ($loa) {
                    $q->where('email', $loa->email);
                    if ($loa->student_id) {
                        $q->orWhere('student_id', $loa->student_id);
                    }
                })
                ->delete();
        });

        // Confirmation goes out after the student already sees the submitted page.
        $loa->load(['department', 'program', 'attachments']);
        OutboundMail::afterResponse($loa->email, new LoaSubmittedMail($loa));

        return redirect()->route('student.form.submitted', ['token' => $token]);
    }

    public function submitted(string $token): View|RedirectResponse
    {
        $access = $this->resolveToken($token, allowUsed: true);

        if ($access instanceof RedirectResponse) {
            return $access;
        }

        $loa = $access->loaRequest;

        if (! $loa?->isSubmitted()) {
            return redirect()->route('student.form.show', ['token' => $token]);
        }

        $loa->load(['department', 'program']);

        return view('student.submitted', ['loa' => $loa]);
    }

    private function startDraft(LoaAccessToken $access): LoaRequest|RedirectResponse
    {
        // Clean up any stale unsubmitted draft for this email before creating a new one
        LoaRequest::query()
            ->where('status', 'draft')
            ->where('email', $access->email)
            ->delete();

        $attrs = [
            'loa_access_token_id' => $access->id,
            'student_id'  => $access->student_id ?: '',
            'first_name'  => $access->first_name,
            'middle_name' => $access->middle_name,
            'last_name'   => $access->last_name,
            'full_name'   => $access->full_name ?: '',
            'email'       => $access->email,
            'status'      => 'draft',
        ];

        if ($access->isExtension() || $access->isUpdate()) {
            $parent = $access->parentLoa ?: LoaRequest::find($access->parent_loa_id);
            if (! $parent || $parent->status !== 'approved') {
                $route = $access->isUpdate() ? 'student.update' : 'student.extend';
                return redirect()
                    ->route($route)
                    ->withErrors(['email' => 'No approved leave was found. Request a new LOA first.']);
            }

            $attrs = array_merge($attrs, [
                'is_extension'        => $access->isExtension(),
                'is_update'           => $access->isUpdate(),
                'parent_loa_id'       => $parent->id,
                'department_id'       => $parent->department_id,
                'program_id'          => $parent->program_id,
                'year_level'          => $parent->year_level,
                'academic_year'       => $parent->academic_year,
                'semester'            => $parent->semester,
                'start_date'          => $parent->start_date,
                'first_name'          => $parent->first_name ?: $attrs['first_name'],
                'middle_name'         => $parent->middle_name ?: $attrs['middle_name'],
                'last_name'           => $parent->last_name ?: $attrs['last_name'],
                'full_name'           => $parent->full_name ?: $attrs['full_name'],
                'student_id'          => $parent->student_id,
                'parent_first_name'   => $parent->parent_first_name,
                'parent_middle_name'  => $parent->parent_middle_name,
                'parent_last_name'    => $parent->parent_last_name,
                'parent_full_name'    => $parent->parent_full_name,
                'parent_relationship' => $parent->parent_relationship,
                'parent_phone'        => $parent->parent_phone,
            ]);
        } else {
            $this->mergeOfficialIdentity($attrs, $access);
        }

        return LoaRequest::create($attrs);
    }

    private function prefillFromOfficialList(LoaRequest $loa, LoaAccessToken $access): void
    {
        $attrs = [
            'student_id' => $loa->student_id ?: $access->student_id,
            'first_name' => $loa->first_name ?: $access->first_name,
            'middle_name' => $loa->middle_name ?: $access->middle_name,
            'last_name' => $loa->last_name ?: $access->last_name,
            'full_name' => $loa->full_name ?: $access->full_name,
            'department_id' => $loa->department_id,
            'program_id' => $loa->program_id,
            'year_level' => $loa->year_level,
        ];
        $this->mergeOfficialIdentity($attrs, $access);

        $changed = ($attrs['student_id'] ?? '') !== ($loa->student_id ?: '')
            || ($attrs['department_id'] ?? null) !== $loa->department_id
            || ($attrs['program_id'] ?? null) !== $loa->program_id
            || ($attrs['year_level'] ?? null) !== $loa->year_level;

        if (! $changed) {
            return;
        }

        $loa->fill($attrs)->save();
    }

    /**
     * @param  array<string, mixed>  $attrs
     */
    private function mergeOfficialIdentity(array &$attrs, LoaAccessToken $access): void
    {
        $official = filled($access->student_id)
            ? StudentWhitelist::findByStudentId($access->student_id)
            : StudentWhitelist::findByEmail($access->email);

        if (! $official) {
            return;
        }

        $attrs['student_id'] = $official->student_id;
        $attrs['first_name'] = $official->first_name;
        $attrs['middle_name'] = $official->middle_name;
        $attrs['last_name'] = $official->last_name;
        $attrs['full_name'] = $official->name;

        if (! empty($official->program) && empty($attrs['program_id'])) {
            $whitelistService = app(StudentWhitelistService::class);
            $prog = $whitelistService->resolveProgram($official->program);
            if ($prog) {
                $attrs['program_id'] = $prog->id;
                $attrs['department_id'] = $prog->department_id;

                if (empty($attrs['year_level'])) {
                    $inferredYear = $whitelistService->inferYearLevel($official->program, $prog);
                    if ($inferredYear !== null) {
                        $attrs['year_level'] = $inferredYear;
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function applyOfficialIdentity(array $validated, LoaAccessToken $access): array
    {
        $official = filled($access->student_id)
            ? StudentWhitelist::findByStudentId($access->student_id)
            : StudentWhitelist::findByEmail($access->email);

        if (! $official) {
            return $validated;
        }

        $validated['student_id'] = $official->student_id;
        $validated['first_name'] = $official->first_name ?: $validated['first_name'];
        $validated['middle_name'] = $official->middle_name;
        $validated['last_name'] = $official->last_name ?: $validated['last_name'];

        return $validated;
    }

    private function unlistedNewRequestRedirect(LoaAccessToken $access): ?RedirectResponse
    {
        if ($access->isExtension() || $access->isUpdate()) {
            return null;
        }

        $isWhitelisted = filled($access->student_id)
            ? (bool) StudentWhitelist::findByStudentId($access->student_id)
            : (bool) StudentWhitelist::findByEmail($access->email);

        if ($isWhitelisted) {
            return null;
        }

        return redirect()
            ->route('student.identity')
            ->withErrors(['student_id' => StudentWhitelist::notListedMessage()]);
    }

    private function resolveToken(string $token, bool $allowUsed = false): LoaAccessToken|RedirectResponse
    {
        // Guard: token must be exactly 40 alphanumeric chars — anything else is
        // obviously invalid (email client truncation, partial paste, etc.)
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return $this->invalidFormRedirect(null, 'That form link looks incomplete. Copy the full address from the email, or request a new code below.');
        }

        $access = LoaAccessToken::query()
            ->where('token_hash', LoaAccessToken::hashPlainToken($token))
            ->first();

        if (! $access) {
            return $this->invalidFormRedirect(null, 'That form link does not work. Request a new verification code below to get a new form.');
        }

        if ($access->isExpired()) {
            return $this->invalidFormRedirect($access, 'That form link expired after one day. Request a new verification code below to get a new form.');
        }

        if (! $allowUsed && $access->used_at && $access->loaRequest?->isSubmitted()) {
            return redirect()->route('student.form.submitted', ['token' => $token]);
        }

        // Guard: OTP must be verified before the form is accessible
        if (! $access->otp_verified) {
            return redirect()
                ->route('student.identity.verify', ['token' => $token])
                ->withErrors(['otp' => 'Please verify your email first.']);
        }

        return $access;
    }

    private function invalidFormRedirect(?LoaAccessToken $access, string $message): RedirectResponse
    {
        $route = 'student.identity';
        if ($access?->isUpdate()) {
            $route = 'student.update';
        } elseif ($access?->isExtension()) {
            $route = 'student.extend';
        }

        return redirect()
            ->route($route)
            ->withErrors(['token' => $message]);
    }
}
