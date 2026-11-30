@extends('layouts.staff')

@section('eyebrow', 'Reports & Analytics')
@section('title', 'Reports & Analytics')

@section('content')

    {{-- ── Filters ─────────────────────────────────────────────────────────── --}}
    <form method="GET" action="{{ route('staff.reports') }}"
          class="mb-6 rounded-2xl border border-maroon-900/10 bg-white p-5 shadow-sm space-y-4">

        <div class="flex flex-wrap items-end gap-3">
            {{-- Academic Year --}}
            <div class="min-w-[140px]">
                <label for="filter-ay" class="block text-xs font-semibold uppercase tracking-wider text-maroon-900/50 mb-1">Academic Year</label>
                <select id="filter-ay" name="academic_year"
                        class="w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 focus:outline-none focus:ring-2 focus:ring-maroon-700">
                    <option value="">All Academic Years</option>
                    @foreach ($academicYears as $ay)
                        <option value="{{ $ay }}" {{ $filterAy === $ay ? 'selected' : '' }}>{{ $ay }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Semester --}}
            <div class="min-w-[140px]">
                <label for="filter-sem" class="block text-xs font-semibold uppercase tracking-wider text-maroon-900/50 mb-1">Semester</label>
                <select id="filter-sem" name="semester"
                        class="w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 focus:outline-none focus:ring-2 focus:ring-maroon-700">
                    <option value="">All Semesters</option>
                    @foreach ($semesters as $sem)
                        <option value="{{ $sem->value }}" {{ $filterSemester === $sem->value ? 'selected' : '' }}>{{ $sem->label() }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Department (hidden/fixed for Dept Head) --}}
            @if ($isDh)
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-maroon-900/50 mb-1">Department</label>
                    <p class="rounded-lg border border-maroon-900/15 bg-maroon-50 px-3 py-2 text-sm font-semibold text-maroon-900">
                        {{ auth()->user()->department?->name ?? 'Your Department' }}
                    </p>
                    <input type="hidden" name="department_id" value="{{ $filterDept }}">
                </div>
            @else
                <div class="min-w-[180px]">
                    <label for="filter-dept" class="block text-xs font-semibold uppercase tracking-wider text-maroon-900/50 mb-1">Department</label>
                    <select id="filter-dept" name="department_id"
                            class="w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 focus:outline-none focus:ring-2 focus:ring-maroon-700">
                        <option value="">All Departments</option>
                        @foreach ($departments as $dept)
                            <option value="{{ $dept->id }}" {{ $filterDept == $dept->id ? 'selected' : '' }}>
                                {{ $dept->code }} — {{ $dept->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            {{-- Status --}}
            <div class="min-w-[140px]">
                <label for="filter-status" class="block text-xs font-semibold uppercase tracking-wider text-maroon-900/50 mb-1">Status</label>
                <select id="filter-status" name="status"
                        class="w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 focus:outline-none focus:ring-2 focus:ring-maroon-700">
                    <option value="">All Statuses</option>
                    <option value="submitted"    {{ $filterStatus === 'submitted'    ? 'selected' : '' }}>Under Review</option>
                    <option value="approved"     {{ $filterStatus === 'approved'     ? 'selected' : '' }}>Approved</option>
                    <option value="returned"     {{ $filterStatus === 'returned'     ? 'selected' : '' }}>Returned</option>
                    <option value="overdue"      {{ $filterStatus === 'overdue'      ? 'selected' : '' }}>Exceeded Leave</option>
                    <option value="rejected"     {{ $filterStatus === 'rejected'     ? 'selected' : '' }}>Rejected</option>
                    <option value="discontinued" {{ $filterStatus === 'discontinued' ? 'selected' : '' }}>Discontinued</option>
                </select>
            </div>

            {{-- Actions: Apply, Clear, Export --}}
            <div class="flex items-center gap-2">
                <button type="submit"
                        class="rounded-lg bg-maroon-800 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-maroon-700">
                    Apply Filter
                </button>
                @if ($filterDept || $filterStatus || $filterAy || $filterSemester || $filterYear)
                    <a href="{{ route('staff.reports') }}"
                       class="rounded-lg border border-maroon-900/20 bg-white px-4 py-2 text-sm font-semibold text-maroon-700 hover:bg-maroon-50">
                        Clear
                    </a>
                @endif
                <a href="{{ route('staff.reports.export', request()->all()) }}"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-600 bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-800 shadow-sm hover:bg-emerald-100">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    Export Excel (CSV)
                </a>
            </div>
        </div>

        {{-- Active filter tags --}}
        @if ($filterDept || $filterStatus || $filterAy || $filterSemester)
            <div class="flex w-full flex-wrap gap-2 border-t border-maroon-900/8 pt-3">
                <span class="text-xs text-maroon-900/50 self-center">Active filters:</span>
                @if ($filterAy)
                    <span class="rounded-full bg-maroon-100 px-3 py-1 text-xs font-semibold text-maroon-800">
                        AY: {{ $filterAy }}
                    </span>
                @endif
                @if ($filterSemester)
                    @php $semLabel = \App\Enums\AcademicSemester::tryFrom($filterSemester)?->label() ?? ucfirst($filterSemester); @endphp
                    <span class="rounded-full bg-maroon-100 px-3 py-1 text-xs font-semibold text-maroon-800">
                        Semester: {{ $semLabel }}
                    </span>
                @endif
                @if ($filterDept && ! $isDh)
                    @php $deptName = $departments->firstWhere('id', $filterDept)?->code ?? $filterDept; @endphp
                    <span class="rounded-full bg-maroon-100 px-3 py-1 text-xs font-semibold text-maroon-800">
                        Dept: {{ $deptName }}
                    </span>
                @endif
                @if ($filterStatus)
                    <span class="rounded-full bg-maroon-100 px-3 py-1 text-xs font-semibold text-maroon-800">
                        Status: {{ ucfirst(str_replace('_', ' ', $filterStatus)) }}
                    </span>
                @endif
            </div>
        @endif
    </form>

    {{-- ── Summary stat cards (Item 3: filed and returned counts) ───────────── --}}
    <div class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="rounded-2xl border border-maroon-900/10 bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-maroon-900/60">LOA Count</p>
            <p class="mt-2 text-4xl font-bold tracking-tight text-maroon-950">{{ $totalCount }}</p>
            <p class="mt-1 text-xs text-maroon-900/50">Applications filed</p>
        </div>
        <div class="rounded-2xl border border-maroon-900/10 bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-800">Returned Students</p>
            <p class="mt-2 text-4xl font-bold tracking-tight text-emerald-700">{{ $returnedCount }}</p>
            <p class="mt-1 text-xs text-maroon-900/50">Reported back / enrolled</p>
        </div>
        <div class="rounded-2xl border border-maroon-900/10 bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-maroon-900/60">Processing Time</p>
            <p class="mt-2 text-4xl font-bold tracking-tight text-maroon-950">{{ $avgProcessingDays }}<span class="text-xl font-medium text-maroon-900/60"> days</span></p>
            <p class="mt-1 text-xs text-maroon-900/50">Avg submission to CD approval</p>
        </div>
        <div class="rounded-2xl border border-maroon-900/10 bg-white p-5 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-maroon-900/60">Highest Program</p>
            @if ($highestProgram)
                <p class="mt-2 text-2xl font-bold tracking-tight text-maroon-950 truncate" title="{{ $highestProgram['name'] }}">
                    {{ $highestProgram['code'] }}
                </p>
                <p class="mt-1 text-xs text-maroon-900/50">{{ $highestProgram['count'] }} submissions</p>
            @else
                <p class="mt-2 text-2xl font-bold tracking-tight text-maroon-900/30">—</p>
                <p class="mt-1 text-xs text-maroon-900/50">No data yet</p>
            @endif
        </div>
    </div>

    {{-- ── Course-Specific LOA Records Table (Items 5 & 6) ─────────────────── --}}
    <div class="mb-6 rounded-2xl border border-maroon-900/10 bg-white shadow-sm overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-maroon-900/10 px-6 py-4 bg-maroon-950/[0.02]">
            <div>
                <h3 class="text-base font-bold text-maroon-950">Course-Specific LOA Records</h3>
                <p class="mt-0.5 text-xs text-maroon-800/60">
                    List of students who filed LOA applications, categorized by course/program. Includes Date Filed, Effective Date, Expected Return Date, and Status.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-xs font-medium text-maroon-900/60">
                    {{ $courseRecords->count() }} record{{ $courseRecords->count() !== 1 ? 's' : '' }}
                </span>
                <a href="{{ route('staff.reports.export', request()->all()) }}"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-600 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-800 shadow-sm hover:bg-emerald-50">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    Download Excel File
                </a>
            </div>
        </div>

        @if ($courseRecords->isEmpty())
            <div class="py-12 text-center text-sm text-maroon-900/40">
                No LOA applications found matching the selected academic year, semester, and filter criteria.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-maroon-900/10 text-left text-sm">
                    <thead class="bg-maroon-950/5 text-xs font-semibold uppercase tracking-wider text-maroon-900/70">
                        <tr>
                            <th scope="col" class="px-4 py-3 sm:px-6">Control No.</th>
                            <th scope="col" class="px-4 py-3 sm:px-6">Student ID &amp; Name</th>
                            <th scope="col" class="px-4 py-3 sm:px-6">Course / Program</th>
                            <th scope="col" class="px-4 py-3 sm:px-6">Term</th>
                            <th scope="col" class="px-4 py-3 sm:px-6">Date Filed</th>
                            <th scope="col" class="px-4 py-3 sm:px-6">Effective Date</th>
                            <th scope="col" class="px-4 py-3 sm:px-6">Expected Return</th>
                            <th scope="col" class="px-4 py-3 sm:px-6">Status</th>
                            <th scope="col" class="px-4 py-3 text-right sm:px-6">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-maroon-900/5 bg-white">
                        @foreach ($courseRecords as $record)
                            <tr class="hover:bg-cream-50/60 transition-colors">
                                <td class="whitespace-nowrap px-4 py-3.5 font-mono text-xs font-bold text-maroon-950 sm:px-6">
                                    {{ $record->control_number }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 sm:px-6">
                                    <p class="font-semibold text-maroon-950">{{ $record->full_name }}</p>
                                    <p class="font-mono text-xs text-maroon-900/50">{{ $record->student_id }}</p>
                                </td>
                                <td class="px-4 py-3.5 sm:px-6">
                                    <p class="font-medium text-maroon-950">{{ $record->program?->code ?? '—' }}</p>
                                    <p class="text-xs text-maroon-900/50 truncate max-w-[180px]">{{ $record->program?->name ?? '—' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs text-maroon-900/70 sm:px-6">
                                    <p class="font-medium text-maroon-950">{{ $record->academic_year ?? '—' }}</p>
                                    <p>{{ $record->semester?->label() ?? '—' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs text-maroon-900/70 sm:px-6">
                                    {{ $record->submitted_at?->format('M j, Y') ?? '—' }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs text-maroon-900/70 sm:px-6">
                                    {{ $record->start_date?->format('M j, Y') ?? '—' }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-xs text-maroon-900/70 sm:px-6">
                                    {{ $record->return_date?->format('M j, Y') ?? '—' }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 sm:px-6">
                                    @if ($record->isOverdue())
                                        <span class="rounded-full border border-red-600 bg-red-600 px-2.5 py-0.5 text-xs font-semibold text-white">Exceeded leave</span>
                                    @elseif ($record->returned_at)
                                        <span class="rounded-full border border-emerald-600 bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">Returned</span>
                                    @elseif ($record->didNotEnroll())
                                        <span class="rounded-full border border-orange-500 bg-orange-50 px-2.5 py-0.5 text-xs font-semibold text-orange-900">Did not enroll</span>
                                    @elseif ($record->status === 'approved')
                                        <span class="rounded-full border border-emerald-600 bg-emerald-600 px-2.5 py-0.5 text-xs font-semibold text-white">Approved</span>
                                    @elseif ($record->status === 'rejected')
                                        <span class="rounded-full border border-red-600 bg-red-600 px-2.5 py-0.5 text-xs font-semibold text-white">Rejected</span>
                                    @elseif ($record->status === 'discontinued')
                                        <span class="rounded-full border border-gray-500 bg-gray-500 px-2.5 py-0.5 text-xs font-semibold text-white">Discontinued</span>
                                    @else
                                        <span class="rounded-full border border-maroon-600 bg-maroon-50 px-2.5 py-0.5 text-xs font-semibold text-maroon-800">Under Review</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-right sm:px-6">
                                    <a href="{{ route('staff.loa.show', $record) }}"
                                       class="inline-flex items-center rounded-lg border border-maroon-900/20 bg-white px-2.5 py-1 text-xs font-semibold text-maroon-800 hover:bg-cream-100">
                                        View
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- ── Department & Top Programs Breakdowns ────────────────────────────── --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">

        {{-- ── LOA Volume by Department ────────────────────────────────────── --}}
        <div class="rounded-2xl border border-maroon-900/10 bg-white p-6 shadow-sm">
            <h3 class="mb-5 text-sm font-semibold text-maroon-950">Volume by Department</h3>
            @if ($deptRows->sum('count') === 0)
                <p class="py-8 text-center text-sm text-maroon-900/40">No submissions yet.</p>
            @else
                <div class="space-y-3">
                    @foreach ($deptRows as $dept)
                        @php $pct = $maxDeptCount > 0 ? round(($dept['count'] / $maxDeptCount) * 100) : 0; @endphp
                        <div>
                            <div class="mb-1 flex items-center justify-between text-xs">
                                <span class="font-semibold text-maroon-950">{{ $dept['code'] }}</span>
                                <span class="text-maroon-900/60">{{ $dept['count'] }}</span>
                            </div>
                            <div class="h-3 w-full overflow-hidden rounded-full bg-maroon-900/8">
                                <div class="h-full rounded-full bg-maroon-700 transition-all duration-500"
                                     style="width: {{ $pct }}%"></div>
                            </div>
                            <p class="mt-0.5 text-[11px] text-maroon-900/40 truncate">{{ $dept['name'] }}</p>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- ── Status breakdown ────────────────────────────────────────────── --}}
        <div class="rounded-2xl border border-maroon-900/10 bg-white p-6 shadow-sm">
            <h3 class="mb-5 text-sm font-semibold text-maroon-950">Status Distribution</h3>
            @if ($totalCount === 0)
                <p class="py-8 text-center text-sm text-maroon-900/40">No data yet.</p>
            @else
                @php
                    $statusDef = [
                        'submitted'    => ['label' => 'Under Review',  'color' => 'bg-maroon-600'],
                        'approved'     => ['label' => 'Approved',       'color' => 'bg-emerald-500'],
                        'returned'     => ['label' => 'Returned',       'color' => 'bg-emerald-700'],
                        'exceeded'     => ['label' => 'Exceeded Leave', 'color' => 'bg-red-600'],
                        'rejected'     => ['label' => 'Rejected',       'color' => 'bg-red-500'],
                        'discontinued' => ['label' => 'Discontinued',   'color' => 'bg-gray-400'],
                    ];
                @endphp
                <div class="space-y-3">
                    @foreach ($statusCounts as $key => $count)
                        @php
                            $def = $statusDef[$key] ?? ['label' => ucfirst($key), 'color' => 'bg-gray-400'];
                            $pct = $totalCount > 0 ? round(($count / $totalCount) * 100) : 0;
                        @endphp
                        <div>
                            <div class="mb-1 flex items-center justify-between text-xs">
                                <div class="flex items-center gap-1.5">
                                    <span class="h-2.5 w-2.5 rounded-full {{ $def['color'] }}"></span>
                                    <span class="font-medium text-maroon-950">{{ $def['label'] }}</span>
                                </div>
                                <span class="text-maroon-900/60">{{ $count }} <span class="text-maroon-900/40">({{ $pct }}%)</span></span>
                            </div>
                            <div class="h-2.5 w-full overflow-hidden rounded-full bg-maroon-900/8">
                                <div class="h-full rounded-full {{ $def['color'] }} transition-all duration-500"
                                     style="width: {{ $pct }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- ── Monthly submissions bar chart ────────────────────────────────── --}}
        <div class="rounded-2xl border border-maroon-900/10 bg-white p-6 shadow-sm">
            <h3 class="mb-1 text-sm font-semibold text-maroon-950">Monthly Submissions</h3>
            <p class="mb-5 text-xs text-maroon-900/50">{{ $filterYear ?? now()->year }}</p>
            @if ($months->sum('count') === 0)
                <p class="py-8 text-center text-sm text-maroon-900/40">No submissions in {{ $filterYear ?? now()->year }}.</p>
            @else
                <div class="flex items-end gap-1.5 h-40 border-b border-l border-maroon-900/10 px-2 pt-2">
                    @foreach ($months as $month)
                        @php $h = $maxMonthCount > 0 ? max(4, round(($month['count'] / $maxMonthCount) * 100)) : 4; @endphp
                        <div class="flex flex-1 flex-col items-center gap-1">
                            <span class="text-[10px] font-semibold text-maroon-900/60">
                                {{ $month['count'] > 0 ? $month['count'] : '' }}
                            </span>
                            <div class="w-full rounded-t-md bg-maroon-600/75 transition-all duration-500"
                                 style="height: {{ $h }}%"></div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-2 flex gap-1.5 px-2">
                    @foreach ($months as $month)
                        <p class="flex-1 text-center text-[10px] font-semibold text-maroon-900/50">{{ $month['label'] }}</p>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- ── Top programs ─────────────────────────────────────────────────── --}}
        <div class="rounded-2xl border border-maroon-900/10 bg-white p-6 shadow-sm">
            <h3 class="mb-5 text-sm font-semibold text-maroon-950">Top Programs by Submission Volume</h3>
            @if ($topPrograms->isEmpty())
                <p class="py-8 text-center text-sm text-maroon-900/40">No data yet.</p>
            @else
                <div class="space-y-3">
                    @foreach ($topPrograms as $i => $prog)
                        @php $pct = $maxProgramCount > 0 ? round(($prog['count'] / $maxProgramCount) * 100) : 0; @endphp
                        <div>
                            <div class="mb-1 flex items-center justify-between text-xs">
                                <div class="flex items-center gap-1.5">
                                    <span class="flex h-4 w-4 items-center justify-center rounded-full bg-maroon-800 text-[9px] font-bold text-white">{{ $i + 1 }}</span>
                                    <span class="font-semibold text-maroon-950">{{ $prog['code'] }}</span>
                                    <span class="hidden text-maroon-900/50 sm:inline truncate max-w-[150px]">{{ $prog['name'] }}</span>
                                </div>
                                <span class="font-semibold text-maroon-900/70">{{ $prog['count'] }}</span>
                            </div>
                            <div class="h-2.5 w-full overflow-hidden rounded-full bg-maroon-900/8">
                                <div class="h-full rounded-full bg-gold-500 transition-all duration-500"
                                     style="width: {{ $pct }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endsection
