@extends('layouts.app')

@section('title', 'Verify email address')

@section('content')
<x-page-shell eyebrow="Step 2 of 2 · Email verification" title="Provide active email address">
    <x-slot:lead>
        We found your record on the official SASO student directory. Enter your active email address below to receive a 6-digit verification code.
    </x-slot:lead>

    <div class="space-y-6">
        <!-- Student Identity Badge -->
        <div class="rounded-2xl border border-emerald-500/20 bg-emerald-50/50 p-5">
            <div class="flex items-start gap-3">
                <div class="mt-0.5 rounded-full bg-emerald-600/10 p-1.5 text-emerald-700">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                </div>
                <div class="flex-1">
                    <p class="text-xs font-semibold uppercase tracking-wider text-emerald-800">Verified Student Record</p>
                    <p class="mt-1 text-base font-bold text-maroon-900">
                        {{ $student['first_name'] }} {{ $student['middle_name'] ? $student['middle_name'] . ' ' : '' }}{{ $student['last_name'] }}
                    </p>
                    <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-maroon-800/80">
                        <span><strong>Student ID:</strong> {{ $student['student_id'] }}</span>
                        @if (! empty($student['program']))
                            <span><strong>Program:</strong> {{ $student['program'] }}</span>
                        @endif
                        @if (! empty($student['gender']))
                            <span><strong>Gender:</strong> {{ ucfirst($student['gender']) }}</span>
                        @endif
                    </div>
                </div>
                <a href="{{ route('student.identity') }}" class="text-xs font-semibold text-maroon-700 underline hover:text-maroon-600">
                    Not you?
                </a>
            </div>
        </div>

        @if (! empty($student['resubmit_control_number']))
            <div class="rounded-2xl border border-amber-300 bg-amber-50 px-5 py-4 text-sm text-amber-950">
                <p class="font-semibold">Revising rejected application {{ $student['resubmit_control_number'] }}</p>
                <p class="mt-1 text-amber-900/80">
                    Your previous LOA request was not approved. Verify your email below to receive a resubmission link for your existing application instead of creating a duplicate.
                </p>
            </div>
        @endif

        <form method="POST" action="{{ route('student.identity.email.store') }}" class="space-y-5 rounded-2xl border border-maroon-900/10 bg-white p-6 sm:p-8">
            @csrf

            <div>
                <label for="email" class="block text-sm font-medium text-maroon-900">Active email address</label>
                <input id="email" name="email" type="email"
                       value="{{ old('email', $student['email'] ?? '') }}"
                       autofocus
                       required autocomplete="email"
                       placeholder="e.g. yourname@gmail.com, yahoo.com, or @evsu.edu.ph"
                       class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('email') border-red-400 bg-red-50 @enderror">
                <p class="mt-1.5 text-xs text-maroon-800/60">
                    You may use your personal email (Gmail, Yahoo, Outlook) or EVSU institutional email. Make sure you can access this inbox now to get your 6-digit code.
                </p>
                @error('email')
                    <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit"
                    class="w-full rounded-xl bg-maroon-800 px-4 py-3.5 text-base font-semibold text-cream-50 hover:bg-maroon-700">
                Send verification code
            </button>

            <div class="border-t border-maroon-900/10 pt-4 flex items-center justify-between text-sm text-maroon-800/70">
                <a href="{{ route('student.identity') }}" class="font-semibold text-maroon-700 underline underline-offset-2 hover:text-maroon-600">
                    ← Re-enter student details
                </a>
                <a href="{{ route('home') }}" class="font-semibold text-maroon-800/70 hover:text-maroon-900">
                    Back to home
                </a>
            </div>
        </form>
    </div>
</x-page-shell>
@endsection
