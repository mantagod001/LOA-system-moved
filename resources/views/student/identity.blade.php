@php
    $isExtension = $isExtension ?? false;
    $isUpdate = $isUpdate ?? false;
    $isChildFlow = $isExtension || $isUpdate;
@endphp
@extends('layouts.app')

@section('title', $isUpdate ? 'Update Leave (Return Earlier)' : ($isExtension ? 'Extend leave' : 'Request LOA'))

@section('content')
<x-page-shell eyebrow="{{ $isChildFlow ? 'Student · no account needed' : 'Step 1 of 2 · Student lookup' }}"
             title="{{ $isUpdate ? 'Update Leave — Return Earlier' : ($isExtension ? 'Extend an approved leave' : 'Request Leave of Absence') }}">
    <x-slot:lead>
        @if ($isUpdate)
            Returning earlier than your declared return date? Enter the student number from your approved leave. After email verification, select your new earlier return date.
        @elseif ($isExtension)
            Enter the student number from your approved leave. Your verified leave email will auto-fill, and after verification the extension form is pre-filled from that leave.
        @else
            Enter your Student ID number, First name, and Last name as officially enrolled. We will verify your record against the SASO student directory before sending your verification code.
        @endif
    </x-slot:lead>

    @if ($errors->has('token'))
        <div class="mb-4 rounded-lg border border-maroon-600/20 bg-maroon-600/10 px-4 py-3 text-sm text-maroon-800">
            <p>{{ $errors->first('token') }}</p>
            <p class="mt-2 font-semibold">What to do next: start your request below.</p>
        </div>
    @endif

    <form method="POST" action="{{ route($isUpdate ? 'student.update.store' : ($isExtension ? 'student.extend.store' : 'student.identity.store')) }}" class="space-y-5 rounded-2xl border border-maroon-900/10 bg-white p-6 sm:p-8">
        @csrf

        <div>
            <label for="student_id" class="block text-sm font-medium text-maroon-900">Student number</label>
            <input id="student_id" name="student_id" required
                   value="{{ old('student_id') }}"
                   inputmode="numeric"
                   autofocus
                   placeholder="e.g. 2021-12345"
                   data-student-id-input
                   class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('student_id') border-red-400 bg-red-50 @enderror">
            @error('student_id')
                <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p>
            @enderror
        </div>

        @if ($isChildFlow)
            <div>
                <label for="email" class="block text-sm font-medium text-maroon-900">Verified leave email</label>
                <input id="email" name="email" type="email"
                       value="{{ old('email') }}"
                       readonly
                       autocomplete="email"
                       placeholder="Enter your Student number above to auto-fill"
                       class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-maroon-50/70 px-3 py-3 text-base text-maroon-950 font-medium cursor-not-allowed outline-none @error('email') border-red-400 bg-red-50 @enderror">
                <p id="extension-email-note" class="mt-1.5 text-xs text-maroon-800/70">
                    Automatically retrieved and locked to your approved LOA record. Cannot be changed.
                </p>
                @error('email')
                    <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit"
                    class="w-full rounded-xl bg-maroon-800 px-4 py-3.5 text-base font-semibold text-cream-50 hover:bg-maroon-700">
                Send verification code
            </button>
        @else
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="first_name" class="block text-sm font-medium text-maroon-900">First / Given name</label>
                    <input id="first_name" name="first_name" type="text"
                           value="{{ old('first_name') }}"
                           required
                           placeholder="e.g. Juan"
                           class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('first_name') border-red-400 bg-red-50 @enderror">
                    @error('first_name')
                        <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="last_name" class="block text-sm font-medium text-maroon-900">Last name</label>
                    <input id="last_name" name="last_name" type="text"
                           value="{{ old('last_name') }}"
                           required
                           placeholder="e.g. Dela Cruz"
                           class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('last_name') border-red-400 bg-red-50 @enderror">
                    @error('last_name')
                        <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <p class="text-xs text-maroon-800/60">
                Must match your enrolled record on the SASO student list. If not yet listed, please consult SASO.
            </p>

            <button type="submit"
                    class="w-full rounded-xl bg-maroon-800 px-4 py-3.5 text-base font-semibold text-cream-50 hover:bg-maroon-700">
                Proceed
            </button>
        @endif

        <div class="border-t border-maroon-900/10 pt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-maroon-800/70">
            @if ($isUpdate)
                <p>
                    Need to extend your leave instead?
                    <a href="{{ route('student.extend') }}" class="font-semibold text-maroon-700 underline underline-offset-2 hover:text-maroon-600">Extend leave</a>
                    ·
                    <a href="{{ route('student.identity') }}" class="font-semibold text-maroon-700 underline underline-offset-2 hover:text-maroon-600">New LOA</a>
                </p>
            @elseif ($isExtension)
                <p>
                    Returning earlier instead?
                    <a href="{{ route('student.update') }}" class="font-semibold text-maroon-700 underline underline-offset-2 hover:text-maroon-600">Update leave</a>
                    ·
                    <a href="{{ route('student.identity') }}" class="font-semibold text-maroon-700 underline underline-offset-2 hover:text-maroon-600">New LOA</a>
                </p>
            @else
                <p>
                    Need to modify an approved leave?
                    <a href="{{ route('student.extend') }}" class="font-semibold text-maroon-700 underline underline-offset-2 hover:text-maroon-600">Extend</a>
                    or
                    <a href="{{ route('student.update') }}" class="font-semibold text-maroon-700 underline underline-offset-2 hover:text-maroon-600">Return earlier</a>
                </p>
            @endif
            <div class="flex items-center gap-4">
                <a href="{{ route('student.status') }}" class="font-semibold text-maroon-700 underline underline-offset-2 hover:text-maroon-600">Check status</a>
                <a href="{{ route('home') }}" class="font-semibold text-maroon-800/70 hover:text-maroon-900">Back to home</a>
            </div>
        </div>
    </form>
