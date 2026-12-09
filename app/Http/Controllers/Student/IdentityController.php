<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Mail\LoaFormAccessMail;
use App\Mail\LoaOtpMail;
use App\Models\LoaAccessToken;
use App\Models\LoaRequest;
use App\Models\StudentWhitelist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class IdentityController extends Controller
{
    // ── Step 1: show email input ──────────────────────────────────────────────

    public function create(): View
    {
        return view('student.identity', [
            'isExtension' => request()->routeIs('student.extend'),
            'isUpdate'    => request()->routeIs('student.update'),
        ]);
    }

    // ── Step 2: validate email, send OTP ─────────────────────────────────────

    public function store(Request $request): RedirectResponse
    {
        $isExtension = $request->routeIs('student.extend.store');
        $isUpdate    = $request->routeIs('student.update.store');

        if ($isExtension || $isUpdate) {
            $validated = $request->validate([
                'student_id' => ['required', 'string', 'regex:/^\d{4}-\d{4,6}$/'],
                'email'      => ['nullable', 'email', 'max:255'],
            ], [
                'student_id.regex'    => 'Student ID must follow the format YYYY-NNNNN, e.g. 2021-12345.',
                'student_id.required' => 'Please enter your Student ID number.',
            ]);

            $parent = LoaRequest::latestApprovedForStudent($validated['student_id']);

            if (! $parent) {
                return back()->withInput()->withErrors([
                    'email'      => 'No approved leave was found that matches both this student number and email address.',
                    'student_id' => 'No approved leave was found for this Student ID number.',
                ]);
            }

            // Always enforce the email from their approved leave — locked on their side
            $email = strtolower(trim($parent->email));

            if ($request->filled('email') && strtolower(trim($request->input('email'))) !== $email) {
                return back()->withInput()->withErrors([
                    'email'      => 'No approved leave was found that matches both this student number and email address.',
                    'student_id' => 'No approved leave was found that matches both this student number and email address.',
                ]);
            }

            $block = $isUpdate
                ? $this->updateBlockReason($validated['student_id'], $email, $parent)
                : $this->extensionBlockReason($validated['student_id'], $email, $parent);

            if ($block) {
                return back()->withInput()->withErrors([
                    'student_id' => $block,
                ]);
            }

            [$accessToken, $plainToken, $plainOtp] = LoaAccessToken::issueForEmail($email, [
                'student_id'  => $parent?->student_id ?? $validated['student_id'],
                'first_name'  => $parent?->first_name ?? '',
                'middle_name' => $parent?->middle_name ?? null,
                'last_name'   => $parent?->last_name ?? '',
            ], $request->ip(), [
                'purpose' => $isUpdate ? 'update' : 'extension',
                'parent_loa_id' => $parent?->id,
            ]);

            if (Auth::check()) {
                Auth::logout();
            }
            $request->session()->regenerate(true);

            try {
                Mail::to($email)->send(new LoaOtpMail($plainOtp, $email));
            } catch (\Throwable $e) {
                report($e);
                $accessToken->delete();

                return back()
                    ->withInput()
                    ->withErrors(['email' => 'We could not send the verification code right now. Please try again in a moment.']);
            }

            return redirect()
                ->route('student.identity.verify', ['token' => $plainToken])
                ->with('otp_email', $email);
        }

        // New Leave: Step 1 - verify Student ID and name against SASO master list
        $validated = $request->validate([
            'student_id' => ['required', 'string', 'regex:/^\d{4}-\d{4,6}$/'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name'  => ['required', 'string', 'max:100'],
        ], [
            'student_id.regex'    => 'Student ID must follow the format YYYY-NNNNN, e.g. 2021-12345.',
            'student_id.required' => 'Please enter your Student ID number.',
            'first_name.required' => 'Please enter your first / given name.',
            'last_name.required'  => 'Please enter your last name.',
        ]);

        $official = StudentWhitelist::matchStudentRecord(
            $validated['student_id'],
            $validated['first_name'],
            $validated['last_name']
        );

        if (! $official) {
            return back()
                ->withInput()
                ->withErrors(['student_id' => StudentWhitelist::notListedMessage()]);
        }

        $active = LoaRequest::activeForStudentId($official->student_id);
        if ($active) {
            if ($active->status === 'approved') {
                return back()
                    ->withInput()
                    ->withErrors(['student_id' => 'You already have an approved leave. Use "Extend Leave" if you need to apply for more time.']);
            }

            return back()
                ->withInput()
                ->withErrors(['student_id' => "You already have an active LOA request in progress under control number {$active->control_number}."]);
        }

        // Section 6: Ensure student still has remaining allowable LOA duration (< 12 months used)
        $remaining = LoaRequest::remainingAllowableMonths($official->student_id);
        if ($remaining < 1.0) {
            return back()
                ->withInput()
                ->withErrors(['student_id' => 'You have reached the maximum allowable Leave of Absence limit of one (1) academic year (12 months).']);
        }

        $rejected = LoaRequest::latestRejectedForStudent($official->student_id);

        $request->session()->put('verified_student', [
            'student_id'              => $official->student_id,
            'first_name'              => $official->first_name,
            'middle_name'             => $official->middle_name,
            'last_name'               => $official->last_name,
            'gender'                  => $official->gender,
            'program'                 => $official->program,
            'email'                   => $rejected?->email ?: $official->email,
            'resubmit_loa_id'         => $rejected?->id,
            'resubmit_control_number' => $rejected?->control_number,
        ]);

        return redirect()->route('student.identity.email');
    }

    public function showEmail(Request $request): View|RedirectResponse
    {
        $verified = $request->session()->get('verified_student');
        if (! $verified) {
            return redirect()->route('student.identity');
        }

        return view('student.identity-email', [
            'student' => $verified,
        ]);
    }

    public function sendOtp(Request $request): RedirectResponse
    {
        $verified = $request->session()->get('verified_student');
        if (! $verified) {
            return redirect()->route('student.identity');
        }

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ], [
            'email.required' => 'Please enter your active email address.',
            'email.email'    => 'Please enter a valid email address.',
        ]);

        $email = strtolower(trim($validated['email']));

        $openLink = LoaAccessToken::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->where('otp_verified', true)
            ->exists();

        if ($openLink) {
            return back()->withInput()->withErrors(['email' => 'This email already has an active LOA request link. Please check your inbox.']);
        }

        if ($approvedReason = LoaRequest::approvedBlockReason($verified['student_id'], $email)) {
            return back()->withInput()->withErrors(['email' => $approvedReason]);
        }

        $resubmitLoaId = ! empty($verified['resubmit_loa_id']) ? (int) $verified['resubmit_loa_id'] : null;
        if (! $resubmitLoaId) {
            $resubmitLoaId = LoaRequest::latestRejectedForStudent($verified['student_id'])?->id;
        }

        [$accessToken, $plainToken, $plainOtp] = LoaAccessToken::issueForEmail($email, [
            'student_id'  => $verified['student_id'],
            'first_name'  => $verified['first_name'],
            'middle_name' => $verified['middle_name'] ?? null,
            'last_name'   => $verified['last_name'],
        ], $request->ip(), [
            'purpose'       => $resubmitLoaId ? 'resubmit' : 'leave',
            'parent_loa_id' => $resubmitLoaId,
        ]);

        if (Auth::check()) {
            Auth::logout();
        }
        $request->session()->regenerate(true);

        try {
            Mail::to($email)->send(new LoaOtpMail($plainOtp, $email));
        } catch (\Throwable $e) {
            report($e);
            $accessToken->delete();

            return back()
                ->withInput()
                ->withErrors(['email' => 'We could not send the verification code right now. Please try again in a moment.']);
        }

        return redirect()
            ->route('student.identity.verify', ['token' => $plainToken])
            ->with('otp_email', $email);
    }

    // ── Step 3: show OTP entry form ───────────────────────────────────────────

    public function showVerify(Request $request, string $token): View|RedirectResponse
    {
        $accessToken = $this->resolveToken($token);

        if (! $accessToken) {
            return $this->expiredIdentityRedirect($token);
        }

        // Already verified — go to check-email (form link was already sent)
        if ($accessToken->otp_verified) {
            return redirect()
                ->route('student.identity.sent')
                ->with('email', $accessToken->email)
                ->with('form_purpose', $accessToken->purpose);
        }

        return view('student.verify-otp', [
            'token' => $token,
            'email' => $accessToken->email,
            'isExtension' => $accessToken->isExtension(),
            'isUpdate' => $accessToken->isUpdate(),
        ]);
    }

    // ── Step 4: verify OTP, send form link email, show check-email page ──────

    public function verify(Request $request, string $token): RedirectResponse
    {
        $request->validate([
            'otp' => ['required', 'string', 'digits:6'],
        ], [
            'otp.required' => 'Please enter the 6-digit code from your email.',
            'otp.digits'   => 'The code must be exactly 6 digits.',
        ]);

        $accessToken = $this->resolveToken($token);

        if (! $accessToken) {
            return $this->expiredIdentityRedirect($token);
        }

        if ($accessToken->otp_verified) {
            // Already verified — send them to check-email (form link was already sent)
            return redirect()
                ->route('student.identity.sent')
                ->with('email', $accessToken->email)
                ->with('form_purpose', $accessToken->purpose);
        }

        if (! $accessToken->verifyOtp($request->input('otp'))) {
            return back()
                ->withErrors(['otp' => 'The code is incorrect or has expired. Check your email and try again.']);
        }

        if (! $accessToken->isExtension() && ! $accessToken->isUpdate()) {
            $isWhitelisted = filled($accessToken->student_id)
                ? (bool) StudentWhitelist::findByStudentId($accessToken->student_id)
                : (bool) StudentWhitelist::findByEmail($accessToken->email);

            if (! $isWhitelisted) {
                return back()->withErrors(['otp' => StudentWhitelist::notListedMessage()]);
            }
        }

        // Auto-save student's verified personal email in SASO directory (Checklist 2.3 & 12)
        if (filled($accessToken->student_id)) {
            $officialStudent = StudentWhitelist::findByStudentId($accessToken->student_id);
            if ($officialStudent) {
                $officialStudent->update(['email' => $accessToken->email]);
            }
        }

        // OTP correct — send either the resubmit link (if revising a rejected LOA) or the new form link
        if ($accessToken->isResubmit()) {
            $rejectedLoa = $accessToken->parentLoa
                ?: ($accessToken->parent_loa_id ? LoaRequest::find($accessToken->parent_loa_id) : null)
                ?: (filled($accessToken->student_id) ? LoaRequest::latestRejectedForStudent($accessToken->student_id) : null);

            if ($rejectedLoa && $rejectedLoa->status === 'rejected') {
                $plainResubmit = $rejectedLoa->issueResubmitToken();
                $formUrl = route('student.resubmit.show', ['token' => $plainResubmit]);

                try {
                    Mail::to($accessToken->email)->send(new LoaFormAccessMail($accessToken, $formUrl));
                } catch (\Throwable $e) {
                    report($e);
                    return back()
                        ->withErrors(['otp' => 'Email verified but we could not send your resubmit link. Please try again.']);
                }

                $accessToken->forceFill(['used_at' => now()])->save();

                return redirect()
                    ->route('student.identity.sent')
                    ->with('email', $accessToken->email)
                    ->with('form_purpose', 'resubmit');
            }
        }

        $formUrl = url('/loa/form/' . $token);

        try {
            Mail::to($accessToken->email)->send(new LoaFormAccessMail($accessToken, $formUrl));
        } catch (\Throwable $e) {
            report($e);
            return back()
                ->withErrors(['otp' => 'Email verified but we could not send your form link. Please try again.']);
        }

        // Show "check your email" page — form URL is only in the email
        return redirect()
            ->route('student.identity.sent')
            ->with('email', $accessToken->email)
            ->with('form_purpose', $accessToken->purpose);
    }

    // ── "Check your email" page — shown after OTP is verified and form link is sent ──

    public function sent(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('email')) {
            return redirect()->route('student.identity');
        }

        $purpose = $request->session()->get('form_purpose');

        return view('student.check-email', [
            'isExtension' => $purpose === 'extension',
            'isUpdate'    => $purpose === 'update',
            'isResubmit'  => $purpose === 'resubmit',
        ]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function resolveToken(string $plainToken): ?LoaAccessToken
    {
        $hash = LoaAccessToken::hashPlainToken($plainToken);

        return LoaAccessToken::query()
            ->where('token_hash', $hash)
            ->where('expires_at', '>', now())
            ->whereNull('used_at')
            ->first();
    }

    private function extensionBlockReason(string $studentId, string $email, ?LoaRequest $parent): ?string
    {
        if (LoaRequest::hasInFlightExtension($studentId, $email)) {
            return 'You already have a leave extension in progress. Only one extension request is allowed at a time.';
        }

        if (LoaRequest::hasInFlightUpdate($studentId, $email)) {
            return 'You currently have an early return update in progress. Please wait for it to finish review before filing an extension.';
        }

        if ($rejected = LoaRequest::latestRejectedForStudent($studentId)) {
            return "Your latest leave request ({$rejected->control_number}) was not approved and is awaiting resubmission. Please use the resubmit link sent to your email or Request LOA to revise it.";
        }

        if (! $parent) {
            return 'No approved leave was found that matches both this student number and email address.';
        }

        if ($parent->returned_at) {
            return 'This leave has already been marked as returned.';
        }

        if ($parent->did_not_enroll_at) {
            return 'This leave has already been recorded as did not enroll. Please contact SASO directly.';
        }

        // Section 6: Check maximum 12-month allowable LOA duration
        $remaining = LoaRequest::remainingAllowableMonths($studentId);
        if ($remaining <= 0) {
            return 'You have reached the maximum allowable Leave of Absence duration of one (1) academic year (12 months).';
        }

        if ($remaining < 1.0) {
            return 'You have reached the allowable Leave of Absence limit. Less than one (1) month remains, which does not meet the minimum leave duration.';
        }

        $openLink = LoaAccessToken::query()
            ->where('student_id', $studentId)
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('purpose', 'extension')
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->where('otp_verified', true)
            ->exists();

        if ($openLink) {
            return 'You already have a leave extension in progress. Only one extension request is allowed at a time.';
        }

        return null;
    }

    private function updateBlockReason(string $studentId, string $email, ?LoaRequest $parent): ?string
    {
        if (LoaRequest::hasInFlightUpdate($studentId, $email)) {
            return 'You already have an early return update in progress. Only one update request is allowed at a time.';
        }

        if (LoaRequest::hasInFlightExtension($studentId, $email)) {
            return 'You currently have a leave extension in progress. Please wait for it to finish review before filing an early return update.';
        }

        if ($rejected = LoaRequest::latestRejectedForStudent($studentId)) {
            return "Your latest leave request ({$rejected->control_number}) was not approved and is awaiting resubmission. Please use the resubmit link sent to your email or Request LOA to revise it.";
        }

        if (! $parent) {
            return 'No approved leave was found that matches both this student number and email address.';
        }

        if ($parent->returned_at) {
            return 'This leave has already been marked as returned.';
        }

        if ($parent->did_not_enroll_at) {
            return 'This leave has already been recorded as did not enroll. Please contact SASO directly.';
        }

        if ($parent->isOverdue()) {
            return 'The expected return date for this leave has already passed. Please contact SASO directly to record your return.';
        }

        // Section 11: If current duration is already 1 month or less, it cannot be shortened further
        if ($parent->durationInMonths() <= 1.0) {
            return 'Your approved leave is already at the minimum allowable duration of one (1) month and cannot be shortened further.';
        }

        $openLink = LoaAccessToken::query()
            ->where('student_id', $studentId)
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('purpose', 'update')
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->where('otp_verified', true)
            ->exists();

        if ($openLink) {
            return 'You already have an early return update in progress. Only one update request is allowed at a time.';
        }

        return null;
    }

    private function expiredIdentityRedirect(?string $token = null): RedirectResponse
    {
        $route = 'student.identity';

        if (filled($token)) {
            $access = LoaAccessToken::query()
                ->where('token_hash', LoaAccessToken::hashPlainToken($token))
                ->first();
            if ($access?->isUpdate()) {
                $route = 'student.update';
            } elseif ($access?->isExtension()) {
                $route = 'student.extend';
            }
        }

        return redirect()
            ->route($route)
            ->withErrors(['email' => 'This verification code expired. Request a new code below.']);
    }
}
