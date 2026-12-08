@extends('layouts.app')

@section('title', 'Resubmission received')

@section('content')
<x-page-shell eyebrow="EVSU-SASO-F-040 · Resubmitted" title="Your updated LOA has been received" width="2xl">
    <x-slot:lead>
        Your resubmission is back in the approval queue from the office that last rejected it.
    </x-slot:lead>

    <div class="space-y-4 rounded-2xl border border-maroon-900/10 bg-white p-6 sm:p-8">

        {{-- New control number --}}
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-maroon-700">Updated Control Number</p>
            <p class="mt-1 rounded-xl bg-maroon-900 px-4 py-4 text-center font-mono text-xl tracking-wider text-gold-400">
                {{ $control_number }}
            </p>
            <p class="mt-2 text-center text-xs text-maroon-800/60">
                Keep this number — your application has been updated with the revision suffix.
            </p>
        </div>

        @if (!empty($loa))
            <hr class="border-maroon-900/10">

            <div>
                <p class="mb-3 text-sm font-semibold text-maroon-900">Updated details</p>
                <dl class="space-y-2 text-sm text-maroon-800/80">
                    <div class="flex gap-2">
                        <dt class="w-36 shrink-0 font-medium text-maroon-900">Student ID</dt>
                        <dd>{{ $loa->student_id }}</dd>
                    </div>
                    <div class="flex gap-2">
                        <dt class="w-36 shrink-0 font-medium text-maroon-900">Name</dt>
                        <dd>{{ $loa->full_name }}</dd>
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
                        <dt class="w-36 shrink-0 font-medium text-maroon-900">Leave period</dt>
                        <dd>{{ $loa->start_date?->format('M j, Y') }} — {{ $loa->return_date?->format('M j, Y') }}</dd>
                    </div>
                </dl>
            </div>
        @endif

        <hr class="border-maroon-900/10">

        {{-- What happens next --}}
        <div>
            <p class="mb-2 text-sm font-semibold text-maroon-900">What happens next</p>
            <p class="text-sm leading-relaxed text-maroon-800/80">
                Offices that already approved this leave stay approved. The office that rejected it reviews again.
                You will receive an email when there is a decision.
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