</x-page-shell>

@if ($isChildFlow)
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const studentInput = document.getElementById('student_id');
        const emailInput   = document.getElementById('email');
        const noteEl       = document.getElementById('extension-email-note');
        const mode         = @json($isUpdate ? 'update' : 'extend');

        function setNote(text, toneClass) {
            if (!noteEl) return;
            noteEl.className = 'mt-1.5 text-xs ' + toneClass;
            noteEl.textContent = text;
        }

        function fetchChildLookup(id) {
            id = (id || '').trim();
            if (!/^\d{4}-\d{4,6}$/.test(id)) {
                emailInput.value = '';
                setNote('Automatically retrieved and locked to your approved LOA record. Cannot be changed.', 'text-maroon-800/70');
                return;
            }
            setNote('Looking up approved leave record…', 'text-maroon-800/70');

            fetch(`/api/students/extension-lookup/${encodeURIComponent(id)}?mode=${encodeURIComponent(mode)}`, {
                headers: { 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.found && data.email) {
                    emailInput.value = data.email;
                    if (data.blocked || data.has_in_flight || data.returned) {
                        setNote(data.message || 'This leave cannot be modified right now.', 'text-red-600 font-semibold');
                    } else {
                        setNote('✓ ' + (data.message || 'Approved leave found.'), 'text-emerald-700 font-semibold');
                    }
                } else {
                    emailInput.value = '';
                    setNote(data.message || 'No approved leave found for this Student ID.', 'text-red-600 font-medium');
                }
            })
            .catch(() => {
                setNote('Could not verify student record right now.', 'text-red-600 font-medium');
            });
        }

        let timer;
        studentInput.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(() => fetchChildLookup(this.value), 400);
        });
        studentInput.addEventListener('change', function () {
            fetchChildLookup(this.value);
        });

        if (studentInput.value) {
            fetchChildLookup(studentInput.value);
        }
    });
</script>
@endif
@endsection
