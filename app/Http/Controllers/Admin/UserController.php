<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Mail\StaffInvitationMail;
use App\Models\Department;
use App\Models\LoaRequest;
use App\Models\Program;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $roleFilter = (string) $request->query('role', '');
        $statusFilter = (string) $request->query('status', '');

        $expiryCutoff = now()->subHours(48);

        $counts = [
            'total'   => User::query()->count(),
            'active'  => User::query()->whereNotNull('invitation_accepted_at')->count(),
            'pending' => User::query()->whereNull('invitation_accepted_at')->count(),
            'expired' => User::query()
                ->whereNull('invitation_accepted_at')
                ->whereNotNull('invitation_sent_at')
                ->where('invitation_sent_at', '<', $expiryCutoff)
                ->count(),
        ];

        $users = User::query()
            ->with(['department', 'program'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $query->where(function ($sub) use ($like) {
                    $sub->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when(UserRole::tryFrom($roleFilter) !== null, function ($query) use ($roleFilter) {
                $query->where('role', $roleFilter);
            })
            ->when($statusFilter === 'active', function ($query) {
                $query->whereNotNull('invitation_accepted_at');
            })
            ->when($statusFilter === 'pending', function ($query) {
                $query->whereNull('invitation_accepted_at');
            })
            ->when($statusFilter === 'expired', function ($query) use ($expiryCutoff) {
                $query->whereNull('invitation_accepted_at')
                    ->whereNotNull('invitation_sent_at')
                    ->where('invitation_sent_at', '<', $expiryCutoff);
            })
            ->orderBy('name')
            ->get();

        return view('admin.users.index', [
            'users'   => $users,
            'roles'   => UserRole::cases(),
            'counts'  => $counts,
            'filters' => [
                'search' => $search,
                'role'   => $roleFilter,
                'status' => $statusFilter,
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.users.create', [
            'roles'       => UserRole::cases(),
            'departments' => Department::query()->orderBy('name')->get(),
            'dtePrograms' => $this->educationPrograms(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        ['role' => $role, 'validated' => $validated, 'department_id' => $departmentId, 'program_id' => $programId] = $this->validateStaffPayload($request);

        $user = User::create([
            'first_name'    => $validated['first_name'],
            'middle_name'   => $validated['middle_name'] ?? null,
            'last_name'     => $validated['last_name'],
            'email'         => strtolower($validated['email']),
            'password'      => bcrypt(\Illuminate\Support\Str::random(32)),
            'role'          => $validated['role'],
            'department_id' => $departmentId,
            'program_id'    => $programId,
        ]);

        try {
            $this->sendInvitation($user);
        } catch (\Throwable $e) {
            report($e);
            return redirect()
                ->route('admin.users.index')
                ->with('status', "User {$user->email} created but invitation email failed: {$e->getMessage()}. Use Resend to try again.");
        }

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Invitation sent to {$user->email}.");
    }

    public function edit(User $user): View|RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return redirect()->route('staff.profile');
        }

        return view('admin.users.edit', [
            'invitee'     => $user,
            'roles'       => UserRole::cases(),
            'departments' => Department::query()->orderBy('name')->get(),
            'dtePrograms' => $this->educationPrograms(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->withErrors(['role' => 'You cannot edit your own account here.']);
        }

        ['role' => $role, 'validated' => $validated, 'department_id' => $departmentId, 'program_id' => $programId] = $this->validateStaffPayload($request, $user);

        if (
            $user->role->is(UserRole::Administrator)
            && ! $role?->is(UserRole::Administrator)
            && User::query()->where('role', UserRole::Administrator->value)->count() <= 1
        ) {
            return back()->withInput()->withErrors(['role' => 'You cannot change the role of the last Administrator.']);
        }

        $attributes = [
            'first_name'    => $validated['first_name'],
            'middle_name'   => $validated['middle_name'] ?? null,
            'last_name'     => $validated['last_name'],
            'role'          => $validated['role'],
            'department_id' => $departmentId,
            'program_id'    => $programId,
        ];

        $wasActivated = $user->isActivated();
        $normalizedEmail = strtolower($validated['email']);
        $emailChanged = $normalizedEmail !== strtolower($user->email);

        if ($emailChanged) {
            $attributes['email'] = $normalizedEmail;
            if (! $wasActivated) {
                $attributes['invitation_token'] = null;
                $attributes['invitation_sent_at'] = null;
            }
        }

        $user->update($attributes);

        if ($emailChanged && $wasActivated) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        $message = match (true) {
            $emailChanged && ! $wasActivated => "{$user->name}'s account and email have been updated. Use Resend or Get Link to send a fresh invitation.",
            $emailChanged && $wasActivated   => "{$user->name}'s login email has been updated to {$user->email}. Let them know to sign in with the new address.",
            default                          => "{$user->name}'s account has been updated.",
        };

        return redirect()
            ->route('admin.users.index')
            ->with('status', $message);
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->withErrors(['delete' => 'You cannot delete your own account.']);
        }

        if (
            $user->role->is(UserRole::Administrator)
            && User::query()->where('role', UserRole::Administrator->value)->count() <= 1
        ) {
            return back()->withErrors(['delete' => 'You cannot remove the last Administrator.']);
        }

        $hasLoaHistory = LoaRequest::query()
            ->where(function ($query) use ($user) {
                $query->where('program_coordinator_by', $user->id)
                    ->orWhere('dept_head_by', $user->id)
                    ->orWhere('saso_by', $user->id)
                    ->orWhere('registrar_by', $user->id)
                    ->orWhere('guidance_by', $user->id)
                    ->orWhere('campus_director_by', $user->id)
                    ->orWhere('rejected_by', $user->id)
                    ->orWhere('encoded_by', $user->id);
            })
            ->exists();

        if ($hasLoaHistory) {
            return back()->withErrors([
                'delete' => "Cannot remove {$user->name} because they are recorded as a reviewing officer on existing LOA application(s).",
            ]);
        }

        $name = $user->name;

        try {
            $user->delete();
        } catch (QueryException $e) {
            report($e);

            return back()->withErrors([
                'delete' => "Cannot remove {$user->name} because their account is referenced by existing LOA records.",
            ]);
        }

        return redirect()
            ->route('admin.users.index')
            ->with('status', "{$name} has been removed.");
    }

    public function resend(User $user): RedirectResponse
    {
        if ($user->isActivated()) {
            return back()->with('status', "{$user->name}'s account is already active.");
        }

        try {
            $this->sendInvitation($user);
        } catch (\Throwable $e) {
            report($e);
            return back()->withErrors(['resend' => "Failed to send email: {$e->getMessage()}"]);
        }

        return back()->with('status', "Invitation resent to {$user->email}.");
    }

    public function getLink(User $user): RedirectResponse
    {
        if ($user->isActivated()) {
            return back()->with('status', "{$user->name}'s account is already active — no invite link needed.");
        }

        // Regenerate the token and flash the plain URL so admin can copy it manually.
        $plain    = $user->generateInvitationToken();
        $setupUrl = route('invitation.show', ['token' => $plain]);

        return back()->with([
            'invite_link'       => $setupUrl,
            'invite_link_for'   => $user->name,
        ]);
    }

    private function sendInvitation(User $user): void
    {
        $plain    = $user->generateInvitationToken();
        $setupUrl = route('invitation.show', ['token' => $plain]);

        Mail::to($user->email)->send(
            new StaffInvitationMail($user, $setupUrl, auth()->user()->name)
        );
    }

    private function educationDepartmentId(): ?int
    {
        return Department::query()
            ->where('code', LoaRequest::EDUCATION_DEPARTMENT_CODE)
            ->value('id');
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Program> */
    private function educationPrograms(): \Illuminate\Database\Eloquent\Collection
    {
        $dteId = $this->educationDepartmentId();
        if (! $dteId) {
            return new \Illuminate\Database\Eloquent\Collection();
        }

        return Program::query()
            ->where('department_id', $dteId)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    /**
     * Validate staff account payload and derive department/program assignments for store & update.
     *
     * @return array{role: ?UserRole, validated: array<string, mixed>, department_id: ?int, program_id: ?int}
     */
    private function validateStaffPayload(Request $request, ?User $ignoreUser = null): array
    {
        if ($request->has('email')) {
            $request->merge([
                'email' => strtolower(trim((string) $request->input('email'))),
            ]);
        }

        $role = UserRole::tryFrom((string) $request->input('role'));
        $dteId = $this->educationDepartmentId();

        $emailUnique = Rule::unique('users', 'email');
        if ($ignoreUser) {
            $emailUnique->ignore($ignoreUser->id);
        }

        $validated = $request->validate([
            'first_name'    => ['required', 'string', 'max:100'],
            'middle_name'   => ['nullable', 'string', 'max:100'],
            'last_name'     => ['required', 'string', 'max:100'],
            'email'         => ['required', 'email', 'max:255', $emailUnique],
            'role'          => ['required', Rule::in(array_map(fn (UserRole $r) => $r->value, UserRole::cases()))],
            'department_id' => [
                Rule::requiredIf($role?->needsDepartment() ?? false),
                'nullable',
                'exists:departments,id',
            ],
            'program_id'    => [
                Rule::requiredIf($role?->needsProgram() ?? false),
                'nullable',
                Rule::exists('programs', 'id')->where(fn ($q) => $q->where('department_id', $dteId ?: 0)),
            ],
        ], [
            'program_id.required' => 'Please select an Education program for the Program Coordinator.',
            'program_id.exists'   => 'Program Coordinators can only be assigned to programs under the Department of Teacher Education.',
        ]);

        $programId = $role?->needsProgram() ? (int) $validated['program_id'] : null;
        $departmentId = match (true) {
            $role?->needsProgram() ?? false    => $dteId,
            $role?->needsDepartment() ?? false => (int) $validated['department_id'],
            default                            => null,
        };

        return [
            'role'          => $role,
            'validated'     => $validated,
            'department_id' => $departmentId,
            'program_id'    => $programId,
        ];
    }
}
