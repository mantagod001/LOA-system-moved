<?php

namespace App\Models;

use App\Enums\AcademicSemester;
use App\Enums\ApprovalStageStatus;
use App\Enums\AttachmentCategory;
use App\Enums\UserRole;
use App\Support\PersonName;
use App\Mail\LoaApprovedMail;
use App\Mail\LoaDiscontinuedMail;
use App\Mail\LoaExceededNoticeMail;
use App\Mail\LoaOutcomeNoticeMail;
use App\Mail\LoaRejectedMail;
use App\Mail\LoaResubmittedStaffMail;
use App\Mail\LoaStaffNotificationMail;
use App\Models\LoaRejectionHistory;
use App\Support\OutboundMail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Mail;

class LoaRequest extends Model
{
    public const EDUCATION_DEPARTMENT_CODE = 'DTE';

    protected $fillable = [
        'control_number',
        'loa_access_token_id',
        'student_id',
        'full_name',
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'department_id',
        'program_id',
        'year_level',
        'academic_year',
        'semester',
        'start_date',
        'return_date',
        'reason',
        'parent_full_name',
        'parent_first_name',
        'parent_middle_name',
        'parent_last_name',
        'parent_relationship',
        'parent_phone',
        'status',
        'is_extension',
        'is_update',
        'parent_loa_id',
        'submitted_at',
        'program_coordinator_status',
        'program_coordinator_at',
        'program_coordinator_by',
        'dept_head_status',
        'dept_head_at',
        'dept_head_by',
        'saso_status',
        'saso_at',
        'saso_by',
        'campus_director_status',
        'campus_director_at',
        'campus_director_by',
        'rejected_at',
        'rejected_by',
        'rejection_reason',
        'discontinued_at',
        'discontinued_by',
        'discontinuation_reason',
        'returned_at',
        'returned_by',
        'did_not_enroll_at',
        'did_not_enroll_by',
        'did_not_enroll_academic_year',
        'did_not_enroll_semester',
        'return_reminder_sent_at',
        'exceeded_notice_sent_at',
        'encoded_by',
        'resubmit_token_hash',
        'resubmit_token_expires_at',
        'resubmit_count',
    ];

