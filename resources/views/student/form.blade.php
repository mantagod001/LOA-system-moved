@php
    $isExtension = $loa->isExtension();
    $isUpdate = $loa->isUpdate();
    $isChildFlow = $isExtension || $isUpdate;
@endphp
@extends('layouts.app')

@section('title', $isUpdate ? 'Update return date form' : ($isExtension ? 'Leave extension form' : 'LOA form'))

@section('content')
<x-page-shell eyebrow="EVSU-SASO-F-040" title="{{ $isUpdate ? 'Update Leave (Return earlier)' : ($isExtension ? 'Leave of Absence extension' : 'Leave of Absence application') }}" width="2xl">
    <x-slot:lead>
        Submitting as <strong>{{ $access->email }}</strong>.
        @php
            $usesProgramCoordinator = ($parentLoa ?? $loa)->requiresProgramCoordinator();
            $reviewChain = $usesProgramCoordinator
                ? 'Program Coordinator, Department Head, SASO, and Campus Director'
                : 'Department Head, SASO, and Campus Director';
        @endphp
        @if ($isUpdate)
            Academic details stay as on your approved leave. Pick an earlier return date (at least one month from your original start date). Your updated leave is reviewed by the {{ $reviewChain }}.
        @elseif ($isExtension)
            Academic details stay as on the approved leave. Pick a new return date (minimum 1 month extension; up to 12 months total from your original start date across all leaves). The leave extension is reviewed by the {{ $reviewChain }}.
        @else
            @if (!empty($officialPrefill))
                Your student number and name are filled from the official list. Complete the rest of the form. <strong>Leave may not exceed one year</strong> from the start date.
            @else
                Fill in your student information and leave details below. If your email is on the official list, your student number and name fill in automatically. <strong>Leave may not exceed one year</strong> from the start date.
            @endif
        @endif
    </x-slot:lead>

    <form method="POST" action="{{ route('student.form.store', $token) }}" enctype="multipart/form-data" class="space-y-4 rounded-2xl border border-maroon-900/10 bg-white p-6 sm:p-8">
        @csrf

        @if ($isChildFlow)
            <div class="rounded-xl border border-maroon-900/10 bg-cream-50 px-4 py-4">
                <p class="text-sm font-semibold text-maroon-900">From your approved leave</p>
                <p class="mt-1 text-xs text-maroon-800/70">These details cannot be changed on an {{ $isUpdate ? 'early return update' : 'extension' }}. Use a new LOA request if they are wrong.</p>
                <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-maroon-800/60">Student number</dt>
                        <dd class="font-medium text-maroon-900">{{ $loa->student_id }}</dd>
                    </div>
                    <div>
                        <dt class="text-maroon-800/60">Name</dt>
                        <dd class="font-medium text-maroon-900">{{ $loa->full_name }}</dd>
                    </div>
                    <div>
                        <dt class="text-maroon-800/60">Department</dt>
                        <dd class="font-medium text-maroon-900">{{ $loa->department?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-maroon-800/60">Program / year</dt>
                        <dd class="font-medium text-maroon-900">{{ $loa->program?->name ?? '—' }}{{ $loa->year_level ? ' · '.$loa->year_level : '' }}</dd>
                    </div>
                </dl>
            </div>
            <input type="hidden" name="student_id" value="{{ $loa->student_id }}">
            <input type="hidden" name="first_name" value="{{ $loa->first_name }}">
            <input type="hidden" name="middle_name" value="{{ $loa->middle_name }}">
            <input type="hidden" name="last_name" value="{{ $loa->last_name }}">
            <input type="hidden" name="department_id" value="{{ $loa->department_id }}">
            <input type="hidden" name="program_id" value="{{ $loa->program_id }}">
            <input type="hidden" name="year_level" value="{{ $loa->year_level }}">
        @else
            <div>
                <label for="student_id" class="block text-sm font-medium text-maroon-900">Student number</label>
                <input id="student_id" name="student_id" required
                    value="{{ old('student_id', $loa->student_id) }}"
                    inputmode="numeric"
                    placeholder="e.g. 2021-12345"
                    @if (!empty($officialPrefill)) readonly @endif
                    data-student-id-input
                    data-student-lookup-url="{{ url('/api/students/lookup') }}"
                    data-official-prefill="{{ !empty($officialPrefill) ? '1' : '0' }}"
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @if (!empty($officialPrefill)) bg-maroon-50 @else bg-cream-50 @endif @error('student_id') border-red-400 bg-red-50 @enderror">
                @if (!empty($officialPrefill))
                    <p class="mt-1 text-sm text-maroon-800/70">Filled from the official student list. You do not need to type this.</p>
                @else
                    <p data-student-lookup-status class="mt-1 text-sm text-maroon-800/70"></p>
                @endif
                @error('student_id') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label for="first_name" class="block text-sm font-medium text-maroon-900">First name</label>
                    <input id="first_name" name="first_name" required value="{{ old('first_name', $loa->first_name) }}" placeholder="e.g. Juan"
                        data-official-name
                        @if (!empty($officialPrefill)) readonly @endif
                        class="mt-1 w-full rounded-xl border border-maroon-900/15 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @if (!empty($officialPrefill)) bg-maroon-50 @else bg-cream-50 @endif @error('first_name') border-red-400 bg-red-50 @enderror">
                    @error('first_name') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="middle_name" class="block text-sm font-medium text-maroon-900">Middle name <span class="font-normal text-maroon-800/50">(optional)</span></label>
                    <input id="middle_name" name="middle_name" value="{{ old('middle_name', $loa->middle_name) }}" placeholder="e.g. Reyes or R."
                        data-official-name
                        @if (!empty($officialPrefill)) readonly @endif
                        class="mt-1 w-full rounded-xl border border-maroon-900/15 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @if (!empty($officialPrefill)) bg-maroon-50 @else bg-cream-50 @endif @error('middle_name') border-red-400 bg-red-50 @enderror">
                    @error('middle_name') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="last_name" class="block text-sm font-medium text-maroon-900">Last name</label>
                    <input id="last_name" name="last_name" required value="{{ old('last_name', $loa->last_name) }}" placeholder="e.g. Dela Cruz"
                        data-official-name
                        @if (!empty($officialPrefill)) readonly @endif
                        class="mt-1 w-full rounded-xl border border-maroon-900/15 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @if (!empty($officialPrefill)) bg-maroon-50 @else bg-cream-50 @endif @error('last_name') border-red-400 bg-red-50 @enderror">
                    @error('last_name') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label for="department_id" class="block text-sm font-medium text-maroon-900">Department</label>
                    <select id="department_id" name="department_id" required data-department-filter
                        class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('department_id') border-red-400 bg-red-50 @enderror">
                        <option value="">Select department</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected(old('department_id', $loa->department_id) == $department->id)>{{ $department->name }}</option>
                        @endforeach
                    </select>
                    @error('department_id') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="program_id" class="block text-sm font-medium text-maroon-900">Program</label>
                    <select id="program_id" name="program_id" required data-program-select data-selected-program="{{ old('program_id', $loa->program_id) }}"
                        class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('program_id') border-red-400 bg-red-50 @enderror">
                        <option value="">Select department first</option>
                    </select>
                    @error('program_id') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="year_level" class="block text-sm font-medium text-maroon-900">Year level</label>
                    <select id="year_level" name="year_level" required data-year-select
                        class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('year_level') border-red-400 bg-red-50 @enderror">
                        <option value="">Select program first</option>
                    </select>
                    @error('year_level') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
                </div>
            </div>
            <script type="application/json" data-programs-json>@json($programs)</script>
            <input type="hidden" id="year_level_saved" value="{{ old('year_level', $loa->year_level ?? '') }}">
        @endif

        <div class="space-y-4">
            <x-semester-fields :years="$academicYears" :semesters="$semesters" :loa="$loa" :locked="$isChildFlow" />

            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                @if ($isUpdate && $parentLoa)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-amber-200/70 pb-2 mb-2">
                        <span class="font-semibold text-amber-950">Early return update</span>
                        <div class="text-xs font-semibold">
                            <span class="rounded bg-sky-100 text-sky-900 px-2 py-0.5">Current return: {{ $parentLoa->return_date?->format('M j, Y') ?? '—' }}</span>
                        </div>
                    </div>
                    <p class="text-amber-900/90">
                        You are requesting to return earlier than your declared return date of <strong>{{ $parentLoa->return_date?->format('F j, Y') ?? '—' }}</strong>.
                        The revised return date must be earlier than your current return date and at least <strong>one (1) month</strong> from your original start date ({{ $parentLoa->start_date?->format('F j, Y') }}).
                    </p>
                @elseif ($isExtension && $parentLoa)
                    @php
                        $usedMonths = $parentLoa->durationInMonths();
                        $remainingMonths = \App\Models\LoaRequest::remainingAllowableMonths($parentLoa->student_id, $parentLoa->rootLoaId());
                    @endphp
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-amber-200/70 pb-2 mb-2">
                        <span class="font-semibold text-amber-950">Leave duration status (12 months maximum)</span>
                        <div class="flex gap-2 text-xs font-semibold">
                            <span class="rounded bg-amber-200/70 px-2 py-0.5 text-amber-950">Total used: {{ $usedMonths }} {{ $usedMonths == 1 ? 'month' : 'months' }}</span>
                            <span class="rounded bg-emerald-100 text-emerald-800 px-2 py-0.5">Remaining allowable: {{ $remainingMonths }} {{ $remainingMonths == 1 ? 'month' : 'months' }}</span>
                        </div>
                    </div>
                    <p class="text-amber-900/90">
                        Your current leave ends on <strong>{{ $parentLoa->return_date?->format('F j, Y') ?? '—' }}</strong>.
                        Extensions must be at least <strong>one (1) month</strong> and cannot exceed the <strong>12-month maximum</strong> from your original start date ({{ $parentLoa->start_date?->format('F j, Y') }}).
                    </p>
                @else
                    @php
                        $excludeRootId = $loa->exists ? $loa->rootLoaId() : null;
                        $newUsedMonths = \App\Models\LoaRequest::cumulativeUsedMonths((string) ($loa->student_id ?? ''), $excludeRootId);
                        $newRemainingMonths = \App\Models\LoaRequest::remainingAllowableMonths((string) ($loa->student_id ?? ''), $excludeRootId);
                        $latestLockedPeriod = \App\Models\LoaRequest::latestNonCanceledLeavePeriod((string) ($loa->student_id ?? ''), $excludeRootId);
                        $minAllowedStartDate = $latestLockedPeriod ? $latestLockedPeriod['end']->copy()->addDay()->toDateString() : null;
                    @endphp
                    @if ($newUsedMonths > 0)
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-amber-200/70 pb-2 mb-2">
                            <span class="font-semibold text-amber-950">Leave duration status (12 months maximum)</span>
                            <div class="flex gap-2 text-xs font-semibold">
                                <span class="rounded bg-amber-200/70 px-2 py-0.5 text-amber-950">Previously used: {{ $newUsedMonths }} {{ $newUsedMonths == 1 ? 'month' : 'months' }}</span>
                                <span class="rounded bg-emerald-100 text-emerald-800 px-2 py-0.5">Remaining allowable: {{ $newRemainingMonths }} {{ $newRemainingMonths == 1 ? 'month' : 'months' }}</span>
                            </div>
                        </div>
                        <p class="mt-1 text-amber-900/80">The minimum Leave of Absence period is <strong>one (1) month</strong> and this request cannot exceed your remaining allowance of <strong>{{ $newRemainingMonths }} {{ $newRemainingMonths == 1 ? 'month' : 'months' }}</strong>.</p>
                    @else
                        <p class="font-semibold">Leave duration requirements</p>
                        <p class="mt-1 text-amber-900/80">The minimum Leave of Absence period is <strong>one (1) month</strong> and the maximum allowed duration is <strong>one (1) year (12 months)</strong> from the expected start date.</p>
                    @endif
                    @if ($latestLockedPeriod && $minAllowedStartDate)
                        <p class="mt-1 text-amber-950">
                            Previous leave period locked (<strong>{{ $latestLockedPeriod['start']->format('F j, Y') }} – {{ $latestLockedPeriod['end']->format('F j, Y') }}</strong>). Next start date must be on or after <strong>{{ $latestLockedPeriod['end']->copy()->addDay()->format('F j, Y') }}</strong>.
                        </p>
                    @endif
                @endif
                <p class="mt-1 font-medium" data-leave-limit-hint>Select a start date to see the allowed return date range.</p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="start_date" class="block text-sm font-medium text-maroon-900">{{ $isChildFlow ? 'Original start date' : 'Expected start date' }}</label>
                    <input id="start_date" name="start_date" type="date" required data-leave-start
                        value="{{ old('start_date', $loa->start_date?->format('Y-m-d')) }}"
                        @if (! $isChildFlow && ! empty($minAllowedStartDate))
                            min="{{ $minAllowedStartDate }}"
                            data-leave-min-start="{{ $minAllowedStartDate }}"
                        @endif
                        @if ($isChildFlow) readonly @endif
                        class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 {{ $isChildFlow ? 'text-maroon-900/70' : '' }} @error('start_date') border-red-400 bg-red-50 @enderror">
                    @error('start_date') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="return_date" class="block text-sm font-medium text-maroon-900">{{ $isUpdate ? 'Revised early return date' : ($isExtension ? 'New return date' : 'Expected return date') }}</label>
                    <input id="return_date" name="return_date" type="date" required data-leave-return
                        @if ($isUpdate && $parentLoa?->return_date)
                            data-leave-update-from="{{ $parentLoa->return_date->format('Y-m-d') }}"
                            data-leave-update-start="{{ $parentLoa->start_date?->format('Y-m-d') }}"
                            min="{{ $parentLoa->start_date ? $parentLoa->start_date->copy()->addMonth()->format('Y-m-d') : '' }}"
                            max="{{ $parentLoa->return_date->copy()->subDay()->format('Y-m-d') }}"
                        @elseif ($isExtension && $parentLoa?->return_date)
                            data-leave-extension-from="{{ $parentLoa->return_date->format('Y-m-d') }}"
                            data-leave-original-start="{{ $parentLoa->start_date?->format('Y-m-d') }}"
                            min="{{ $parentLoa->return_date->copy()->addMonth()->format('Y-m-d') }}"
                            max="{{ $parentLoa->start_date ? $parentLoa->start_date->copy()->addYear()->format('Y-m-d') : '' }}"
                        @elseif (! $isChildFlow && isset($newRemainingMonths) && $newRemainingMonths < 12)
                            data-leave-remaining-months="{{ $newRemainingMonths }}"
                        @endif
                        value="{{ old('return_date', $loa->return_date?->format('Y-m-d')) }}"
                        class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('return_date') border-red-400 bg-red-50 @enderror">
                    @error('return_date') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <x-reason-grammar
            :label="$isUpdate ? 'Reason for early return' : ($isExtension ? 'Reason for extension' : 'Reason for leave')"
            :value="old('reason', $loa->reason)"
            :url="route('student.form.grammar', $token)"
            :purpose="$isUpdate ? 'update' : ($isExtension ? 'extension' : 'leave')"
        />

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label for="parent_first_name" class="block text-sm font-medium text-maroon-900">Parent / guardian first name</label>
                <input id="parent_first_name" name="parent_first_name" required value="{{ old('parent_first_name', $loa->parent_first_name) }}" placeholder="e.g. Maria"
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('parent_first_name') border-red-400 bg-red-50 @enderror">
                @error('parent_first_name') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="parent_middle_name" class="block text-sm font-medium text-maroon-900">Middle name <span class="font-normal text-maroon-800/50">(optional)</span></label>
                <input id="parent_middle_name" name="parent_middle_name" value="{{ old('parent_middle_name', $loa->parent_middle_name) }}" placeholder="e.g. Santos or S."
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('parent_middle_name') border-red-400 bg-red-50 @enderror">
                @error('parent_middle_name') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="parent_last_name" class="block text-sm font-medium text-maroon-900">Last name</label>
                <input id="parent_last_name" name="parent_last_name" required value="{{ old('parent_last_name', $loa->parent_last_name) }}" placeholder="e.g. Dela Cruz"
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('parent_last_name') border-red-400 bg-red-50 @enderror">
                @error('parent_last_name') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="parent_relationship" class="block text-sm font-medium text-maroon-900">Relationship</label>
                @php
                    $selectedRelationship = old('parent_relationship');
                    if (! $selectedRelationship && $loa->parent_relationship) {
                        $selectedRelationship = collect($relationships)->first(function ($r) use ($loa) {
                            return $r->label() === $loa->parent_relationship
                                || $r->value === strtolower((string) $loa->parent_relationship);
                        })?->value;
                    }
                @endphp
                <select id="parent_relationship" name="parent_relationship" required
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('parent_relationship') border-red-400 bg-red-50 @enderror">
                    <option value="">Select relationship</option>
                    @foreach ($relationships as $relationship)
                        <option value="{{ $relationship->value }}" @selected($selectedRelationship === $relationship->value)>{{ $relationship->label() }}</option>
                    @endforeach
                </select>
                @error('parent_relationship') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="parent_phone" class="block text-sm font-medium text-maroon-900">Active phone number</label>
                <div class="mt-1 flex rounded-xl border border-maroon-900/15 bg-cream-50 focus-within:ring-2 focus-within:ring-maroon-700 overflow-hidden @error('parent_phone') border-red-400 bg-red-50 @enderror">
                    <span class="flex items-center bg-maroon-900/5 border-r border-maroon-900/15 px-3 text-sm font-medium text-maroon-700 select-none">+63</span>
                    <input id="parent_phone" name="parent_phone" type="tel" required
                        value="{{ old('parent_phone', $loa->parentPhoneForInput()) }}"
                        class="flex-1 bg-cream-50 px-3 py-3 text-base outline-none @error('parent_phone') bg-red-50 @enderror"
                        placeholder="917-123-4567"
                        maxlength="12"
                        inputmode="numeric"
                        data-phone-input>
                </div>
                @error('parent_phone') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <x-attachment-rows :categories="$attachmentCategories" />

        <x-consent-checkbox />

        <button type="submit"
                data-consent-submit
                @disabled(! old('consent'))
                class="w-full rounded-xl bg-maroon-800 px-4 py-3.5 text-base font-semibold text-cream-50 hover:bg-maroon-700 disabled:cursor-not-allowed disabled:opacity-60">
            {{ $isUpdate ? 'Submit early return request' : ($isExtension ? 'Submit extension request' : 'Submit LOA request') }}
        </button>
    </form>
</x-page-shell>
@endsection
