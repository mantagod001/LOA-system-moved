@extends('layouts.app')

@section('title', 'Request submitted')

@section('content')
@php
    $eyebrowLabel = $loa->isUpdate()
        ? 'EVSU-SASO-F-040 · Early Return Submitted'
        : ($loa->isExtension() ? 'EVSU-SASO-F-040 · Extension Submitted' : 'EVSU-SASO-F-040 · Submitted');
    $titleLabel = $loa->isUpdate()
        ? 'Your early return update has been received'
        : ($loa->isExtension() ? 'Your leave extension has been received' : 'Your LOA has been received');
@endphp
<x-page-shell :eyebrow="$eyebrowLabel" :title="$titleLabel" width="2xl">
    <x-slot:lead>
        A confirmation has been sent to <strong>{{ $loa->email }}</strong> with a copy of your submitted details.
    </x-slot:lead>

    <div class="space-y-4 rounded-2xl border border-maroon-900/10 bg-white p-6 sm:p-8">

        {{-- Control number --}}
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-maroon-700">Control Number</p>
            <p class="mt-1 rounded-xl bg-maroon-900 px-4 py-4 text-center font-mono text-xl tracking-wider text-gold-400">
                {{ $loa->control_number }}
            </p>
            <p class="mt-2 text-center text-xs text-maroon-800/60">Keep this number — you will need it to follow up on your request.</p>
        </div>

        <hr class="border-maroon-900/10">

        {{-- Form summary --}}
        <div>
            <p class="mb-3 text-sm font-semibold text-maroon-900">Submitted details</p>
            <dl class="space-y-2 text-sm text-maroon-800/80">
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 font-medium text-maroon-900">Student ID</dt>
                    <dd>{{ $loa->student_id }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 font-medium text-maroon-900">First name</dt>
                    <dd>{{ $loa->first_name ?: $loa->full_name }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 font-medium text-maroon-900">Middle name</dt>
                    <dd>{{ \App\Support\PersonName::normalizeMiddle($loa->middle_name) ?: '—' }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 font-medium text-maroon-900">Last name</dt>
                    <dd>{{ $loa->last_name ?: '—' }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 font-medium text-maroon-900">Department</dt>
                    <dd>{{ $loa->department?->name ?? '—' }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 font-medium text-maroon-900">Program</dt>
                    <dd>{{ $loa->program?->name ?? '—' }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 font-medium text-maroon-900">Year level</dt>
                    <dd>{{ $loa->year_level ?? '—' }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 font-medium text-maroon-900">Semester</dt>
                    <dd>{{ $loa->academicTermLabel() }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 font-medium text-maroon-900">Leave period</dt>
                    <dd>{{ $loa->start_date?->format('M j, Y') }} — {{ $loa->return_date?->format('M j, Y') }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-36 shrink-0 font-medium text-maroon-900">Submitted</dt>
                    <dd>{{ $loa->submitted_at?->format('M j, Y g:i A') }}</dd>
                </div>
            </dl>
        </div>

        <hr class="border-maroon-900/10">

        {{-- What happens next --}}
        <div>
            <p class="mb-2 text-sm font-semibold text-maroon-900">What happens next</p>
            <p class="text-sm leading-relaxed text-maroon-800/80">
                @php $usesCoordinator = $loa->requiresProgramCoordinator(); @endphp
                @if ($loa->isUpdate())
                    @if ($usesCoordinator)
                        Your Program Coordinator will review your early return update first, followed by your Department Head, the SASO Officer, and Campus Director.
                    @else
                        Your Department Head will review your early return update first, followed by the SASO Officer and Campus Director.
                    @endif
                @elseif ($loa->isExtension())
                    @if ($usesCoordinator)
                        Your Program Coordinator will review your extension first, followed by your Department Head, the SASO Officer, and Campus Director.
                    @else
                        Your Department Head will review your extension first, followed by the SASO Officer and Campus Director.
                    @endif
                @else
                    @if ($usesCoordinator)
                        Your Program Coordinator will review your application first, followed by your Department Head, the SASO Officer, and Campus Director.
                    @else
                        Your Department Head will review your application first, followed by the SASO Officer and Campus Director.
                    @endif
                @endif
                You will receive an email update at each step. If your request is not approved, you will receive a link to resubmit with any corrections.
            </p>
        </div>

        <div class="border-t border-maroon-900/10 pt-4 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('student.status') }}"
               class="inline-flex rounded-xl bg-maroon-800 px-4 py-2.5 text-sm font-semibold text-cream-50 hover:bg-maroon-700">
                Check LOA Status
            </a>
            <a href="{{ route('home') }}" class="text-sm font-semibold text-maroon-700 hover:text-maroon-900">Back to home</a>
        </div>
    </div>
</x-page-shell>
@endsection
