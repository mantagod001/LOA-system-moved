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
                <form method="GET" action="{{ route('staff.students.index') }}" class="flex flex-wrap gap-2">
                    <input type="search" name="q" value="{{ $search }}" placeholder="ID, name, or program"
                           class="rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none ring-maroon-700 focus:ring-2">
                    <button type="submit" class="rounded-lg border border-maroon-900/15 bg-white px-3 py-2 text-sm font-medium text-maroon-800 hover:bg-cream-100">Filter</button>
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
                                {{ $student->last_name }}, {{ $student->first_name }} {{ $student->middle_name }}
                            </td>
                            <td class="px-5 py-3 text-maroon-900/70">{{ $student->gender ?: '—' }}</td>
                            <td class="px-5 py-3 text-maroon-900/80 font-medium">{{ $student->program ?: '—' }}</td>
                            <td class="px-5 py-3 text-maroon-900/70 text-xs">{{ $student->email ?: '—' }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button"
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
                            <td colspan="6" class="px-5 py-12 text-center text-sm text-maroon-900/55">No students on the list yet. Upload an Excel/CSV file or click "+ Add Student" to start.</td>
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
    <div id="add-student-modal" class="fixed inset-0 z-50 hidden flex items-center justify-center bg-black/50 p-4">
        <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl">
            <div class="flex items-center justify-between border-b border-maroon-900/10 pb-3">
                <h3 id="modal-title" class="text-base font-bold text-maroon-950">Add Student to Official List</h3>
                <button type="button" onclick="closeModal()" class="text-maroon-900/50 hover:text-maroon-950 text-xl font-bold">&times;</button>
            </div>
            <form method="POST" action="{{ route('staff.students.manual') }}" class="mt-4 space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-semibold uppercase text-maroon-900/70">Student ID / Number <span class="text-red-600">*</span></label>
                    <input type="text" id="modal-student-id" name="student_id" required placeholder="e.g. 2022-10842"
                           class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-maroon-900/70">Last Name <span class="text-red-600">*</span></label>
                        <input type="text" id="modal-last-name" name="last_name" required placeholder="e.g. Dela Cruz"
                               class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-maroon-900/70">Given / First Name <span class="text-red-600">*</span></label>
                        <input type="text" id="modal-first-name" name="first_name" required placeholder="e.g. Juan"
                               class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-maroon-900/70">Middle Name <span class="text-xs font-normal text-maroon-900/40">(optional)</span></label>
                        <input type="text" id="modal-middle-name" name="middle_name" placeholder="e.g. Reyes"
                               class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-maroon-900/70">Gender <span class="text-xs font-normal text-maroon-900/40">(optional)</span></label>
                        <select id="modal-gender" name="gender" class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700">
                            <option value="">Select gender</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-maroon-900/70">Program / Course <span class="text-xs font-normal text-maroon-900/40">(optional)</span></label>
                        <select id="modal-program" name="program" class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700">
                            <option value="">Select program / course</option>
                            @foreach ($programs as $prog)
                                <option value="{{ $prog->code }}">{{ $prog->code }} — {{ $prog->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-maroon-900/70">Email <span class="text-xs font-normal text-maroon-900/40">(optional)</span></label>
                        <input type="email" id="modal-email" name="email" placeholder="e.g. personal or evsu email"
                               class="mt-1 w-full rounded-lg border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700">
                    </div>
                </div>
                <p class="text-xs text-maroon-900/50">Note: Saving with an existing Student ID will update that student's record.</p>
                <div class="mt-5 flex justify-end gap-2 border-t border-maroon-900/10 pt-4">
                    <button type="button" onclick="closeModal()"
                            class="rounded-lg border border-maroon-900/15 bg-white px-4 py-2 text-sm font-semibold text-maroon-700 hover:bg-cream-50">
                        Cancel
                    </button>
                    <button type="submit" id="modal-submit-btn"
                            class="rounded-lg bg-maroon-800 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-maroon-700">
                        Save Student
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openAddModal() {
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

            // Set program dropdown (auto-match code or name, or preserve custom)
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
