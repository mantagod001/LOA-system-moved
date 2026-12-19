@extends('layouts.staff')

@section('eyebrow', 'SASO records')
@section('title', 'Official Student Directory')

@section('content')
    <div class="mb-6 rounded-2xl border border-maroon-900/10 bg-white shadow-sm">
        <div class="border-b border-maroon-900/10 px-5 py-4">
            <p class="text-sm font-semibold text-maroon-950">
                Official Student Master List Management
            </p>
            <p class="mt-1 text-xs text-maroon-900/70">
                Upload an Excel file (.xlsx) or CSV file. Recognized columns: <strong>Student ID</strong>, <strong>Lastname</strong>, <strong>Givenname</strong> (First name), <strong>Middlename</strong>, <strong>Gender</strong>, <strong>Program</strong> (Course). Email and contact are optional.
            </p>
        </div>

        <form method="POST" action="{{ route('staff.students.preview') }}" enctype="multipart/form-data"
              class="flex flex-wrap items-end gap-4 px-5 py-4">
            @csrf
            <div class="min-w-[16rem] flex-1">
                <label for="csv" class="mb-1 block text-xs font-semibold uppercase tracking-wider text-maroon-900/50">Choose Excel / CSV file</label>
                <input id="csv" name="csv" type="file" accept=".csv,.xlsx,.xls" required
                       class="w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 file:mr-3 file:rounded-md file:border-0 file:bg-maroon-800 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-cream-50">
                @error('csv') <p class="mt-1 text-sm text-maroon-600">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="rounded-lg bg-maroon-800 px-4 py-2.5 text-sm font-semibold text-cream-50 shadow-sm hover:bg-maroon-700">
                Preview &amp; Upload
            </button>
        </form>
    </div>

    <div class="overflow-hidden rounded-2xl border border-maroon-900/10 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-maroon-900/10 px-5 py-4">
            <div>
                <p class="text-sm font-semibold text-maroon-950">
                    {{ $students->total() }} shown
                    <span class="font-normal text-maroon-900/55">· {{ $totalCount }} total students</span>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('staff.students.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="search" name="q" value="{{ $search }}" placeholder="ID, name, or email"
                           style="width: 11.5rem;"
                           class="w-44 rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none ring-maroon-700 focus:ring-2">
                    <select name="program" onchange="this.form.submit()"
                            style="max-width: 14rem;"
                            class="w-56 max-w-[14rem] truncate rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none ring-maroon-700 focus:ring-2">
                        <option value="">All Courses / Programs</option>
                        @foreach ($programs as $prog)
                            <option value="{{ $prog->code }}" @selected($selectedProgram === $prog->code)>
                                {{ $prog->code }} — {{ $prog->name }}
                            </option>
                        @endforeach
                    </select>
                    <button type="submit" class="rounded-lg border border-maroon-900/15 bg-white px-3 py-2 text-sm font-medium text-maroon-800 hover:bg-cream-100">Filter</button>
                    @if ($search !== '' || $selectedProgram !== '')
                        <a href="{{ route('staff.students.index') }}" class="rounded-lg border border-maroon-900/15 bg-white px-3 py-2 text-sm font-medium text-maroon-700 hover:bg-cream-100">Reset</a>
                    @endif
                    <a href="{{ route('staff.students.export', request()->query()) }}" class="rounded-lg border border-maroon-900/15 bg-white px-3 py-2 text-sm font-medium text-maroon-800 hover:bg-cream-100">Export CSV</a>
                </form>
                <button type="button" onclick="openAddModal()"
                        class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-600">
                    + Add Student
                </button>
                @if (auth()->user()?->role->is(\App\Enums\UserRole::SasoOfficer))
                    <a href="{{ route('staff.loa.encode.create') }}"
                       class="rounded-lg bg-maroon-800 px-3 py-2 text-sm font-semibold text-cream-50 shadow-sm hover:bg-maroon-700">
                        + Encode Previous LOA
                    </a>
                @endif
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-cream-50 text-xs uppercase tracking-wider text-maroon-900/55">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Student ID</th>
                        <th class="px-5 py-3 font-semibold">Student Name</th>
                        <th class="px-5 py-3 font-semibold">Gender</th>
                        <th class="px-5 py-3 font-semibold">Program</th>
                        <th class="px-5 py-3 font-semibold">Email</th>
                        <th class="px-5 py-3 text-right font-semibold">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($students as $student)
                        <tr class="border-t border-maroon-900/10 hover:bg-cream-50/80">
                            <td class="px-5 py-3 font-mono font-medium text-maroon-950">{{ $student->student_id }}</td>
                            <td class="px-5 py-3 text-maroon-950 font-medium">
                                {{ \App\Support\PersonName::formatLastFirst($student->first_name, $student->middle_name, $student->last_name) }}
                            </td>
                            <td class="px-5 py-3 text-maroon-900/70">{{ $student->gender ?: '—' }}</td>
                            <td class="px-5 py-3 text-maroon-900/80 font-medium">{{ $student->program ?: '—' }}</td>
                            <td class="px-5 py-3 text-maroon-900/70 text-xs">{{ $student->email ?: '—' }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            data-id="{{ $student->id }}"
                                            data-update-url="{{ route('staff.students.update', $student) }}"
                                            data-student-id="{{ $student->student_id }}"
                                            data-first-name="{{ $student->first_name }}"
                                            data-middle-name="{{ $student->middle_name ?? '' }}"
                                            data-last-name="{{ $student->last_name }}"
                                            data-gender="{{ $student->gender ?? '' }}"
                                            data-program="{{ $student->program ?? '' }}"
                                            data-email="{{ $student->email ?? '' }}"
                                            onclick="openEditModalFromButton(this)"
                                            class="rounded-lg border border-maroon-900/15 bg-white px-2.5 py-1 text-xs font-semibold text-maroon-800 hover:bg-cream-100">
                                        Edit
                                    </button>
                                    <form method="POST" action="{{ route('staff.students.destroy', $student) }}" onsubmit="return confirm('Remove {{ $student->student_id }} from the official student list?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="rounded-lg border border-red-200 px-2.5 py-1 text-xs font-semibold text-red-700 hover:bg-red-50">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-sm text-maroon-900/55">
                                @if ($search !== '' || $selectedProgram !== '')
                                    No students matched your current search or course filter.
                                @else
                                    No students on the list yet. Upload an Excel/CSV file or click "+ Add Student" to start.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($students->hasPages())
            <div class="border-t border-maroon-900/10 px-5 py-3">{{ $students->links() }}</div>
        @endif
    </div>

    {{-- Manual Add / Edit Student Modal --}}
    @php
        $modalErrors = $errors->hasAny(['student_id', 'last_name', 'first_name', 'middle_name', 'gender', 'program', 'email']);
        $isOldEdit = filled(old('_editing_url'));
        $oldProgram = (string) old('program', '');
        $oldGender = (string) old('gender', '');
    @endphp
    <div id="add-student-modal" class="fixed inset-0 z-50 {{ $modalErrors ? '' : 'hidden' }} flex items-center justify-center bg-black/50 p-4">
        <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl">
            <div class="flex items-center justify-between border-b border-maroon-900/10 pb-3">
                <h3 id="modal-title" class="text-base font-bold text-maroon-950">
                    {{ $modalErrors && $isOldEdit ? 'Edit Student' : 'Add Student to Official List' }}
                </h3>
                <button type="button" onclick="closeModal()" class="text-maroon-900/50 hover:text-maroon-950 text-xl font-bold">&times;</button>
            </div>
            <form id="student-modal-form" method="POST"
                  action="{{ $modalErrors && $isOldEdit ? old('_editing_url') : route('staff.students.manual') }}"
                  class="mt-4 space-y-3">
                @csrf
                <input type="hidden" id="modal-method" name="_method" value="{{ $modalErrors && $isOldEdit ? 'PATCH' : 'POST' }}">
                <input type="hidden" id="modal-editing-url" name="_editing_url" value="{{ $modalErrors ? old('_editing_url', '') : '' }}">

                @if ($modalErrors)
                    <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
                        Please fix the highlighted error(s) below and try again.
                    </div>
                @endif

                <div>
                    <label class="block text-xs font-semibold uppercase text-maroon-900/70">Student ID / Number <span class="text-red-600">*</span></label>
                    <input type="text" id="modal-student-id" name="student_id" required placeholder="e.g. 2022-10842"
                           value="{{ $modalErrors ? old('student_id', '') : '' }}"
                           class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700 @error('student_id') border-red-400 bg-red-50 @enderror">
                    @error('student_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-maroon-900/70">Last Name <span class="text-red-600">*</span></label>
                        <input type="text" id="modal-last-name" name="last_name" required placeholder="e.g. Dela Cruz"
                               value="{{ $modalErrors ? old('last_name', '') : '' }}"
                               class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700 @error('last_name') border-red-400 bg-red-50 @enderror">
                        @error('last_name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-maroon-900/70">Given / First Name <span class="text-red-600">*</span></label>
                        <input type="text" id="modal-first-name" name="first_name" required placeholder="e.g. Juan"
                               value="{{ $modalErrors ? old('first_name', '') : '' }}"
                               class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700 @error('first_name') border-red-400 bg-red-50 @enderror">
                        @error('first_name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-maroon-900/70">Middle Name <span class="text-xs font-normal text-maroon-900/40">(optional)</span></label>
                        <input type="text" id="modal-middle-name" name="middle_name" placeholder="e.g. Reyes or R."
                               value="{{ $modalErrors ? old('middle_name', '') : '' }}"
                               class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700 @error('middle_name') border-red-400 bg-red-50 @enderror">
                        @error('middle_name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-maroon-900/70">Gender <span class="text-red-600">*</span></label>
                        <select id="modal-gender" name="gender" required
                                class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700 @error('gender') border-red-400 bg-red-50 @enderror">
                            <option value="">Select gender</option>
                            <option value="Male" @selected($modalErrors && strcasecmp($oldGender, 'Male') === 0)>Male</option>
                            <option value="Female" @selected($modalErrors && strcasecmp($oldGender, 'Female') === 0)>Female</option>
                        </select>
                        @error('gender') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-maroon-900/70">Program / Course <span class="text-red-600">*</span></label>
                        <select id="modal-program" name="program" required
                                class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700 @error('program') border-red-400 bg-red-50 @enderror">
                            <option value="">Select program / course</option>
                            @foreach ($programs as $prog)
                                <option value="{{ $prog->code }}" @selected($modalErrors && $oldProgram === $prog->code)>{{ $prog->code }} — {{ $prog->name }}</option>
                            @endforeach
                            @if ($modalErrors && $oldProgram !== '' && ! $programs->contains('code', $oldProgram))
                                <option value="{{ $oldProgram }}" data-custom-program="1" selected>{{ $oldProgram }}</option>
                            @endif
                        </select>
                        @error('program') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-maroon-900/70">Email <span class="text-xs font-normal text-maroon-900/40">(optional)</span></label>
                        <input type="email" id="modal-email" name="email" placeholder="e.g. personal or evsu email"
                               value="{{ $modalErrors ? old('email', '') : '' }}"
                               class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700 @error('email') border-red-400 bg-red-50 @enderror">
                        @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
                <p class="text-xs text-maroon-900/50">Fields marked <span class="text-red-600">*</span> are required. Duplicate Student IDs are not allowed.</p>
                <div class="mt-5 flex justify-end gap-2 border-t border-maroon-900/10 pt-4">
                    <button type="button" onclick="closeModal()"
                            class="rounded-lg border border-maroon-900/15 bg-white px-4 py-2 text-sm font-semibold text-maroon-700 hover:bg-cream-50">
                        Cancel
                    </button>
                    <button type="submit" id="modal-submit-btn"
                            class="rounded-lg bg-maroon-800 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-maroon-700">
                        {{ $modalErrors && $isOldEdit ? 'Update Student' : 'Save Student' }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const addStudentActionUrl = @json(route('staff.students.manual'));

        function clearCustomProgramOptions() {
            const progSelect = document.getElementById('modal-program');
            Array.from(progSelect.options).forEach(opt => {
                if (opt.dataset.customProgram === '1') {
                    opt.remove();
                }
            });
        }

        function openAddModal() {
            clearCustomProgramOptions();
            document.getElementById('student-modal-form').action = addStudentActionUrl;
            document.getElementById('modal-method').value = 'POST';
            document.getElementById('modal-editing-url').value = '';
            document.getElementById('modal-title').textContent = 'Add Student to Official List';
            document.getElementById('modal-student-id').value = '';
            document.getElementById('modal-last-name').value = '';
            document.getElementById('modal-first-name').value = '';
            document.getElementById('modal-middle-name').value = '';
            document.getElementById('modal-gender').value = '';
            document.getElementById('modal-program').value = '';
            document.getElementById('modal-email').value = '';
            document.getElementById('modal-submit-btn').textContent = 'Save Student';
            document.getElementById('add-student-modal').classList.remove('hidden');
        }

        function openEditModalFromButton(btn) {
            clearCustomProgramOptions();
            document.getElementById('student-modal-form').action = btn.dataset.updateUrl;
            document.getElementById('modal-method').value = 'PATCH';
            document.getElementById('modal-editing-url').value = btn.dataset.updateUrl;
            document.getElementById('modal-title').textContent = 'Edit Student: ' + btn.dataset.studentId;
            document.getElementById('modal-student-id').value = btn.dataset.studentId;
            document.getElementById('modal-last-name').value = btn.dataset.lastName;
            document.getElementById('modal-first-name').value = btn.dataset.firstName;
            document.getElementById('modal-middle-name').value = btn.dataset.middleName;

            // Set gender dropdown
            let genderSelect = document.getElementById('modal-gender');
            let targetGender = (btn.dataset.gender || '').trim();
            genderSelect.value = '';
            for (let opt of genderSelect.options) {
                if (opt.value && opt.value.toLowerCase() === targetGender.toLowerCase()) {
                    genderSelect.value = opt.value;
                    break;
                }
            }

            // Set program dropdown (auto-match code or name, or preserve custom legacy value)
            let progSelect = document.getElementById('modal-program');
            let targetProg = (btn.dataset.program || '').trim();
            progSelect.value = '';
            if (targetProg) {
                let found = false;
                for (let opt of progSelect.options) {
                    if (opt.value && opt.value.toLowerCase() === targetProg.toLowerCase()) {
                        progSelect.value = opt.value;
                        found = true;
                        break;
                    }
                }
                if (!found) {
                    for (let opt of progSelect.options) {
                        if (opt.text && opt.text.toLowerCase().includes(targetProg.toLowerCase())) {
                            progSelect.value = opt.value;
                            found = true;
                            break;
                        }
                    }
                }
                if (!found) {
                    let customOpt = new Option(targetProg, targetProg, true, true);
                    customOpt.dataset.customProgram = '1';
                    progSelect.add(customOpt);
                }
            }

            document.getElementById('modal-email').value = btn.dataset.email;
            document.getElementById('modal-submit-btn').textContent = 'Update Student';
            document.getElementById('add-student-modal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('add-student-modal').classList.add('hidden');
        }
    </script>
@endsection