    protected function casts(): array
    {
        return [
            'start_date'              => 'date',
            'return_date'             => 'date',
            'submitted_at'            => 'datetime',
            'is_extension'            => 'boolean',
            'is_update'                  => 'boolean',
            'program_coordinator_at'     => 'datetime',
            'dept_head_at'               => 'datetime',
            'saso_at'                    => 'datetime',
            'campus_director_at'         => 'datetime',
            'rejected_at'                => 'datetime',
            'discontinued_at'            => 'datetime',
            'returned_at'                => 'datetime',
            'did_not_enroll_at'          => 'datetime',
            'return_reminder_sent_at'    => 'datetime',
            'exceeded_notice_sent_at'    => 'datetime',
            'did_not_enroll_semester'    => AcademicSemester::class,
            'resubmit_token_expires_at'  => 'datetime',
            'program_coordinator_status' => ApprovalStageStatus::class,
            'dept_head_status'           => ApprovalStageStatus::class,
            'saso_status'             => ApprovalStageStatus::class,
            'campus_director_status'  => ApprovalStageStatus::class,
            'semester'                => AcademicSemester::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $loa) {
            $loa->middle_name        = PersonName::normalizeMiddle($loa->middle_name);
            $loa->parent_middle_name = PersonName::normalizeMiddle($loa->parent_middle_name);

            if (filled($loa->first_name) || filled($loa->last_name)) {
                $loa->first_name = PersonName::collapse($loa->first_name);
                $loa->last_name  = PersonName::collapse($loa->last_name);
                $loa->full_name  = self::composeName($loa->first_name, $loa->middle_name, $loa->last_name);
            }

            if (filled($loa->parent_first_name) || filled($loa->parent_last_name)) {
                $loa->parent_first_name = PersonName::collapse($loa->parent_first_name);
                $loa->parent_last_name  = PersonName::collapse($loa->parent_last_name);
                $loa->parent_full_name  = self::composeName(
                    $loa->parent_first_name,
                    $loa->parent_middle_name,
                    $loa->parent_last_name,
                );
            }
        });
    }

    public static function composeName(?string $first, ?string $middle, ?string $last): string
    {
        return PersonName::compose($first, $middle, $last);
    }

    public function academicTermLabel(): string
    {
        $semester = $this->semester instanceof AcademicSemester ? $this->semester->label() : null;
        $year = $this->academic_year;

        if (! $semester && ! $year) {
            return '—';
        }

        return trim(($semester ?? '').' '.($year ?? '')) ?: '—';
    }

    /** @return array{year: string, semester: AcademicSemester}|null */
    public function expectedReturnTerm(): ?array
    {
        if (! $this->return_date) {
            return null;
        }

        return AcademicSemester::guessFromDate($this->return_date);
    }

    public function expectedReturnTermLabel(): string
    {
        $term = $this->expectedReturnTerm();
        if (! $term) {
            return '—';
        }

        return $term['semester']->label().' '.$term['year'];
    }

    public function didNotEnrollTermLabel(): string
    {
        $semester = $this->did_not_enroll_semester instanceof AcademicSemester
            ? $this->did_not_enroll_semester->label()
            : null;
        $year = $this->did_not_enroll_academic_year;

        if (! $semester && ! $year) {
            return '—';
        }

        return trim(($semester ?? '').' '.($year ?? '')) ?: '—';
    }

    public function didNotEnroll(): bool
    {
        return $this->did_not_enroll_at !== null;
    }

    /** Display value for the +63 phone field: 917-123-4567 */
    public function parentPhoneForInput(): string
    {
        $digits = preg_replace('/\D/', '', (string) $this->parent_phone) ?? '';

        if (str_starts_with($digits, '63') && strlen($digits) > 10) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        $digits = substr($digits, 0, 10);

        if (strlen($digits) !== 10) {
            return $digits;
        }

        return substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6);
    }

    public function accessToken(): BelongsTo
    {
        return $this->belongsTo(LoaAccessToken::class, 'loa_access_token_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(LoaAttachment::class);
    }

    public function parentLoa(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_loa_id');
    }

    public function extensions(): HasMany
    {
        return $this->hasMany(self::class, 'parent_loa_id');
    }

    public function isExtension(): bool
    {
        return (bool) $this->is_extension;
    }

    public function isUpdate(): bool
    {
        return (bool) $this->is_update;
    }

    public function programCoordinatorActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'program_coordinator_by');
    }

    public function deptHeadActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dept_head_by');
    }

    public function sasoActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saso_by');
    }

    public function campusDirectorActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'campus_director_by');
    }

    public function rejectedByActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function discontinuedByActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discontinued_by');
    }

    public function returnedByActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    public function didNotEnrollByActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'did_not_enroll_by');
    }

    public function encodedByActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'encoded_by');
    }

    public function rejectionHistory(): HasMany
    {
        return $this->hasMany(LoaRejectionHistory::class)->orderBy('rejected_at');
    }

    public function isSubmitted(): bool
    {
        return $this->status !== 'draft' && filled($this->control_number);
    }

    public function scopeBlockingNewRequest($query)
    {
        return $query
            ->withoutSuperseded()
            ->whereNull('returned_at')
            ->whereNotIn('status', ['rejected', 'discontinued'])
            ->where(function ($q) {
                $q->where('status', '!=', 'draft')
                    ->orWhereHas('accessToken', function ($token) {
                        $token->where('expires_at', '>', now())->whereNull('used_at');
                    });
            });
    }

    public function scopeScopeForUser(Builder $query, User $user): Builder
    {
        if ($user->role->is(UserRole::ProgramCoordinator)) {
            if ($user->program_id === null) {
                return $query->whereRaw('1 = 0');
            }

            return $query
                ->where('program_id', $user->program_id)
                ->whereHas('department', fn (Builder $d) => $d->whereRaw('UPPER(code) = ?', [self::EDUCATION_DEPARTMENT_CODE]));
        }

        if ($user->role->is(UserRole::DepartmentHead)) {
            if ($user->department_id === null) {
                return $query->whereRaw('1 = 0');
            }

            return $query
                ->where('department_id', $user->department_id)
                ->where(function (Builder $q) {
                    $q->whereDoesntHave('department', fn (Builder $d) => $d->whereRaw('UPPER(code) = ?', [self::EDUCATION_DEPARTMENT_CODE]))
                        ->orWhere('program_coordinator_status', ApprovalStageStatus::Approved->value)
                        ->orWhereNotNull('dept_head_status')
                        ->orWhere('status', 'approved');
                });
        }

        if ($user->role->is(UserRole::SasoOfficer)) {
            return $query->where(function (Builder $q) {
                $q->where('dept_head_status', ApprovalStageStatus::Approved->value)
                    ->orWhereNotNull('saso_status')
                    ->orWhereNotNull('encoded_by')
                    ->orWhere('status', 'approved');
            });
        }

        if ($user->role->is(UserRole::CampusDirector)) {
            return $query->where(function (Builder $q) {
                $q->where('saso_status', ApprovalStageStatus::Approved->value)
                    ->orWhereNotNull('campus_director_status')
                    ->orWhere('status', 'approved');
            });
        }

        return $query;
    }

    public function scopeWithoutSuperseded(Builder $query): Builder
    {
        return $query->whereDoesntHave('extensions', function ($q) {
            $q->where('status', '!=', 'draft');
        })->whereNotExists(function ($sub) {
            $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                ->from('loa_requests as newer_sibling')
                ->whereColumn('newer_sibling.parent_loa_id', 'loa_requests.parent_loa_id')
                ->whereNotNull('loa_requests.parent_loa_id')
                ->where('newer_sibling.status', '!=', 'draft')
                ->whereColumn('newer_sibling.id', '>', 'loa_requests.id');
        });
    }

    public function scopeWithoutApprovedSuccessor(Builder $query): Builder
    {
        return $query->whereDoesntHave('extensions', function ($q) {
            $q->where('status', 'approved');
        });
    }

    public function hasActiveExtension(): bool
    {
        if ($this->relationLoaded('extensions')) {
            return $this->extensions->where('status', '!=', 'draft')->isNotEmpty();
        }

        return $this->extensions()->where('status', '!=', 'draft')->exists();
    }

    public function activeExtension(): ?self
    {
        if ($this->relationLoaded('extensions')) {
            return $this->extensions->where('is_extension', true)->where('status', '!=', 'draft')->first();
        }

        return $this->extensions()->where('is_extension', true)->where('status', '!=', 'draft')->first();
    }

    public function hasActiveUpdate(): bool
    {
        if ($this->relationLoaded('extensions')) {
            return $this->extensions->where('is_update', true)->where('status', '!=', 'draft')->isNotEmpty();
        }

        return $this->extensions()->where('is_update', true)->where('status', '!=', 'draft')->exists();
    }

    public function activeUpdate(): ?self
    {
        if ($this->relationLoaded('extensions')) {
            return $this->extensions->where('is_update', true)->where('status', '!=', 'draft')->first();
        }

        return $this->extensions()->where('is_update', true)->where('status', '!=', 'draft')->first();
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query
            ->where('status', 'approved')
            ->whereNull('returned_at')
            ->whereNull('did_not_enroll_at')
            ->whereNotNull('return_date')
            ->whereDate('return_date', '<', now()->toDateString())
            ->whereDoesntHave('extensions', function ($extensions) {
                $extensions->where('status', 'approved');
            });
    }

    public function scopeDidNotEnroll(Builder $query): Builder
    {
        return $query->whereNotNull('did_not_enroll_at');
    }

    public function scopeApplyStatusFilter(Builder $query, ?string $status): Builder
    {
        if (! $status) {
            return $query;
        }

        if ($status === 'overdue') {
            return $query->overdue();
        }

        if ($status === 'returned') {
            return $query->whereNotNull('returned_at');
        }

        if ($status === 'did_not_enroll') {
            return $query->didNotEnroll();
        }

        if ($status === 'extension') {
            return $query->where('is_extension', true)->where('status', '!=', 'draft');
        }

        return $query->where('status', $status);
    }

    public function isOverdue(): bool
    {
        if ($this->status !== 'approved' || $this->returned_at || $this->did_not_enroll_at || ! $this->return_date) {
            return false;
        }

        if ($this->return_date->toDateString() >= now()->toDateString()) {
            return false;
        }

        if ($this->relationLoaded('extensions')) {
            return $this->extensions->where('status', 'approved')->isEmpty();
        }

        return ! $this->extensions()->where('status', 'approved')->exists();
    }

    public function daysOverdue(): int
    {
        if (! $this->isOverdue()) {
            return 0;
        }

        return (int) abs($this->return_date->copy()->startOfDay()->diffInDays(now()->startOfDay()));
    }

    public function statusLabel(): string
    {
        return match (strtolower($this->status)) {
            'submitted' => 'Submitted',
            'rejected' => 'Rejected',
            'discontinued' => 'Withdrawn / Discontinued',
            'draft' => 'Draft',
            'approved' => 'Approved',
            default => ucfirst(str_replace(['_', '-'], ' ', $this->status ?? 'unknown')),
        };
    }

    public function statusBadgeClasses(): string
    {
        return match (strtolower($this->status)) {
            'submitted' => 'border border-maroon-600 text-maroon-800 bg-maroon-50 rounded-full px-3 py-1 text-xs font-medium',
            'rejected' => 'border border-red-600 text-white bg-red-600 rounded-full px-3 py-1 text-xs font-medium',
            'discontinued' => 'border border-gray-500 text-white bg-gray-500 rounded-full px-3 py-1 text-xs font-medium',
            'draft' => 'border border-yellow-500 text-yellow-800 bg-yellow-50 rounded-full px-3 py-1 text-xs font-medium',
            default => 'border border-gray-600 text-gray-800 bg-gray-50 rounded-full px-3 py-1 text-xs font-medium',
        };
    }

    public function assignControlNumber(): void
    {
        if ($this->control_number) {
            return;
        }

        // Extensions and updates increment the original leave's revision suffix & count
        if ($this->isExtension() || $this->isUpdate()) {
            $parent = $this->parentLoa ?: ($this->parent_loa_id ? static::find($this->parent_loa_id) : null);
            if ($parent?->control_number) {
                $this->control_number = $parent->nextControlNumber();
                $this->resubmit_count = (int) $parent->resubmit_count + 1;
                return;
            }
        }

        $year = now()->year;
        $prefix = 'EVSU-OC-LOA';
        $pattern = '/^' . preg_quote($prefix, '/') . '-' . $year . '-(\d+)/';
        $maxSequence = 0;

        static::query()
            ->whereNull('parent_loa_id')
            ->whereNotNull('control_number')
            ->where('control_number', 'like', "{$prefix}-{$year}-%")
            ->pluck('control_number')
            ->each(function (string $controlNumber) use ($pattern, &$maxSequence): void {
                if (preg_match($pattern, $controlNumber, $matches)) {
                    $maxSequence = max($maxSequence, (int) $matches[1]);
                }
            });

        $this->control_number = sprintf('%s-%d-%04d', $prefix, $year, $maxSequence + 1);
    }

    /**
     * Calculate duration of this leave in months (rounded to 1 decimal place).
     */
    public function durationInMonths(): float
    {
        if (! $this->start_date || ! $this->return_date) {
            return 0.0;
        }

        $start = $this->start_date->copy()->startOfDay();
        $return = $this->return_date->copy()->startOfDay();

        if ($return->lte($start)) {
            return 0.0;
        }

        return round($start->floatDiffInMonths($return), 1);
    }

    /**
     * Format duration into a human-friendly string (e.g., "5 months", "1 month", "5.5 months").
     */
    public function durationLabel(): string
    {
        $months = $this->durationInMonths();
        if ($months <= 0) {
            return '0 months';
        }

        $formatted = (floatval(intval($months)) === floatval($months)) ? (string) intval($months) : (string) $months;

        return $formatted . ' ' . ($months == 1.0 ? 'month' : 'months');
    }

    public function rootLoaId(): int
    {
        $current = $this;
        $seen = [$this->id];

        while ($current->parent_loa_id && ! in_array($current->parent_loa_id, $seen, true)) {
            $seen[] = $current->parent_loa_id;
            $parent = $current->relationLoaded('parentLoa')
                ? $current->parentLoa
                : static::find($current->parent_loa_id);

            if (! $parent) {
                break;
            }

            $current = $parent;
        }

        return $current->id;
    }

    /**
     * Calculate cumulative used LOA months for a student across all approved leaves.
     * For leaves with extensions/updates, walks down to the latest approved descendant
     * to avoid double-counting the parent.
     */
    public static function cumulativeUsedMonths(string $studentId, ?int $excludeLoaId = null): float
    {
        // Find all approved root LOAs (parent_loa_id is null)
        $rootLeaves = static::query()
            ->where('student_id', $studentId)
            ->whereNull('parent_loa_id')
            ->where('status', 'approved')
            ->when($excludeLoaId, fn ($q) => $q->where('id', '!=', $excludeLoaId))
            ->get();

        $totalMonths = 0.0;

        foreach ($rootLeaves as $root) {
            $cursor = static::resolveLatestDescendant($root, true);

            $effectiveReturn = $cursor->return_date;
            $start = $root->start_date;

            if ($start && $effectiveReturn && $effectiveReturn->gt($start)) {
                $totalMonths += round($start->copy()->startOfDay()->floatDiffInMonths($effectiveReturn->copy()->startOfDay()), 1);
            }
        }

        return round($totalMonths, 1);
    }

    private static function resolveLatestDescendant(self $root, bool $approvedOnly): self
    {
        $cursor = $root;
        $seen = [$cursor->id];

        while (true) {
            $query = $cursor->extensions()->latest('id');
            if ($approvedOnly) {
                $query->where('status', 'approved');
            } else {
                $query->whereNotIn('status', ['draft', 'rejected', 'discontinued']);
            }

            $next = $query->first();
            if (! $next || in_array($next->id, $seen, true)) {
                break;
            }

            $seen[] = $next->id;
            $cursor = $next;
        }

        return $cursor;
    }

    /**
     * Collect effective non-canceled (approved or submitted) leave periods for a student.
     * Rejected, draft, and discontinued leaves are excluded so cancelled/rejected dates remain available.
     *
     * @return list<array{start: \Illuminate\Support\Carbon, end: \Illuminate\Support\Carbon}>
     */
    public static function nonCanceledLeavePeriodsForStudent(string $studentId, ?int $excludeRootLoaId = null): array
    {
        if (blank($studentId)) {
            return [];
        }

        $rootLeaves = static::query()
            ->where('student_id', $studentId)
            ->whereNull('parent_loa_id')
            ->whereNotIn('status', ['draft', 'rejected', 'discontinued'])
            ->when($excludeRootLoaId, fn ($q) => $q->where('id', '!=', $excludeRootLoaId))
            ->get();

        $periods = [];

        foreach ($rootLeaves as $root) {
            $cursor = static::resolveLatestDescendant($root, false);

            if ($root->start_date && $cursor->return_date) {
                $periods[] = [
                    'start' => $root->start_date->copy()->startOfDay(),
                    'end'   => $cursor->return_date->copy()->startOfDay(),
                ];
            }
        }

        return $periods;
    }

    /**
     * Earliest allowed start date (Y-m-d) after any prior non-canceled leave.
     */
    public static function minAllowedStartDateForStudent(string $studentId, ?int $excludeRootLoaId = null): ?string
    {
        $periods = static::nonCanceledLeavePeriodsForStudent($studentId, $excludeRootLoaId);
        if ($periods === []) {
            return null;
        }

        $latestEnd = collect($periods)
            ->max(fn (array $period) => $period['end']->timestamp);

        return $latestEnd
            ? \Illuminate\Support\Carbon::createFromTimestamp($latestEnd)->addDay()->toDateString()
            : null;
    }

    /**
     * Latest non-canceled leave period for display or date-lock validation.
     *
     * @return array{start: \Illuminate\Support\Carbon, end: \Illuminate\Support\Carbon}|null
     */
    public static function latestNonCanceledLeavePeriod(string $studentId, ?int $excludeRootLoaId = null): ?array
    {
        $periods = static::nonCanceledLeavePeriodsForStudent($studentId, $excludeRootLoaId);
        if ($periods === []) {
            return null;
        }

        return collect($periods)
            ->sortByDesc(fn (array $period) => $period['end']->timestamp)
            ->first();
    }

    /**
     * Check whether a proposed start date falls on or before any previous non-canceled leave's end date.
     */
    public static function previousLeaveDateConflict(string $studentId, \Illuminate\Support\Carbon $startDate, ?int $excludeRootLoaId = null): ?string
    {
        $latestPeriod = static::latestNonCanceledLeavePeriod($studentId, $excludeRootLoaId);
        if (! $latestPeriod) {
            return null;
        }

        if ($startDate->copy()->startOfDay()->lte($latestPeriod['end'])) {
            $nextAllowed = $latestPeriod['end']->copy()->addDay();

            return 'You cannot select a leave date on or before a previous non-canceled leave ('
                . $latestPeriod['start']->format('F j, Y')
                . ' – '
                . $latestPeriod['end']->format('F j, Y')
                . '). Choose a start date on or after '
                . $nextAllowed->format('F j, Y')
                . '.';
        }

        return null;
    }

    /**
     * Remaining allowable leave duration in months (out of 12 max).
     */
    public static function remainingAllowableMonths(string $studentId, ?int $excludeLoaId = null): float
    {
        $used = static::cumulativeUsedMonths($studentId, $excludeLoaId);

        return max(0.0, round(12.0 - $used, 1));
    }

    public function requiresProgramCoordinator(): bool
    {
        if (! $this->department_id) {
            return false;
        }

        $dept = ($this->relationLoaded('department') && (int) $this->department?->id === (int) $this->department_id)
            ? $this->department
            : Department::query()->find($this->department_id);

        return strtoupper((string) $dept?->code) === self::EDUCATION_DEPARTMENT_CODE;
    }

    /** @return list<string> */
    public function approvalStageOrder(): array
    {
        return $this->requiresProgramCoordinator()
            ? ['program_coordinator', 'dept_head', 'saso', 'campus_director']
            : ['dept_head', 'saso', 'campus_director'];
    }

    public function firstStageKey(): string
    {
        return $this->approvalStageOrder()[0];
    }

    public static function stageLabel(string $key): string
    {
        return match ($key) {
            'program_coordinator' => 'Program Coordinator',
            'dept_head'           => 'Department Head',
            'saso'                => 'SASO Officer',
            'campus_director'     => 'Campus Director',
            default               => ucfirst(str_replace('_', ' ', $key)),
        };
    }

    public function stageStatus(string $key): ?ApprovalStageStatus
    {
        return $this->{$key.'_status'} ?? null;
    }

    /**
     * @return list<array{key: string, label: string, status: ?ApprovalStageStatus, actor: ?User, at: mixed}>
     */
    public function timelineStages(): array
    {
        $rows = [];
        foreach ($this->approvalStageOrder() as $key) {
            $rows[] = [
                'key'    => $key,
                'label'  => self::stageLabel($key),
                'status' => $this->stageStatus($key),
                'actor'  => match ($key) {
                    'program_coordinator' => $this->programCoordinatorActor,
                    'dept_head'           => $this->deptHeadActor,
                    'saso'                => $this->sasoActor,
                    'campus_director'     => $this->campusDirectorActor,
                    default               => null,
                },
                'at'     => $this->{$key.'_at'} ?? null,
            ];
        }

        return $rows;
    }

    public function determineCurrentStage(): string
    {
        if ($this->status === 'rejected') {
            return 'rejected';
        }

        if ($this->status === 'discontinued') {
            return 'discontinued';
        }

        $approved = 0;
        foreach ($this->approvalStageOrder() as $key) {
            $status = $this->stageStatus($key);
            if ($status === null || $status->is(ApprovalStageStatus::Pending)) {
                return $key;
            }
            if ($status->is(ApprovalStageStatus::Rejected)) {
                return 'rejected';
            }
            if ($status->is(ApprovalStageStatus::Approved)) {
                $approved++;
            }
        }

        if ($approved === count($this->approvalStageOrder())) {
            return 'done';
        }

        return 'unknown';
    }

    public function currentStageLabel(): string
    {
        return match ($this->determineCurrentStage()) {
            'program_coordinator' => 'Pending: Program Coordinator',
            'dept_head'           => 'Pending: Dept Head',
            'saso'                => 'Pending: SASO',
            'campus_director'     => 'Pending: Campus Director',
            'done'                => 'Fully Approved',
            'rejected'            => 'Rejected',
            'discontinued'        => 'Withdrawn / Discontinued',
            default               => 'Unknown',
        };
    }

    public function currentStageStatus(): ?ApprovalStageStatus
    {
        $stage = $this->determineCurrentStage();

        if (! in_array($stage, $this->approvalStageOrder(), true)) {
            return null;
        }

        return $this->stageStatus($stage);
    }

    public function roleStageKey(User $user): ?string
    {
        return match ($user->role) {
            UserRole::ProgramCoordinator => 'program_coordinator',
            UserRole::DepartmentHead     => 'dept_head',
            UserRole::SasoOfficer        => 'saso',
            UserRole::CampusDirector     => 'campus_director',
            default                      => null,
        };
    }

    public function priorStagesAllApproved(string $stageKey): bool
    {
        $order = $this->approvalStageOrder();
        $idx = array_search($stageKey, $order, true);
        if ($idx === false || $idx === 0) {
            return $idx === 0;
        }

        for ($i = 0; $i < $idx; $i++) {
            $priorStatus = $this->stageStatus($order[$i]);
            if (! $priorStatus || ! $priorStatus->is(ApprovalStageStatus::Approved)) {
                return false;
            }
        }

        return true;
    }

    public function missingPriorStageLabel(?string $stageKey): ?string
    {
        if ($stageKey === null) {
            return null;
        }

        $order = $this->approvalStageOrder();
        $idx = array_search($stageKey, $order, true);
        if ($idx === false || $idx === 0) {
            return null;
        }

        for ($i = 0; $i < $idx; $i++) {
            $priorKey = $order[$i];
            $priorStatus = $this->stageStatus($priorKey);
            if (! $priorStatus || ! $priorStatus->is(ApprovalStageStatus::Approved)) {
                return self::stageLabel($priorKey);
            }
        }

        return null;
    }

    public function canBeApprovedBy(User $user): bool
    {
        if ($this->status !== 'submitted') {
            return false;
        }

        if ($user->role->is(UserRole::ProgramCoordinator)) {
            if (! $this->requiresProgramCoordinator()
                || ! $user->program_id
                || (int) $user->program_id !== (int) $this->program_id) {
                return false;
            }
        } elseif ($user->role->is(UserRole::DepartmentHead)) {
            if (! $user->department_id || (int) $user->department_id !== (int) $this->department_id) {
                return false;
            }
        }

        $stageKey = $this->roleStageKey($user);
        if ($stageKey === null || ! in_array($stageKey, $this->approvalStageOrder(), true)) {
            return false;
        }

        $currentStatus = $this->stageStatus($stageKey);

        if (! $currentStatus || ! $currentStatus->is(ApprovalStageStatus::Pending)) {
            return false;
        }

        return $this->priorStagesAllApproved($stageKey);
    }

    public function canBeRejectedBy(User $user): bool
    {
        return $this->canBeApprovedBy($user);
    }

    public function canBeReopenedBy(User $user): bool
    {
        if ($this->status !== 'rejected') {
            return false;
        }

        if (! $user->canViewLoaRequest($this)) {
            return false;
        }

        if ($user->role->is(UserRole::Administrator) || $user->role->is(UserRole::SasoOfficer) || $user->role->is(UserRole::CampusDirector)) {
            return true;
        }

        if ($user->role->is(UserRole::ProgramCoordinator)) {
            return $this->requiresProgramCoordinator()
                && $user->program_id
                && (int) $user->program_id === (int) $this->program_id;
        }

        if ($user->role->is(UserRole::DepartmentHead)) {
            return $user->department_id && (int) $user->department_id === (int) $this->department_id;
        }

        return false;
    }

    public function undoRejection(User $user): void
    {
        if (! $this->canBeReopenedBy($user)) {
            abort(403);
        }

        $stageKey = null;
        foreach ($this->approvalStageOrder() as $key) {
            if ($this->stageStatus($key)?->is(ApprovalStageStatus::Rejected)) {
                $stageKey = $key;
                break;
            }
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($stageKey) {
            $updates = [
                'status'                    => 'submitted',
                'rejected_at'               => null,
                'rejected_by'               => null,
                'rejection_reason'          => null,
                'resubmit_token_hash'       => null,
                'resubmit_token_expires_at' => null,
            ];

            if ($stageKey) {
                $updates["{$stageKey}_status"] = ApprovalStageStatus::Pending;
                $updates["{$stageKey}_at"]     = null;
                $updates["{$stageKey}_by"]     = null;
            }

            $this->update($updates);
        });
    }

    public function markApprovedBy(User $user): void
    {
        $stageKey = $this->roleStageKey($user);
        if ($stageKey === null) {
            return;
        }

        $now   = now();
        $order = $this->approvalStageOrder();
        $idx   = array_search($stageKey, $order, true);

        $fullyApproved = false;

        \Illuminate\Support\Facades\DB::transaction(function () use ($stageKey, $user, $now, $order, $idx, &$fullyApproved) {
            $changes = [
                "{$stageKey}_status" => ApprovalStageStatus::Approved,
                "{$stageKey}_at"     => $now,
                "{$stageKey}_by"     => $user->id,
            ];

            // Unlock the next stage in the same atomic write.
            if ($idx !== false && $idx < count($order) - 1) {
                $nextStage = $order[$idx + 1];
                $changes["{$nextStage}_status"] = ApprovalStageStatus::Pending;
            }

            $this->update($changes);
            $this->refresh();

            $allApproved = true;
            foreach ($order as $key) {
                if (! $this->stageStatus($key)?->is(ApprovalStageStatus::Approved)) {
                    $allApproved = false;
                    break;
                }
            }

            if ($allApproved) {
                $this->update(['status' => 'approved']);
                $fullyApproved = true;

                // Section 5.3: If this is an early return update, synchronize the revised return date onto the parent
                if ($this->isUpdate() && $this->parent_loa_id) {
                    $parent = $this->parentLoa ?: static::find($this->parent_loa_id);
                    if ($parent && $this->return_date) {
                        $parent->update(['return_date' => $this->return_date]);
                    }
                }
            }
        });

        // Send approval email AFTER the transaction commits — not inside it.
        if ($fullyApproved) {
            $this->refresh();
            $this->load(['department', 'program', 'deptHeadActor', 'sasoActor', 'campusDirectorActor']);
            OutboundMail::afterResponse($this->email, new LoaApprovedMail($this));
            $this->notifyOutcomeRecordStaff('approved');
        } else {
            try {
                $this->notifyPendingStageStaff();
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Notify activated staff responsible for the currently pending approval stage with a direct review link.
     */
    public function notifyPendingStageStaff(bool $isResubmission = false): void
    {
        $fresh = $this->fresh(['department', 'program']);
        if (! $fresh) {
            return;
        }

        $roleMap = [
            'program_coordinator' => UserRole::ProgramCoordinator,
            'dept_head'           => UserRole::DepartmentHead,
            'saso'                => UserRole::SasoOfficer,
            'campus_director'     => UserRole::CampusDirector,
        ];

        $stage = $fresh->determineCurrentStage();
        if (! isset($roleMap[$stage])) {
            return;
        }

        $targetRole = $roleMap[$stage];

        $staffQuery = User::query()
            ->where('role', $targetRole->value)
            ->whereNotNull('invitation_accepted_at');

        // Program Coordinator is scoped to their specific program; Department Head to their department.
        if ($targetRole === UserRole::ProgramCoordinator && $fresh->program_id) {
            $staffQuery->where('program_id', $fresh->program_id);
        } elseif ($targetRole === UserRole::DepartmentHead && $fresh->department_id) {
            $staffQuery->where('department_id', $fresh->department_id);
        }

        $staffQuery->each(function (User $staff) use ($fresh, $isResubmission) {
            $mailable = $isResubmission
                ? new LoaResubmittedStaffMail($fresh, $staff)
                : new LoaStaffNotificationMail($fresh, $staff);

            OutboundMail::afterResponse($staff->email, $mailable);
        });
    }

    /**
     * Notify activated Registrar and Guidance accounts when an LOA receives
     * final approval so they can update their office records.
     */
    public function notifyOutcomeRecordStaff(string $outcome = 'approved'): void
    {
        try {
            $fresh = $this->fresh([
                'department',
                'program',
                'campusDirectorActor',
            ]);

            if (! $fresh) {
                return;
            }

            User::query()
                ->whereIn('role', [UserRole::Registrar->value, UserRole::Guidance->value])
                ->whereNotNull('invitation_accepted_at')
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->each(function (User $staff) use ($fresh, $outcome) {
                    OutboundMail::afterResponse(
                        $staff->email,
                        new LoaOutcomeNoticeMail($fresh, $staff, $outcome)
                    );
                });
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function markRejectedBy(User $user, ?string $reason = null): void
    {
        $stageKey = $this->roleStageKey($user);
        if ($stageKey === null) {
            return;
        }

        $now        = now();
        $plainToken = null;

        \Illuminate\Support\Facades\DB::transaction(function () use ($stageKey, $user, $now, $reason, &$plainToken) {
            $this->update([
                "{$stageKey}_status" => ApprovalStageStatus::Rejected,
                "{$stageKey}_at"     => $now,
                "{$stageKey}_by"     => $user->id,
                'status'             => 'rejected',
                'rejected_at'        => $now,
                'rejected_by'        => $user->id,
                'rejection_reason'   => $reason,
            ]);

            // Record this rejection in the history table.
            LoaRejectionHistory::create([
                'loa_request_id' => $this->id,
                'stage_key'      => $stageKey,
                'stage_label'    => self::stageLabel($stageKey),
                'rejected_by'    => $user->id,
                'rejected_at'    => $now,
                'reason'         => $reason,
                'resubmit_cycle' => $this->resubmit_count,
            ]);

            // Issue the 7-day resubmit token atomically with the rejection write.
            $plainToken = $this->issueResubmitToken();
        });

        // Send rejection email AFTER the transaction commits.
        $this->refresh();
        $this->load(['department', 'program', 'rejectedByActor']);
        $resubmitUrl = $plainToken ? url('/loa/resubmit/' . $plainToken) : null;
        OutboundMail::afterResponse($this->email, new LoaRejectedMail($this, $resubmitUrl));
    }

    // ── Discontinuation ───────────────────────────────────────────────────────

    /**
     * A LOA can be discontinued if it is submitted (before full approval)
     * or approved (student decided not to leave / did not depart).
     * Rejected and already-discontinued LOAs cannot be discontinued again.
     */
    public function canBeDiscontinuedBy(User $user): bool
    {
        if (! in_array($this->status, ['submitted', 'approved'], true) || $this->returned_at !== null) {
            return false;
        }

        if (! $user->canViewLoaRequest($this)) {
            return false;
        }

        return match ($user->role) {
            UserRole::SasoOfficer => true,
            UserRole::ProgramCoordinator => $this->requiresProgramCoordinator()
                && $user->program_id
                && (int) $user->program_id === (int) $this->program_id,
            UserRole::DepartmentHead => $user->department_id
                && (int) $user->department_id === (int) $this->department_id,
            default => false,
        };
    }

    public function markDiscontinued(User $user, ?string $reason = null): bool
    {
        $now = now();

        $this->update([
            'status'                => 'discontinued',
            'discontinued_at'       => $now,
            'discontinued_by'       => $user->id,
            'discontinuation_reason'=> $reason,
        ]);

        $this->refresh();
        $this->load(['department', 'program', 'discontinuedByActor']);

        if (! filled($this->email)) {
            report(new \RuntimeException("LOA {$this->control_number} was discontinued but has no student email."));

            return false;
        }

        try {
            Mail::to($this->email)->send(new LoaDiscontinuedMail($this, url('/loa/status')));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    public function canBeMarkedReturnedBy(User $user): bool
    {
        if ($this->status !== 'approved' || $this->returned_at || ! $this->return_date) {
            return false;
        }

        if ($this->return_date->toDateString() > now()->toDateString()) {
            return false;
        }

        return $user->role->is(UserRole::SasoOfficer);
    }

    public function markReturned(User $user): void
    {
        $this->update([
            'returned_at' => now(),
            'returned_by' => $user->id,
            'did_not_enroll_at' => null,
            'did_not_enroll_by' => null,
            'did_not_enroll_academic_year' => null,
            'did_not_enroll_semester' => null,
        ]);
    }

    public function canBeMarkedDidNotEnrollBy(User $user): bool
    {
        if ($this->status !== 'approved' || $this->returned_at || $this->did_not_enroll_at || ! $this->return_date) {
            return false;
        }

        if ($this->return_date->toDateString() >= now()->toDateString()) {
            return false;
        }

        if ($this->extensions()->where('status', 'approved')->exists()) {
            return false;
        }

        return $user->role->is(UserRole::SasoOfficer);
    }

    public function markDidNotEnroll(User $user, string $academicYear, AcademicSemester $semester): void
    {
        $this->update([
            'did_not_enroll_at' => now(),
            'did_not_enroll_by' => $user->id,
            'did_not_enroll_academic_year' => $academicYear,
            'did_not_enroll_semester' => $semester,
        ]);
    }

    public function canSendExceededNoticeBy(User $user): bool
    {
        if (! $this->isOverdue()) {
            return false;
        }

        return $user->role->is(UserRole::SasoOfficer);
    }

    public function sendExceededNotice(): bool
    {
        if (! $this->isOverdue() || ! filled($this->email)) {
            return false;
        }

        try {
            $this->loadMissing(['department', 'program']);
            Mail::to($this->email)->send(new LoaExceededNoticeMail(
                $this,
                route('student.status'),
                route('student.extend'),
            ));

            $this->forceFill(['exceeded_notice_sent_at' => now()])->save();

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Validate and store uploaded supporting documents on local disk.
     *
     * @param  array<int, mixed>  $files
     * @param  array<int, mixed>  $categories
     */
    public function storeUploadedAttachments(array $files, array $categories): void
    {
        foreach ($files as $index => $file) {
            if (! $file) {
                continue;
            }

            $category = $categories[$index] ?? null;
            if (! $category || ! AttachmentCategory::tryFrom((string) $category)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "attachment_categories.{$index}" => 'Choose a document type for each file.',
                ]);
            }

            $path = $file->store('loa-attachments/' . $this->id, 'local');

            $safeName = mb_substr(
                preg_replace('/[^\w.\-_ ]/u', '_', basename((string) $file->getClientOriginalName())),
                0,
                255
            );

            $this->attachments()->create([
                'original_name' => $safeName ?: 'attachment',
                'category'      => $category,
                'path'          => $path,
                'mime_type'     => $file->getMimeType() ?? 'application/octet-stream',
                'size'          => $file->getSize(),
            ]);
        }
    }

    // ── Resubmission ──────────────────────────────────────────────────────────
    /**
     * Issue a 7-day single-use resubmit token.
     * Returns the plain token (to embed in the email URL).
     */
    public function issueResubmitToken(): string
    {
        $plain = \Illuminate\Support\Str::random(40);

        $this->update([
            'resubmit_token_hash'       => hash('sha256', $plain),
            'resubmit_token_expires_at' => now()->addDays(7),
        ]);

        return $plain;
    }

    /**
     * Find a rejected LOA by its plain resubmit token.
     * Returns null if the token is invalid, expired, or the LOA is not rejected.
     */
    public static function findByResubmitToken(string $plain): ?self
    {
        return self::query()
            ->where('resubmit_token_hash', hash('sha256', $plain))
            ->where('resubmit_token_expires_at', '>', now())
            ->where('status', 'rejected')
            ->first();
    }

    /**
     * Reset the LOA for resubmission.
     * Smart resume: preserves stages that were already approved before the rejection.
     * Only the rejecting stage and later stages are reset.
     * Increments the control number suffix (.1, .2 …).
     */
    public function resubmit(array $fields): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($fields) {
            // Refresh to ensure we read the latest rejection fields.
            $this->refresh();

            // Determine which stage was rejected so we can resume from there.
            // The rejection_reason/rejected_by fields still hold the last rejection at this point.
            $rejectedStageKey = $this->rejectionHistory()
                ->where('resubmit_cycle', $this->resubmit_count)
                ->orderByDesc('rejected_at')
                ->value('stage_key');

            $order = $this->approvalStageOrder();
            $rejectedIdx = $rejectedStageKey ? array_search($rejectedStageKey, $order, true) : 0;

            if (! $rejectedStageKey) {
                // No history row found — should never happen. Log it and fall back to full reset.
                report(new \RuntimeException("resubmit(): no history row for loa_request_id={$this->id} cycle={$this->resubmit_count}"));
            }

            // Build stage reset — keep stages before the rejected one, reset from it onward.
            $stageChanges = [];
            foreach ($order as $idx => $key) {
                if ($idx < $rejectedIdx) {
                    // Stage was approved before this rejection — keep it approved.
                    // (no change needed — it is already approved in the DB)
                } elseif ($idx === $rejectedIdx) {
                    // Restart from the rejecting stage — set to pending.
                    $stageChanges["{$key}_status"] = ApprovalStageStatus::Pending;
                    $stageChanges["{$key}_at"]     = null;
                    $stageChanges["{$key}_by"]     = null;
                } else {
                    // Later stages — clear them.
                    $stageChanges["{$key}_status"] = null;
                    $stageChanges["{$key}_at"]     = null;
                    $stageChanges["{$key}_by"]     = null;
                }
            }

            $this->update(array_merge([
                // Increment control number suffix: 0001 → 0001.1 → 0001.2
                'control_number'    => $this->nextControlNumber(),
                // Updated fields from student
                'department_id'     => $fields['department_id'] ?? $this->department_id,
                'program_id'        => $fields['program_id']    ?? $this->program_id,
                'year_level'        => $fields['year_level']    ?? $this->year_level,
                'academic_year'     => $fields['academic_year'] ?? $this->academic_year,
                'semester'          => $fields['semester']      ?? $this->semester,
                'reason'            => $fields['reason'],
                'start_date'        => $fields['start_date'],
                'return_date'       => $fields['return_date'],
                'parent_first_name'   => $fields['parent_first_name'] ?? $this->parent_first_name,
                'parent_middle_name'  => array_key_exists('parent_middle_name', $fields) ? $fields['parent_middle_name'] : $this->parent_middle_name,
                'parent_last_name'    => $fields['parent_last_name'] ?? $this->parent_last_name,
                'parent_full_name'    => $fields['parent_full_name'] ?? $this->parent_full_name,
                'parent_relationship' => $fields['parent_relationship'],
                'parent_phone'      => $fields['parent_phone'],
                // Reset overall status
                'status'            => 'submitted',
                'submitted_at'      => now(),
                // Clear rejection fields
                'rejected_at'       => null,
                'rejected_by'       => null,
                'rejection_reason'  => null,
                // Clear resubmit token (consumed)
                'resubmit_token_hash'       => null,
                'resubmit_token_expires_at' => null,
                'resubmit_count'            => $this->resubmit_count + 1,
            ], $stageChanges));
        });
    }

    /**
     * Derive the next control number by incrementing the decimal suffix.
     * EVSU-OC-LOA-2026-0001     → EVSU-OC-LOA-2026-0001.1
     * EVSU-OC-LOA-2026-0001.1   → EVSU-OC-LOA-2026-0001.2
     * EVSU-OC-LOA-2026-0001.9   → EVSU-OC-LOA-2026-0001.10
     */
    public function nextControlNumber(): string
    {
        $current = $this->control_number ?? '';

        if ($current === '') {
            // Should never happen — control_number is always assigned on submission.
            report(new \RuntimeException("resubmit() called on LoaRequest #{$this->id} with null control_number"));
            return 'UNKNOWN.1';
        }

        if (str_contains($current, '.')) {
            [$base, $rev] = explode('.', $current, 2);
            return $base . '.' . ((int) $rev + 1);
        }

        return $current . '.1';
    }

    public static function latestApprovedFor(string $studentId, string $email): ?self
    {
        $email = strtolower($email);

        return static::query()
            ->withoutApprovedSuccessor()
            ->where('status', 'approved')
            ->whereNull('returned_at')
            ->where(function ($q) use ($studentId, $email) {
                $q->where('student_id', $studentId)
                    ->orWhereRaw('LOWER(email) = ?', [$email]);
            })
            ->latest('id')
            ->first();
    }

    public static function approvedBlockReason(string $studentId, string $email): ?string
    {
        $approved = static::latestApprovedFor($studentId, $email);
        if (! $approved) {
            return null;
        }

        if ($approved->student_id === $studentId) {
            return "Student number {$studentId} already has an approved leave ({$approved->control_number}). Use Extend leave if you need more time.";
        }

        return "The email ({$email}) is already linked to another active approved leave ({$approved->control_number}). Please use a different email address for this student.";
    }

    public static function approvedMatchingIdAndEmail(string $studentId, string $email): ?self
    {
        return static::query()
            ->withoutApprovedSuccessor()
            ->where('status', 'approved')
            ->where('student_id', $studentId)
            ->whereRaw('LOWER(email) = ?', [strtolower($email)])
            ->latest('id')
            ->first();
    }

    public static function latestApprovedForStudent(string $studentId): ?self
    {
        return static::query()
            ->withoutApprovedSuccessor()
            ->where('student_id', $studentId)
            ->where('status', 'approved')
            ->latest('id')
            ->first();
    }

    /**
     * Validate start/return dates against Section 5.3, Section 6, and Section 11 rules
     * and lock immutable academic/identity fields from the parent LOA for extensions and updates.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, string>
     */
    public function validateLeavePeriodErrors(array &$validated): array
    {
        if ($this->isUpdate()) {
            $parent = $this->parentLoa ?: ($this->parent_loa_id ? static::find($this->parent_loa_id) : null);
            if (! $parent?->return_date || ! $parent?->start_date) {
                return ['return_date' => 'The original leave could not be found.'];
            }

            $newReturn = now()->parse($validated['return_date'])->startOfDay();
            $currentReturn = $parent->return_date->copy()->startOfDay();
            $startDate = $parent->start_date->copy()->startOfDay();

            if ($newReturn->gte($currentReturn)) {
                return ['return_date' => 'The new return date must be earlier than your current expected return date (' . $parent->return_date->format('F j, Y') . ').'];
            }

            if ($newReturn->lt($startDate->copy()->addMonth())) {
                return ['return_date' => 'The minimum Leave of Absence period is one (1) month. Please select a valid leave duration.'];
            }

            $this->lockAcademicFieldsFromParent($validated, $parent);

            return [];
        }

        if ($this->isExtension()) {
            $parent = $this->parentLoa ?: ($this->parent_loa_id ? static::find($this->parent_loa_id) : null);
            if (! $parent?->return_date) {
                return ['return_date' => 'The original leave could not be found.'];
            }

            $minReturn = $parent->return_date->copy()->addMonth();
            $maxReturn = $parent->start_date?->copy()->addYear() ?? $parent->return_date->copy()->addYear();
            $newReturn = now()->parse($validated['return_date'])->startOfDay();

            if ($newReturn->lt($minReturn)) {
                return ['return_date' => 'The minimum Leave of Absence period is one (1) month. Please select a valid leave duration.'];
            }

            if ($newReturn->gt($maxReturn)) {
                return ['return_date' => 'The total Leave of Absence period cannot exceed one (1) year (12 months) from the original start date.'];
            }

            $baseStart = $parent->start_date?->copy()->startOfDay() ?? $parent->return_date->copy()->startOfDay();
            $usedOtherLeaves = static::cumulativeUsedMonths($parent->student_id, $parent->rootLoaId());
            $proposedMonths = round($baseStart->floatDiffInMonths($newReturn), 1);
            if ($usedOtherLeaves + $proposedMonths > 12.0) {
                return ['return_date' => 'This extension would exceed the maximum allowable Leave of Absence limit of 12 months across your degree.'];
            }

            $this->lockAcademicFieldsFromParent($validated, $parent);

            return [];
        }

        $start = now()->parse($validated['start_date'])->startOfDay();
        $return = now()->parse($validated['return_date'])->startOfDay();

        $studentId = $validated['student_id'] ?? $this->student_id;
        if (filled($studentId)) {
            $excludeId = $this->exists ? $this->rootLoaId() : null;
            if ($conflict = static::previousLeaveDateConflict((string) $studentId, $start, $excludeId)) {
                return ['start_date' => $conflict];
            }
        }

        if ($return->lt($start->copy()->addMonth())) {
            return ['return_date' => 'The minimum Leave of Absence period is one (1) month. Please select a valid leave duration.'];
        }

        if ($return->gt($start->copy()->addYear())) {
            return ['return_date' => 'The approved leave period cannot exceed one year.'];
        }

        if (filled($studentId)) {
            $excludeId = $this->exists ? $this->rootLoaId() : null;
            $remaining = static::remainingAllowableMonths($studentId, $excludeId);
            if ($remaining < 1.0) {
                return ['return_date' => 'You have reached the maximum allowable Leave of Absence limit of one (1) academic year (12 months).'];
            }

            $proposedMonths = round($start->floatDiffInMonths($return), 1);
            if ($proposedMonths > $remaining) {
                return ['return_date' => "This leave duration ({$proposedMonths} months) exceeds your remaining allowable LOA balance of {$remaining} months (12 months maximum across all leaves)."];
            }
        }

        return [];
    }

    /**
     * Validate start/return dates against Section 5.3, Section 6, and Section 11 rules
     * and lock immutable academic/identity fields from the parent LOA for extensions and updates.
     *
     * @param  array<string, mixed>  $validated
     */
    public function validateLeavePeriod(array &$validated): ?string
    {
        $errors = $this->validateLeavePeriodErrors($validated);

        return $errors === [] ? null : reset($errors);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function lockAcademicFieldsFromParent(array &$validated, self $parent): void
    {
        $validated['start_date'] = $parent->start_date?->toDateString() ?? $validated['start_date'];
        $validated['student_id'] = $parent->student_id;
        $validated['department_id'] = $parent->department_id;
        $validated['program_id'] = $parent->program_id;
        $validated['year_level'] = $parent->year_level;
        $validated['academic_year'] = $parent->academic_year;
        $validated['semester'] = $parent->semester?->value ?? ($validated['semester'] ?? null);
        $validated['first_name'] = $parent->first_name ?: $this->first_name;
        $validated['middle_name'] = $parent->middle_name ?: $this->middle_name;
        $validated['last_name'] = $parent->last_name ?: $this->last_name;
    }

    public static function latestRejectedForStudent(string $studentId): ?self
    {
        $latest = static::query()
            ->where('student_id', $studentId)
            ->where('status', '!=', 'draft')
            ->latest('id')
            ->first();

        return ($latest && $latest->status === 'rejected') ? $latest : null;
    }

    public static function activeForStudentId(string $studentId): ?self
    {
        return static::query()
            ->where('student_id', $studentId)
            ->blockingNewRequest()
            ->latest('id')
            ->first();
    }

    public static function hasInFlightExtension(string $studentId, string $email): bool
    {
        $email = strtolower($email);

        return static::query()
            ->where('is_extension', true)
            ->whereNotIn('status', ['approved', 'rejected', 'discontinued'])
            ->where('student_id', $studentId)
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where(function ($q) {
                $q->where('status', '!=', 'draft')
                    ->orWhereHas('accessToken', function ($token) {
                        $token->where('expires_at', '>', now())->whereNull('used_at');
                    });
            })
            ->exists();
    }

    public static function hasInFlightUpdate(string $studentId, string $email): bool
    {
        $email = strtolower($email);

        return static::query()
            ->where('is_update', true)
            ->whereNotIn('status', ['approved', 'rejected', 'discontinued'])
            ->where('student_id', $studentId)
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where(function ($q) {
                $q->where('status', '!=', 'draft')
                    ->orWhereHas('accessToken', function ($token) {
                        $token->where('expires_at', '>', now())->whereNull('used_at');
                    });
            })
            ->exists();
    }
}
