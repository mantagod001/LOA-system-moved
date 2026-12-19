<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Support\PersonName;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'password',
        'role',
        'department_id',
        'program_id',
        'invitation_token',
        'invitation_sent_at',
        'invitation_accepted_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'invitation_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at'        => 'datetime',
            'password'                 => 'hashed',
            'role'                     => UserRole::class,
            'invitation_sent_at'       => 'datetime',
            'invitation_accepted_at'   => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $user) {
            $user->middle_name = PersonName::normalizeMiddle($user->middle_name);

            if (filled($user->first_name) || filled($user->last_name)) {
                $user->first_name = PersonName::collapse($user->first_name);
                $user->last_name  = PersonName::collapse($user->last_name);
                $user->name       = PersonName::compose($user->first_name, $user->middle_name, $user->last_name);
            }
        });
    }

    public function displayName(): string
    {
        if (filled($this->first_name) || filled($this->last_name)) {
            return PersonName::compose($this->first_name, $this->middle_name, $this->last_name);
        }

        return (string) $this->name;
    }

    public function displayNameWithInitial(): string
    {
        if (filled($this->first_name) || filled($this->last_name)) {
            return PersonName::composeWithInitial($this->first_name, $this->middle_name, $this->last_name);
        }

        return (string) $this->name;
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function scopeDescription(string $fallback = 'Campus-wide'): string
    {
        if ($this->role->needsProgram()) {
            return $this->program?->code
                ? "{$this->program->code} ({$this->department?->code})"
                : ($this->department?->name ?? 'Unassigned program');
        }

        if ($this->role->needsDepartment()) {
            return $this->department?->name ?? 'Unassigned department';
        }

        return $fallback;
    }

    // ── Invitation helpers ────────────────────────────────────────────────────

    /** Whether the account setup has been completed by the invited user. */
    public function isActivated(): bool
    {
        return $this->invitation_accepted_at !== null;
    }

    /** Whether an invitation was sent but not yet accepted. */
    public function isPendingInvitation(): bool
    {
        return $this->invitation_sent_at !== null && $this->invitation_accepted_at === null;
    }

    /** Whether a pending invitation has passed the 48-hour expiry window. */
    public function isInvitationExpired(): bool
    {
        return ! $this->isActivated()
            && $this->invitation_sent_at !== null
            && $this->invitation_sent_at->lt(now()->subHours(48));
    }

    /**
     * Generate a plain invitation token, store its SHA-256 hash, return the plain token.
     * The plain token is placed in the invite URL — the hash is what we store.
     */
    public function generateInvitationToken(): string
    {
        $plain = Str::random(48);

        $this->forceFill([
            'invitation_token'    => hash('sha256', $plain),
            'invitation_sent_at'  => now(),
            'invitation_accepted_at' => null,
        ])->save();

        return $plain;
    }

    /** Find a user by a plain invitation token (hashes it then queries). */
    public static function findByInvitationToken(string $plain): ?self
    {
        return static::query()
            ->where('invitation_token', hash('sha256', $plain))
            ->first();
    }

    // ── Authorization helpers ─────────────────────────────────────────────────

    public function canViewLoaRequest(LoaRequest $request): bool
    {
        if ($this->role->is(UserRole::ProgramCoordinator)) {
            return $this->program_id !== null
                && $request->requiresProgramCoordinator()
                && (int) $request->program_id === (int) $this->program_id;
        }

        if ($this->role->is(UserRole::DepartmentHead)) {
            if ($this->department_id === null || (int) $request->department_id !== (int) $this->department_id) {
                return false;
            }

            if ($request->requiresProgramCoordinator()) {
                return $request->program_coordinator_status?->is(\App\Enums\ApprovalStageStatus::Approved)
                    || $request->dept_head_status !== null
                    || $request->status === 'approved';
            }

            return true;
        }

        if ($this->role->is(UserRole::SasoOfficer)) {
            return $request->dept_head_status?->is(\App\Enums\ApprovalStageStatus::Approved)
                || $request->saso_status !== null
                || $request->encoded_by !== null
                || $request->status === 'approved';
        }

        if ($this->role->is(UserRole::CampusDirector)) {
            return $request->saso_status?->is(\App\Enums\ApprovalStageStatus::Approved)
                || $request->campus_director_status !== null
                || $request->status === 'approved';
        }

        return true;
    }
}
