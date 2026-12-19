@extends('layouts.staff')

@section('eyebrow', 'SASO Records · Back-End Encoding')
@section('title', 'Encode Previous / Official LOA')

@section('content')
    <div class="mb-6 rounded-2xl border border-maroon-900/10 bg-white p-5 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wider text-maroon-600">Pre-Existing &amp; Historical LOA Entry</p>
        <p class="mt-1 text-sm text-maroon-900/75">
            Use this form to encode students who were already officially approved for a Leave of Absence outside LeaveFlow (for example, from a previous semester or 1–2 years ago).
            The system assigns an official Control Number, attaches their scanned documents, and updates their active email address.
        </p>
    </div>

    <form method="POST" action="{{ route('staff.loa.encode.store') }}" enctype="multipart/form-data"
          class="space-y-6 rounded-2xl border border-maroon-900/10 bg-white p-6 shadow-sm">
        @csrf

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="student_id" class="block text-sm font-medium text-maroon-900">Student number</label>
                <input id="student_id" name="student_id" required
                    value="{{ old('student_id') }}"
                    inputmode="numeric"
                    placeholder="e.g. 2021-12345"
                    data-student-id-input
                    data-student-lookup-url="{{ url('/api/students/lookup') }}"
                    data-official-prefill="0"
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('student_id') border-red-400 bg-red-50 @enderror">
                <p data-student-lookup-status class="mt-1 text-xs text-maroon-800/70">If listed in the Student Directory, name and program auto-fill.</p>
                @error('student_id') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="email" class="block text-sm font-medium text-maroon-900">Student active email address</label>
                <input id="email" name="email" type="email" required
                    value="{{ old('email') }}"
                    placeholder="student@evsu.edu.ph or active personal email"
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('email') border-red-400 bg-red-50 @enderror">
                @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label for="first_name" class="block text-sm font-medium text-maroon-900">First name</label>
                <input id="first_name" name="first_name" required value="{{ old('first_name') }}" placeholder="e.g. Juan"
                    data-official-name
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('first_name') border-red-400 bg-red-50 @enderror">
                @error('first_name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="middle_name" class="block text-sm font-medium text-maroon-900">Middle name <span class="font-normal text-maroon-800/50">(optional)</span></label>
                <input id="middle_name" name="middle_name" value="{{ old('middle_name') }}" placeholder="e.g. Reyes or R."
                    data-official-name
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('middle_name') border-red-400 bg-red-50 @enderror">
                @error('middle_name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="last_name" class="block text-sm font-medium text-maroon-900">Last name</label>
                <input id="last_name" name="last_name" required value="{{ old('last_name') }}" placeholder="e.g. Dela Cruz"
                    data-official-name
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('last_name') border-red-400 bg-red-50 @enderror">
                @error('last_name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label for="department_id" class="block text-sm font-medium text-maroon-900">Department</label>
                <select id="department_id" name="department_id" required data-department-filter
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('department_id') border-red-400 bg-red-50 @enderror">
                    <option value="">Select department</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected(old('department_id') == $department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
                @error('department_id') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="program_id" class="block text-sm font-medium text-maroon-900">Program</label>
                <select id="program_id" name="program_id" required data-program-select data-selected-program="{{ old('program_id') }}"
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('program_id') border-red-400 bg-red-50 @enderror">
                    <option value="">Select department first</option>
                </select>
                @error('program_id') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="year_level" class="block text-sm font-medium text-maroon-900">Year level</label>
                <select id="year_level" name="year_level" required data-year-select
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('year_level') border-red-400 bg-red-50 @enderror">
                    <option value="">Select program first</option>
                </select>
                @error('year_level') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>
        <script type="application/json" data-programs-json>@json($programs)</script>
        <input type="hidden" id="year_level_saved" value="{{ old('year_level', '') }}">

        <x-semester-fields :years="$academicYears" :semesters="$semesters" />

        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
            <p class="font-semibold">Historical / Official LOA Dates</p>
            <p class="mt-1 text-amber-900/80">
                Past dates and multi-semester or 1–2 year legacy durations are permitted here. If the expected return date has already passed and the student has not returned, LeaveFlow will automatically flag the record as <strong>Exceeded leave</strong>.
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="start_date" class="block text-sm font-medium text-maroon-900">Leave start date</label>
                <input id="start_date" name="start_date" type="date" required
                    value="{{ old('start_date') }}"
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('start_date') border-red-400 bg-red-50 @enderror">
                @error('start_date') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="return_date" class="block text-sm font-medium text-maroon-900">Expected return date</label>
                <input id="return_date" name="return_date" type="date" required
                    value="{{ old('return_date') }}"
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('return_date') border-red-400 bg-red-50 @enderror">
                @error('return_date') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label for="reason" class="block text-sm font-medium text-maroon-900">Official reason for leave</label>
            <textarea id="reason" name="reason" rows="3" required
                placeholder="Reason recorded on the official LOA form…"
                class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('reason') border-red-400 bg-red-50 @enderror">{{ old('reason') }}</textarea>
            @error('reason') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label for="parent_first_name" class="block text-sm font-medium text-maroon-900">Parent / guardian first name</label>
                <input id="parent_first_name" name="parent_first_name" required value="{{ old('parent_first_name') }}" placeholder="e.g. Maria"
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('parent_first_name') border-red-400 bg-red-50 @enderror">
                @error('parent_first_name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="parent_middle_name" class="block text-sm font-medium text-maroon-900">Middle name <span class="font-normal text-maroon-800/50">(optional)</span></label>
                <input id="parent_middle_name" name="parent_middle_name" value="{{ old('parent_middle_name') }}" placeholder="e.g. Santos or S."
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('parent_middle_name') border-red-400 bg-red-50 @enderror">
                @error('parent_middle_name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="parent_last_name" class="block text-sm font-medium text-maroon-900">Last name</label>
                <input id="parent_last_name" name="parent_last_name" required value="{{ old('parent_last_name') }}" placeholder="e.g. Dela Cruz"
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('parent_last_name') border-red-400 bg-red-50 @enderror">
                @error('parent_last_name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="parent_relationship" class="block text-sm font-medium text-maroon-900">Relationship</label>
                <select id="parent_relationship" name="parent_relationship" required
                    class="mt-1 w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-3 text-base outline-none ring-maroon-700 focus:ring-2 @error('parent_relationship') border-red-400 bg-red-50 @enderror">
                    <option value="">Select</option>
                    @foreach ($relationships as $relationship)
                        <option value="{{ $relationship->value }}" @selected(old('parent_relationship') === $relationship->value)>{{ $relationship->label() }}</option>
                    @endforeach
                </select>
                @error('parent_relationship') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="parent_phone" class="block text-sm font-medium text-maroon-900">Active phone number</label>
                <div class="mt-1 flex rounded-xl border border-maroon-900/15 bg-cream-50 focus-within:ring-2 focus-within:ring-maroon-700 overflow-hidden @error('parent_phone') border-red-400 bg-red-50 @enderror">
                    <span class="flex items-center bg-maroon-900/5 border-r border-maroon-900/15 px-3 text-sm font-medium text-maroon-700 select-none">+63</span>
                    <input id="parent_phone" name="parent_phone" type="tel" required
                        value="{{ old('parent_phone') }}"
                        inputmode="numeric" maxlength="12" data-phone-input
                        placeholder="917-123-4567"
                        class="flex-1 bg-cream-50 px-3 py-3 text-base outline-none @error('parent_phone') bg-red-50 @enderror">
                </div>
                <p class="mt-1 text-xs text-maroon-800/60">10-digit Philippine mobile number (automatically formatted as 9XX-XXX-XXXX).</p>
                @error('parent_phone') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <x-attachment-rows :categories="$attachmentCategories" />

        <div class="rounded-xl border border-maroon-900/10 bg-cream-50 p-4 space-y-2.5">
            <p class="text-xs font-semibold uppercase tracking-wider text-maroon-700">Record Status &amp; Student Email Updates</p>
            <label class="flex items-start gap-2.5 text-sm text-maroon-900 cursor-pointer">
                <input type="checkbox" name="notify_student" value="1" @checked(old('notify_student', '1'))
                       class="mt-1 h-4 w-4 rounded border-maroon-900/30 text-maroon-800 focus:ring-maroon-700">
                <span>Email the student their official <strong>Control Number &amp; Approved LOA PDF</strong> immediately.</span>
            </label>
            <label id="encode-exceeded-label" class="flex items-start gap-2.5 text-sm text-maroon-900 cursor-pointer">
                <input id="encode-send-exceeded" type="checkbox" name="send_exceeded_notice" value="1" @checked(old('send_exceeded_notice', '1'))
                       class="mt-1 h-4 w-4 rounded border-maroon-900/30 text-maroon-800 focus:ring-maroon-700">
                <span>If the expected return date has already passed and the student has not returned, also email an <strong>Exceeded Leave Notice</strong>.</span>
            </label>
            <label id="encode-returned-label" class="flex items-start gap-2.5 text-sm text-maroon-900 cursor-pointer">
                <input id="encode-already-returned" type="checkbox" name="already_returned" value="1" @checked(old('already_returned'))
                       class="mt-1 h-4 w-4 rounded border-maroon-900/30 text-maroon-800 focus:ring-maroon-700">
                <span>Student has <strong>already returned</strong> (completed past leave — only applicable if expected return date is today or earlier; disables Exceeded Leave Notice).</span>
            </label>
            @error('already_returned') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
            <a href="{{ route('staff.pipeline') }}"
               class="rounded-xl border border-maroon-900/20 bg-white px-5 py-3 text-sm font-semibold text-maroon-800 hover:bg-cream-100">
                Cancel
            </a>
            <button type="submit"
                    class="rounded-xl bg-maroon-800 px-6 py-3 text-sm font-semibold text-cream-50 shadow-sm hover:bg-maroon-700">
                Save Official LOA &amp; Generate Control Number
            </button>
        </div>
    </form>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const returnDateInput = document.getElementById('return_date');
    const exceededCb      = document.getElementById('encode-send-exceeded');
    const returnedCb      = document.getElementById('encode-already-returned');
    const exceededLabel   = document.getElementById('encode-exceeded-label');
    const returnedLabel   = document.getElementById('encode-returned-label');

    if (!exceededCb || !returnedCb) return;

    const todayIso = () => {
        const d = new Date();
        return d.getFullYear() + '-'
            + String(d.getMonth() + 1).padStart(2, '0') + '-'
            + String(d.getDate()).padStart(2, '0');
    };

    const toggleLabelState = (label, disabled) => {
        if (!label) return;
        label.classList.toggle('opacity-50', disabled);
        label.classList.toggle('cursor-not-allowed', disabled);
        label.classList.toggle('cursor-pointer', !disabled);
    };

    const syncOptionBoxes = () => {
        const val = returnDateInput?.value || '';
        const today = todayIso();
        const isFuture = Boolean(val && val > today);
        const isTodayOrFuture = Boolean(val && val >= today);

        if (isFuture) {
            returnedCb.checked = false;
            returnedCb.disabled = true;
            toggleLabelState(returnedLabel, true);
        } else {
            returnedCb.disabled = false;
            toggleLabelState(returnedLabel, false);
        }

        const disableExceeded = isTodayOrFuture || returnedCb.checked;
        if (disableExceeded) {
            exceededCb.checked = false;
        }
        exceededCb.disabled = disableExceeded;
        toggleLabelState(exceededLabel, disableExceeded);
    };

    returnedCb.addEventListener('change', syncOptionBoxes);
    exceededCb.addEventListener('change', () => {
        if (exceededCb.checked) {
            returnedCb.checked = false;
        }
        syncOptionBoxes();
    });
    returnDateInput?.addEventListener('change', syncOptionBoxes);
    returnDateInput?.addEventListener('input', syncOptionBoxes);
    syncOptionBoxes();
});
</script>
@endpush
