@extends('layouts.staff')

@section('eyebrow', 'Dashboard Overview')
@section('title', 'Dashboard Overview')

@section('content')
    {{-- ── Role & Action Banner ────────────────────────────────────────────── --}}
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-maroon-900/10 bg-white px-5 py-4 shadow-sm">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-maroon-900/50">Active Role</p>
            <p class="mt-0.5 text-lg font-bold text-maroon-900">
                {{ $stats['activeRole'] }}
                @if (optional($user->department)->name)
                    <span class="font-normal text-maroon-900/50">· {{ $user->department->name }}</span>
                @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if (($stats['awaitingMyAction'] ?? 0) > 0)
                <a href="{{ route('staff.pipeline', ['status' => 'submitted']) }}"
                   class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500 px-3.5 py-2 text-xs font-semibold text-white shadow-sm hover:bg-amber-600">
                    <span>⏳</span>
                    <span>{{ $stats['awaitingMyAction'] }} awaiting your approval</span>
                </a>
            @endif
            <a href="{{ route('staff.pipeline') }}"
               class="inline-flex items-center rounded-xl border border-maroon-900/15 bg-cream-50 px-3.5 py-2 text-xs font-semibold text-maroon-900 hover:bg-cream-100">
                Open Pipeline &rarr;
            </a>
        </div>
    </div>

    {{-- ── Clickable KPI Cards ─────────────────────────────────────────────── --}}
    <div class="grid grid-cols-1 gap-4 mb-6 sm:grid-cols-2 lg:grid-cols-4">
        <a href="{{ route('staff.dashboard') }}"
           class="group rounded-2xl border {{ empty($filterStatus) ? 'border-maroon-800/30 ring-1 ring-maroon-800/10' : 'border-maroon-900/10' }} bg-white p-5 shadow-sm transition hover:border-maroon-700/40">
            <p class="text-xs font-semibold uppercase tracking-wider text-maroon-900/60">Total Applications</p>
            <p class="mt-2 text-3xl font-bold tracking-tight text-maroon-950">{{ $stats['total'] }}</p>
            <p class="mt-1 text-xs text-maroon-900/50">In your current scope</p>
        </a>

        <a href="{{ route('staff.dashboard', ['status' => 'submitted']) }}"
           class="group rounded-2xl border {{ $filterStatus === 'submitted' ? 'border-amber-500 ring-1 ring-amber-400/40' : 'border-maroon-900/10' }} bg-white p-5 shadow-sm transition hover:border-amber-400">
            <p class="text-xs font-semibold uppercase tracking-wider text-maroon-900/60">Under Review</p>
            <p class="mt-2 text-3xl font-bold tracking-tight text-amber-700">{{ $stats['submitted'] }}</p>
            <p class="mt-1 text-xs text-maroon-900/50">
                @if (($stats['awaitingMyAction'] ?? 0) > 0)
                    <span class="font-semibold text-amber-800">{{ $stats['awaitingMyAction'] }} waiting on you</span>
                @else
                    Active review queue
                @endif
            </p>
        </a>

        <a href="{{ route('staff.dashboard', ['status' => 'approved']) }}"
           class="group rounded-2xl border {{ $filterStatus === 'approved' ? 'border-emerald-600 ring-1 ring-emerald-400/40' : 'border-maroon-900/10' }} bg-white p-5 shadow-sm transition hover:border-emerald-500">
            <p class="text-xs font-semibold uppercase tracking-wider text-maroon-900/60">Approved / Returned</p>
            <p class="mt-2 text-3xl font-bold tracking-tight text-emerald-700">
                {{ $stats['approved'] }}
                <span class="text-sm font-semibold text-maroon-900/45">/ {{ $stats['returned'] }} ret.</span>
            </p>
            <p class="mt-1 text-xs text-maroon-900/50">Completed approvals &amp; returns</p>
        </a>

        <a href="{{ route('staff.dashboard', ['status' => 'overdue']) }}"
           class="group rounded-2xl border {{ $filterStatus === 'overdue' ? 'border-red-500 ring-1 ring-red-400/40' : 'border-maroon-900/10' }} bg-white p-5 shadow-sm transition hover:border-red-400">
            <p class="text-xs font-semibold uppercase tracking-wider text-maroon-900/60">Exceeded leaves</p>
            <p class="mt-2 text-3xl font-bold tracking-tight {{ $stats['overdue'] > 0 ? 'text-red-700' : 'text-maroon-950' }}">{{ $stats['overdue'] }}</p>
            <p class="mt-1 text-xs text-maroon-900/50">Return date passed without return</p>
        </a>
    </div>

    {{-- ── Quick Status Pills + Search & Filter Bar ────────────────────────── --}}
    <div class="mb-5 rounded-2xl border border-maroon-900/10 bg-white px-5 py-4 shadow-sm space-y-3">
        <div class="flex flex-wrap items-center gap-1.5">
            @php
                $quickFilters = [
                    ''               => 'All',
                    'submitted'      => 'Under Review',
                    'approved'       => 'Approved',
                    'returned'       => 'Returned',
                    'overdue'        => 'Exceeded leave',
                    'did_not_enroll' => 'Did not enroll',
                    'rejected'       => 'Rejected',
                    'discontinued'   => 'Discontinued',
                ];
            @endphp
            @foreach ($quickFilters as $val => $label)
                @php
                    $isActive = (string) ($filterStatus ?? '') === $val;
                    $pillUrl = route('staff.dashboard', array_filter(['status' => $val ?: null, 'search' => $filterSearch]));
                @endphp
                <a href="{{ $pillUrl }}"
                   class="rounded-full px-3 py-1 text-xs font-semibold transition {{ $isActive ? 'bg-maroon-800 text-white shadow-sm' : 'border border-maroon-900/15 bg-cream-50 text-maroon-900 hover:bg-cream-100' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('staff.dashboard') }}" class="flex flex-wrap items-end gap-3 pt-1">
            <div class="flex-1 min-w-[200px]">
                <label for="dash-search" class="block text-xs font-semibold uppercase tracking-wider text-maroon-900/50 mb-1">Search</label>
                <input id="dash-search" type="text" name="search" value="{{ $filterSearch }}"
                       placeholder="Name, Student ID, or Control No."
                       class="w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 placeholder-maroon-900/30 focus:outline-none focus:ring-2 focus:ring-maroon-700">
            </div>

            <div>
                <label for="dash-status" class="block text-xs font-semibold uppercase tracking-wider text-maroon-900/50 mb-1">Status</label>
                <select id="dash-status" name="status"
                        class="rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 focus:outline-none focus:ring-2 focus:ring-maroon-700">
                    <option value="">All Statuses</option>
                    <option value="submitted"      {{ $filterStatus === 'submitted'      ? 'selected' : '' }}>Under Review</option>
                    <option value="approved"       {{ $filterStatus === 'approved'       ? 'selected' : '' }}>Approved</option>
                    <option value="returned"       {{ $filterStatus === 'returned'       ? 'selected' : '' }}>Returned</option>
                    <option value="overdue"        {{ $filterStatus === 'overdue'        ? 'selected' : '' }}>Exceeded leave</option>
                    <option value="did_not_enroll" {{ $filterStatus === 'did_not_enroll' ? 'selected' : '' }}>Did not enroll</option>
                    <option value="rejected"       {{ $filterStatus === 'rejected'       ? 'selected' : '' }}>Rejected</option>
                    <option value="discontinued"   {{ $filterStatus === 'discontinued'   ? 'selected' : '' }}>Discontinued</option>
                </select>
            </div>

            <div class="flex gap-2">
                <button type="submit"
                        class="rounded-lg bg-maroon-800 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-maroon-700">
                    Apply
                </button>
                @if ($filterSearch || $filterStatus)
                    <a href="{{ route('staff.dashboard') }}"
                       class="rounded-lg border border-maroon-900/20 bg-white px-4 py-2 text-sm font-semibold text-maroon-700 hover:bg-maroon-50">
                        Clear
                    </a>
                @endif
            </div>

            @if ($filterSearch || $filterStatus)
                <div class="flex w-full flex-wrap items-center gap-2 border-t border-maroon-900/8 pt-3">
                    <span class="text-xs text-maroon-900/50">Showing {{ $loas->total() }} result{{ $loas->total() !== 1 ? 's' : '' }}</span>
                    @if ($filterSearch)
                        <span class="rounded-full bg-maroon-100 px-3 py-1 text-xs font-semibold text-maroon-800">"{{ $filterSearch }}"</span>
                    @endif
                    @if ($filterStatus)
                        @php $statusLabels = ['submitted'=>'Under Review','approved'=>'Approved','returned'=>'Returned','rejected'=>'Rejected','discontinued'=>'Discontinued','overdue'=>'Exceeded leave','did_not_enroll'=>'Did not enroll']; @endphp
                        <span class="rounded-full bg-maroon-100 px-3 py-1 text-xs font-semibold text-maroon-800">{{ $statusLabels[$filterStatus] ?? ucfirst($filterStatus) }}</span>
                    @endif
                </div>
            @endif
        </form>
    </div>

    @if ($overdueLoas->isNotEmpty())
        <div class="mb-6 rounded-2xl border border-red-200 bg-red-50/70 p-5 shadow-sm">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-red-700">Exceeded leaves</p>
                    <p class="mt-0.5 text-sm text-red-800/80">Expected return date has passed and staff have not marked the student as returned.</p>
                </div>
                <a href="{{ route('staff.dashboard', ['status' => 'overdue']) }}" class="text-xs font-semibold text-red-800 underline underline-offset-2">View all</a>
            </div>
            <ul class="divide-y divide-red-100">
                @foreach ($overdueLoas as $overdue)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2.5 first:pt-0 last:pb-0">
                        <div>
                            <p class="font-mono text-sm font-bold text-maroon-950">{{ $overdue->control_number }}</p>
                            <p class="text-sm text-maroon-900">{{ $overdue->full_name }} · due {{ $overdue->return_date?->format('M j, Y') }}</p>
                        </div>
                        <a href="{{ route('staff.loa.show', $overdue) }}" class="rounded-md border border-red-300 bg-white px-3 py-1.5 text-xs font-semibold text-red-800 hover:bg-red-50">View</a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mb-3 flex items-center justify-between">
        <h2 class="text-lg font-semibold text-maroon-950">LOA Submissions Overview</h2>
    </div>

    @if ($loas->isEmpty())
        <div class="rounded-2xl border border-dashed border-maroon-900/15 bg-white p-12 text-center">
            @if ($filterSearch || $filterStatus)
                <p class="text-sm text-maroon-900/60">No LOA requests match your current filters.</p>
                <a href="{{ route('staff.dashboard') }}" class="mt-3 inline-block text-xs font-semibold text-maroon-700 underline underline-offset-2">Clear filters</a>
            @else
                <p class="text-sm text-maroon-900/60">No LOA submissions in your current scope yet.</p>
            @endif
        </div>
    @else
        <div class="overflow-x-auto rounded-2xl border border-maroon-900/10 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-maroon-900/10">
                <thead class="bg-maroon-950/5">
                    <tr>
                        <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-maroon-900/70 sm:px-6">App ID</th>
                        <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-maroon-900/70 sm:px-6">Student ID</th>
                        <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-maroon-900/70 sm:px-6">Student Name</th>
                        <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-maroon-900/70 sm:px-6">Date Effective</th>
                        <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-maroon-900/70 sm:px-6">Return Date</th>
                        <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-maroon-900/70 sm:px-6">Approval Stage / Status</th>
                        <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-maroon-900/70 sm:px-6">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-maroon-900/10 bg-white">
                    @foreach ($loas as $loa)
                        @php
                            $stage = $loa->currentStageStatus();
                            $stageLabel = $loa->currentStageLabel();
                            $stageClasses = $stage ? $stage->badgeClasses() : match ($loa->determineCurrentStage()) {
                                'done'     => 'border border-emerald-600 text-white bg-emerald-600 rounded-full px-3 py-1 text-xs font-medium',
                                'rejected' => 'border border-red-600 text-white bg-red-600 rounded-full px-3 py-1 text-xs font-medium',
                                default    => 'border border-gray-400 text-gray-700 bg-gray-50 rounded-full px-3 py-1 text-xs font-medium',
                            };
                        @endphp
                        <tr class="hover:bg-maroon-950/[0.02]">
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-sm font-bold text-maroon-900 sm:px-6">
                                {{ $loa->control_number }}
                                @if ($loa->resubmit_count > 0)
                                    <span class="ml-1 rounded-full border border-amber-400 bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold text-amber-700">R{{ $loa->resubmit_count }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-sm text-maroon-900/85 sm:px-6">{{ $loa->student_id ?? '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-sm font-medium text-maroon-950 sm:px-6">
                                {{ $loa->full_name }}
                                @if ($loa->program || $loa->department)
                                    <div class="text-xs text-maroon-900/55">{{ optional($loa->program)->code ?? '—' }} · {{ optional($loa->department)->name ?? '—' }}</div>
                                @endif
                                @if ($loa->isExtension())
                                    <div class="mt-0.5"><span class="rounded-full border border-indigo-300 bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-800">Extension</span></div>
                                @elseif ($loa->isUpdate())
                                    <div class="mt-0.5"><span class="rounded-full border border-sky-300 bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-800">Early Return</span></div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-sm text-maroon-900/85 sm:px-6">{{ optional($loa->start_date)->toFormattedDateString() ?? '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-sm sm:px-6 {{ $loa->isOverdue() ? 'font-semibold text-red-700' : 'text-maroon-900/85' }}">
                                {{ optional($loa->return_date)->toFormattedDateString() ?? '—' }}
                                @if ($loa->start_date && $loa->return_date)
                                    <div class="text-xs font-normal text-maroon-900/50">{{ $loa->durationLabel() }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-sm sm:px-6">
                                <div class="flex flex-col gap-1">
                                    <span class="{{ $loa->statusBadgeClasses() }}">{{ $loa->statusLabel() }}</span>
                                    @if ($loa->status === 'approved' && $loa->student_id)
                                        @php $rowRem = \App\Models\LoaRequest::remainingAllowableMonths($loa->student_id); @endphp
                                        <span class="rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-medium text-emerald-800" title="Remaining allowable LOA months out of 12">
                                            {{ $rowRem }} {{ $rowRem == 1 ? 'mo' : 'mos' }} remaining
                                        </span>
                                    @endif
                                    @if ($loa->isOverdue())
                                        <span class="border border-red-600 text-white bg-red-600 rounded-full px-3 py-1 text-xs font-medium">Exceeded leave</span>
                                    @elseif ($loa->didNotEnroll())
                                        <span class="border border-orange-600 text-orange-900 bg-orange-50 rounded-full px-3 py-1 text-xs font-medium">Did not enroll</span>
                                    @elseif ($loa->returned_at)
                                        <span class="border border-emerald-600 text-emerald-800 bg-emerald-50 rounded-full px-3 py-1 text-xs font-medium">Returned</span>
                                    @endif
                                    @if ($loa->status === 'submitted')
                                        <span class="{{ $stageClasses }}">{{ $stageLabel }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right text-sm sm:px-6">
                                <a href="{{ route('staff.loa.show', $loa) }}"
                                   class="inline-flex items-center rounded-md border border-maroon-900/20 bg-white px-3 py-1.5 text-xs font-semibold text-maroon-900 shadow-sm hover:bg-maroon-950/5">
                                    View
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($loas->hasPages())
            <div class="mt-4 px-1">{{ $loas->links() }}</div>
        @endif
    @endif
@endsection
