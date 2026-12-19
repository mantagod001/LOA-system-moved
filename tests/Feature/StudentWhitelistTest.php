<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\LoaAccessToken;
use App\Models\LoaRequest;
use App\Models\Program;
use App\Models\StudentWhitelist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentWhitelistTest extends TestCase
{
    use RefreshDatabase;

    public function test_saso_can_upload_csv_and_update_without_duplicates(): void
    {
        $this->seed();
        $saso = User::factory()->create([
            'role' => UserRole::SasoOfficer,
            'department_id' => null,
        ]);

        $this->actingAs($saso)
            ->get(route('staff.students.index'))
            ->assertOk()
            ->assertSeeText('Official Student Directory');

        $csv = implode("\n", [
            'student_id,first_name,middle_name,last_name,gender,program,email',
            '2021-0001,Juan,Dela,Cruz,male,BSIT,juan@evsu.edu.ph',
            '2021-0002,Maria,Perez,Santos,female,BEED,,',
            '',
            '2021-0003,,',
        ]);

        $this->actingAs($saso)
            ->post(route('staff.students.store'), [
                'csv' => $this->csvFile($csv),
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseCount('student_whitelist', 2);
        $this->assertDatabaseHas('student_whitelist', [
            'student_id'  => '2021-0001',
            'first_name'  => 'Juan',
            'middle_name' => 'Dela',
            'last_name'   => 'Cruz',
            'gender'      => 'male',
            'program'     => 'BSIT',
            'email'       => 'juan@evsu.edu.ph',
        ]);

        $update = implode("\n", [
            'id,fname,mname,lname,gender,program',
            '20210001,Juan,Dela,Cruz,male,BSIT',
            '2021-0002,Maria,Perez,Santos,female,BEED',
        ]);

        $this->actingAs($saso)
            ->post(route('staff.students.store'), [
                'csv' => $this->csvFile($update, 'round2.csv'),
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('student_whitelist', 2);
        $juan = StudentWhitelist::query()->where('student_id', '2021-0001')->first();
        $this->assertSame('juan@evsu.edu.ph', $juan->email);
        $this->assertSame('BSIT', $juan->program);
    }

    public function test_saso_upload_prevents_duplicate_identities_and_conflicting_student_id_overwrites(): void
    {
        $this->seed();
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        StudentWhitelist::query()->create([
            'student_id'  => '2024-1001',
            'first_name'  => 'Juan',
            'middle_name' => 'R.',
            'last_name'   => 'Dela Cruz',
            'gender'      => 'Male',
            'program'     => 'BSIT',
            'email'       => 'juan.orig@evsu.edu.ph',
        ]);

        StudentWhitelist::query()->create([
            'student_id'  => '2024-1005',
            'first_name'  => 'Ana',
            'middle_name' => 'G.',
            'last_name'   => 'Lopez',
            'gender'      => 'Female',
            'program'     => 'BSIT',
            'email'       => 'ana.orig@evsu.edu.ph',
        ]);

        // CSV includes:
        // 1. Different student_id with the same name -> ALLOWED (different person!)
        // 2. Existing student_id + same name (2024-1001, Juan) -> SKIPPED (cannot re-add or overwrite)
        // 3. Conflicting person (Maria Santos) reusing 2024-1005 -> SKIPPED (cannot overwrite Ana)
        // 4. Valid new student (Pedro Reyes, 2024-1003) -> ADDED
        // 5. Duplicate row in same CSV by ID (2024-1003) -> SKIPPED
        $csv = implode("\n", [
            'student_id,first_name,middle_name,last_name,gender,program,email',
            '2024-1002,Juan,r,Dela Cruz,Male,BSIT,juan.namesake@evsu.edu.ph',
            '2024-1001,Juan,R.,Dela Cruz,Male,BSIT,juan.new@evsu.edu.ph',
            '2024-1005,Maria,Perez,Santos,Female,BSIT,maria@evsu.edu.ph',
            '2024-1003,Pedro,Alvarez,Reyes,Male,BSIT,pedro@evsu.edu.ph',
            '2024-1003,Pedro,Alvarez,Reyes,Male,BSIT,pedro2@evsu.edu.ph',
        ]);

        $this->actingAs($saso)
            ->post(route('staff.students.preview'), ['csv' => $this->csvFile($csv, 'dups.csv')])
            ->assertRedirect(route('staff.students.preview.show'));

        $this->actingAs($saso)
            ->get(route('staff.students.preview.show'))
            ->assertOk()
            ->assertSeeText('Already in official list (2024-1001 — existing record kept)')
            ->assertSeeText('Student ID 2024-1005 already belongs to Lopez, Ana G.')
            ->assertSeeText('Duplicate Student ID in file (2024-1003)')
            ->assertSeeText('Will add this student');

        $token = session('student_list_preview')['token'];
        $this->actingAs($saso)
            ->post(route('staff.students.store'), ['preview_token' => $token])
            ->assertRedirect(route('staff.students.index'))
            ->assertSessionHas('status', 'Upload complete: 2 added, 0 updated, 3 skipped. Existing students were kept.');

        $this->assertDatabaseCount('student_whitelist', 4);
        $this->assertSame('juan.orig@evsu.edu.ph', StudentWhitelist::findByStudentId('2024-1001')?->email);
        $this->assertSame('Ana', StudentWhitelist::findByStudentId('2024-1005')?->first_name);
        $this->assertNotNull(StudentWhitelist::findByStudentId('2024-1002'));
        $this->assertNotNull(StudentWhitelist::findByStudentId('2024-1003'));
    }

    public function test_saso_can_upload_csv_with_unspaced_headers_and_banner_rows(): void
    {
        $this->seed();
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $csv = implode("\n", [
            'EASTERN VISAYAS STATE UNIVERSITY - ORMOC CAMPUS',
            'Official Student Master List 2026',
            '',
            'STUDENTID,LASTNAME,FIRSTNAME,MIDDLENAME,GENDER,PROGRAM',
            '2024-8888,Dela Cruz,Maria,Santos,Female,BSIT',
        ]);

        $this->actingAs($saso)
            ->post(route('staff.students.store'), [
                'csv' => $this->csvFile($csv, 'banner_and_unspaced.csv'),
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('student_whitelist', [
            'student_id' => '2024-8888',
            'last_name'  => 'Dela Cruz',
            'first_name' => 'Maria',
            'gender'     => 'Female',
            'program'    => 'BSIT',
        ]);
    }

    public function test_saso_can_add_student_manually(): void
    {
        $this->seed();
        $saso = User::factory()->create([
            'role' => UserRole::SasoOfficer,
            'department_id' => null,
        ]);

        $this->actingAs($saso)
            ->post(route('staff.students.manual'), [
                'student_id'  => '2023-11223',
                'first_name'  => 'Pedro',
                'middle_name' => 'Alvarez',
                'last_name'   => 'Gomez',
                'gender'      => 'male',
                'program'     => 'BSIT',
                'email'       => 'pedro.gomez@gmail.com',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('student_whitelist', [
            'student_id' => '2023-11223',
            'first_name' => 'Pedro',
            'last_name'  => 'Gomez',
            'gender'     => 'Male',
            'program'    => 'BSIT',
        ]);
    }

    public function test_saso_manual_entry_normalizes_student_id_and_prevents_duplicates(): void
    {
        $this->seed();
        $saso = User::factory()->create([
            'role' => UserRole::SasoOfficer,
            'department_id' => null,
        ]);

        // Add with unhyphenated ID -> normalizes to 2023-99881
        $this->actingAs($saso)->post(route('staff.students.manual'), [
            'student_id'  => '202399881',
            'first_name'  => 'Carlos',
            'last_name'   => 'Mendoza',
            'gender'      => 'Male',
            'program'     => 'BSIT',
        ])->assertRedirect();

        $this->assertEquals(1, StudentWhitelist::where('student_id', '2023-99881')->count());
        $this->assertEquals(0, StudentWhitelist::where('student_id', '202399881')->count());

        // Re-adding same student via Add rejects duplicate Student ID
        $this->actingAs($saso)->post(route('staff.students.manual'), [
            'student_id'  => '2023-99881',
            'first_name'  => 'Carlos',
            'last_name'   => 'Mendoza',
            'gender'      => 'Male',
            'program'     => 'BSIT',
        ])->assertSessionHasErrors('student_id');

        // Another student with the same name but a DIFFERENT Student ID is allowed
        $this->actingAs($saso)->post(route('staff.students.manual'), [
            'student_id'  => '2023-99882',
            'first_name'  => 'Carlos',
            'last_name'   => 'Mendoza',
            'gender'      => 'Male',
            'program'     => 'BSIT',
        ])->assertRedirect();

        $this->assertEquals(2, StudentWhitelist::count());

        // Editing via PATCH updates the record in place (including changing student_id without leaving a duplicate)
        $carlos = StudentWhitelist::where('student_id', '2023-99881')->firstOrFail();

        $this->actingAs($saso)->patch(route('staff.students.update', $carlos), [
            'student_id'  => '2023-99889',
            'first_name'  => 'Carlos Updated',
            'last_name'   => 'Mendoza',
            'gender'      => 'Male',
            'program'     => 'BSIT',
        ])->assertRedirect();

        $this->assertEquals(0, StudentWhitelist::where('student_id', '2023-99881')->count());
        $this->assertEquals(1, StudentWhitelist::where('student_id', '2023-99889')->count());
        $this->assertEquals('Carlos Updated', $carlos->fresh()->first_name);
    }

    public function test_saso_manual_add_and_edit_require_primary_fields_and_filter_by_name_and_course(): void
    {
        $this->seed();
        $saso = User::factory()->create([
            'role' => UserRole::SasoOfficer,
            'department_id' => null,
        ]);

        // Missing gender and program are rejected
        $this->actingAs($saso)->post(route('staff.students.manual'), [
            'student_id' => '2024-11001',
            'first_name' => 'Ana',
            'last_name'  => 'Reyes',
        ])->assertSessionHasErrors(['gender', 'program']);

        // Invalid student ID format is rejected
        $this->actingAs($saso)->post(route('staff.students.manual'), [
            'student_id' => '1234',
            'first_name' => 'Ana',
            'last_name'  => 'Reyes',
            'gender'     => 'Female',
            'program'    => 'BSIT',
        ])->assertSessionHasErrors('student_id');

        $this->assertDatabaseCount('student_whitelist', 0);

        // Add two students in different programs
        $ana = StudentWhitelist::create([
            'student_id'  => '2024-11001',
            'first_name'  => 'Ana',
            'middle_name' => 'Santos',
            'last_name'   => 'Dela Cruz',
            'gender'      => 'Female',
            'program'     => 'BSIT',
        ]);
        StudentWhitelist::create([
            'student_id'  => '2024-11002',
            'first_name'  => 'Mark',
            'middle_name' => 'Lee',
            'last_name'   => 'Villanueva',
            'gender'      => 'Male',
            'program'     => 'BEED',
        ]);

        // Editing Ana to Mark's student_id is rejected cleanly without overwriting Mark
        $this->actingAs($saso)->patch(route('staff.students.update', $ana), [
            'student_id' => '2024-11002',
            'first_name' => 'Ana',
            'last_name'  => 'Dela Cruz',
            'gender'     => 'Female',
            'program'    => 'BSIT',
        ])->assertSessionHasErrors('student_id');

        // Clear flashed validation errors from the rejected PATCH before testing GET filters
        session()->forget('errors');

        // Multi-word full name search ("Dela Cruz, Ana" and "Ana Santos Dela Cruz") works
        $this->actingAs($saso)
            ->get(route('staff.students.index', ['q' => 'Dela Cruz, Ana']))
            ->assertOk()
            ->assertSeeText('2024-11001')
            ->assertDontSeeText('2024-11002');

        $this->actingAs($saso)
            ->get(route('staff.students.index', ['q' => 'Santos']))
            ->assertOk()
            ->assertSeeText('2024-11001')
            ->assertDontSeeText('2024-11002');

        // Filter by Course/Program dropdown
        $this->actingAs($saso)
            ->get(route('staff.students.index', ['program' => 'BEED']))
            ->assertOk()
            ->assertSeeText('2024-11002')
            ->assertDontSeeText('2024-11001');
    }

    public function test_student_otp_verification_auto_updates_empty_whitelist_email(): void
    {
        $this->seed();

        $student = StudentWhitelist::create([
            'student_id' => '2024-5555',
            'first_name' => 'Carla',
            'last_name'  => 'Mendoza',
            'email'      => null,
        ]);

        [$tokenRecord, $plainToken, $plainOtp] = LoaAccessToken::issueForEmail('carla.mendoza@gmail.com', [
            'student_id'  => '2024-5555',
            'first_name'  => 'Carla',
            'last_name'   => 'Mendoza',
        ]);

        $this->post(route('student.identity.verify.store', ['token' => $plainToken]), [
            'otp' => $plainOtp,
        ])->assertRedirect();

        $student->refresh();
        $this->assertSame('carla.mendoza@gmail.com', $student->email);
    }

    public function test_saso_can_upload_xlsx(): void
    {
        $this->seed();
        $saso = User::factory()->create([
            'role' => UserRole::SasoOfficer,
            'department_id' => null,
        ]);

        $this->actingAs($saso)
            ->post(route('staff.students.store'), [
                'csv' => $this->xlsxFile(),
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('student_whitelist', [
            'student_id'  => '2021-0001',
            'first_name'  => 'Juan',
            'middle_name' => 'Dela',
            'last_name'   => 'Cruz',
            'email'       => 'juan@evsu.edu.ph',
        ]);
    }

    public function test_registrar_and_department_head_cannot_manage_student_list(): void
    {
        $this->seed();
        $dcs = Department::query()->where('code', 'DCS')->firstOrFail();

        $registrar = User::factory()->create([
            'role' => UserRole::Registrar,
            'department_id' => null,
        ]);
        $this->actingAs($registrar)->get(route('staff.students.index'))->assertForbidden();

        $dh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $dcs->id,
        ]);
        $this->actingAs($dh)->get(route('staff.students.index'))->assertForbidden();
    }

    public function test_lookup_returns_student_or_not_found(): void
    {
        $this->seed();
        StudentWhitelist::query()->create([
            'student_id'  => '2021-0001',
            'first_name'  => 'Juan',
            'middle_name' => 'Dela',
            'last_name'   => 'Cruz',
        ]);

        $this->getJson('/api/students/lookup/2021-0001')
            ->assertOk()
            ->assertJson([
                'found' => true,
                'student_id' => '2021-0001',
                'name' => 'Juan Dela Cruz',
            ]);

        $this->getJson('/api/students/lookup/2021-9999')
            ->assertNotFound()
            ->assertJson(['found' => false]);
    }

    public function test_form_prefills_id_and_name_from_whitelist(): void
    {
        Mail::fake();
        Storage::fake('local');
        $this->seed();

        $department = Department::query()->where('code', 'DCS')->firstOrFail();
        $program = Program::query()->where('code', 'BSIT')->firstOrFail();

        StudentWhitelist::query()->create([
            'student_id'  => '2021-0001',
            'first_name'  => 'Juan',
            'middle_name' => 'Dela',
            'last_name'   => 'Cruz',
            'program'     => 'BSIT',
            'email'       => 'juan@evsu.edu.ph',
        ]);

        $token = $this->issueFormToken('juan@gmail.com', '2021-0001');
        $this->get(route('student.form.show', $token))
            ->assertOk()
            ->assertSee('2021-0001')
            ->assertSee('Juan')
            ->assertSee('Cruz')
            ->assertSee('Filled from the official student list');

        $this->post(route('student.form.store', $token), $this->formPayload($department->id, $program->id, [
            'student_id' => '2021-0001',
            'first_name' => 'Wrong',
            'last_name'  => 'Name',
        ]))->assertRedirect(route('student.form.submitted', $token));

        $this->assertDatabaseHas('loa_requests', [
            'email'      => 'juan@gmail.com',
            'student_id' => '2021-0001',
            'first_name' => 'Juan',
            'last_name'  => 'Cruz',
            'status'     => 'submitted',
        ]);

        $token2 = $this->issueFormToken('ana@gmail.com', '2021-8888');
        $this->get(route('student.form.show', $token2))
            ->assertRedirect(route('student.identity'))
            ->assertSessionHasErrors('student_id');

        $this->post(route('student.form.store', $token2), $this->formPayload($department->id, $program->id, [
            'student_id' => '2021-8888',
            'first_name' => 'Ana',
            'last_name'  => 'Reyes',
        ]))->assertRedirect(route('student.identity'));

        $this->assertDatabaseMissing('loa_requests', [
            'student_id' => '2021-8888',
        ]);
    }

    public function test_form_keeps_middle_name_editable_when_whitelist_middle_name_is_empty(): void
    {
        Mail::fake();
        Storage::fake('local');
        $this->seed();

        $department = Department::query()->where('code', 'DCS')->firstOrFail();
        $program = Program::query()->where('code', 'BSIT')->firstOrFail();

        StudentWhitelist::query()->create([
            'student_id'  => '2024-7777',
            'first_name'  => 'Luffy',
            'middle_name' => '',
            'last_name'   => 'Monkey',
            'gender'      => 'Male',
            'program'     => 'BSIT',
            'email'       => 'luffy@evsu.edu.ph',
        ]);

        $token = $this->issueFormToken('luffy@evsu.edu.ph', '2024-7777');
        $html = $this->get(route('student.form.show', $token))
            ->assertOk()
            ->getContent();

        // student_id, first_name, and last_name remain readonly; middle_name is editable
        $this->assertMatchesRegularExpression('/<input[^>]*id="student_id"[^>]*readonly/s', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*id="first_name"[^>]*readonly/s', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*id="last_name"[^>]*readonly/s', $html);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*id="middle_name"[^>]*readonly/s', $html);

        // Student enters middle name "d" (normalized to "D.") even if trying to spoof first/last name
        $this->post(route('student.form.store', $token), $this->formPayload($department->id, $program->id, [
            'student_id'  => '2024-7777',
            'first_name'  => 'Fake',
            'middle_name' => 'd',
            'last_name'   => 'Spoof',
        ]))->assertRedirect(route('student.form.submitted', $token));

        $this->assertDatabaseHas('loa_requests', [
            'student_id'  => '2024-7777',
            'first_name'  => 'Luffy',
            'middle_name' => 'D.',
            'last_name'   => 'Monkey',
            'full_name'   => 'Luffy D. Monkey',
            'status'      => 'submitted',
        ]);
    }

    public function test_unlisted_student_record_does_not_proceed_to_email_step(): void
    {
        Mail::fake();
        $this->seed();

        $this->post(route('student.identity.store'), [
            'student_id' => '2021-9999',
            'first_name' => 'Missing',
            'last_name'  => 'Student',
        ])->assertSessionHasErrors('student_id');

        Mail::assertNothingSent();
    }

    public function test_saso_can_filter_export_preview_and_delete_a_row(): void
    {
        $this->seed();
        Storage::fake('local');

        $saso = User::factory()->create([
            'role' => UserRole::SasoOfficer,
            'department_id' => null,
        ]);

        StudentWhitelist::query()->create([
            'student_id'  => '2021-0001',
            'first_name'  => 'Juan',
            'middle_name' => 'Dela',
            'last_name'   => 'Cruz',
            'email'       => 'juan@evsu.edu.ph',
        ]);
        StudentWhitelist::query()->create([
            'student_id'  => '2021-0002',
            'first_name'  => 'Maria',
            'middle_name' => 'Perez',
            'last_name'   => 'Santos',
            'email'       => null,
        ]);

        $this->actingAs($saso)
            ->get(route('staff.students.index', ['q' => 'Maria']))
            ->assertOk()
            ->assertSee('2021-0002')
            ->assertDontSee('juan@evsu.edu.ph');

        $export = $this->actingAs($saso)
            ->get(route('staff.students.export', ['q' => 'Juan']));
        $export->assertOk();
        $csvOut = $export->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvOut);
        $this->assertStringContainsString('juan@evsu.edu.ph', $csvOut);
        $this->assertStringNotContainsString('2021-0002', $csvOut);

        $csv = implode("\n", [
            'student_id,first_name,middle_name,last_name,email',
            '2021-0003,Ana,Reyes,Lopez,ana@evsu.edu.ph',
        ]);

        $this->actingAs($saso)
            ->post(route('staff.students.preview'), ['csv' => $this->csvFile($csv)])
            ->assertRedirect(route('staff.students.preview.show'));

        $this->actingAs($saso)
            ->get(route('staff.students.preview.show'))
            ->assertOk()
            ->assertSee('Will add this student')
            ->assertSee('2021-0003');

        $token = session('student_list_preview')['token'];

        $this->actingAs($saso)
            ->post(route('staff.students.store'), ['preview_token' => $token])
            ->assertRedirect(route('staff.students.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('student_whitelist', [
            'student_id' => '2021-0003',
            'email'      => 'ana@evsu.edu.ph',
        ]);

        $juan = StudentWhitelist::query()->where('student_id', '2021-0001')->firstOrFail();
        $this->actingAs($saso)
            ->delete(route('staff.students.destroy', $juan))
            ->assertRedirect();
        $this->assertDatabaseMissing('student_whitelist', ['student_id' => '2021-0001']);

        $maria = StudentWhitelist::query()->where('student_id', '2021-0002')->firstOrFail();
        $head = User::factory()->create(['role' => UserRole::DepartmentHead]);
        $this->actingAs($head)
            ->delete(route('staff.students.destroy', $maria))
            ->assertForbidden();
    }

    public function test_saso_upload_supports_enye_special_chars_windows1252_csv_and_xlsx_quirks(): void
    {
        $this->seed();
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        // 1. Excel-style Windows-1252 semicolon CSV with Ñ/ñ and no middle_name column
        $utf8Csv = "Student ID;First Name;Last Name;Program\n2021-7001;José;Peña-Muñoz;BSIT\n";
        $win1252Csv = mb_convert_encoding($utf8Csv, 'Windows-1252', 'UTF-8');

        $this->actingAs($saso)
            ->post(route('staff.students.store'), [
                'csv' => $this->csvFile($win1252Csv, 'excel_win1252.csv'),
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('student_whitelist', [
            'student_id' => '2021-7001',
            'first_name' => 'José',
            'last_name'  => 'Peña-Muñoz',
            'program'    => 'BSIT',
        ]);

        // Case-insensitive identity match handles Ñ / ñ
        $this->assertNotNull(StudentWhitelist::matchStudentRecord('2021-7001', 'JOSÉ', 'PEÑA-MUÑOZ'));

        // 2. XLSX with sheet2.xml target via workbook.xml.rels, missing cell r= refs, sharedStrings with <rPh>, and Ñ/ñ
        $this->actingAs($saso)
            ->post(route('staff.students.store'), [
                'csv' => $this->xlsxCustomSheetFile(),
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('student_whitelist', [
            'student_id' => '2021-7002',
            'first_name' => "Ma. Niña",
            'last_name'  => "O'Brien-Cañete",
            'program'    => 'BSED',
        ]);

        // 3. Binary .xls gets a clear validation error instead of a 500 exception
        $binaryXls = UploadedFile::fake()->createWithContent('legacy.xls', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1fake");
        $this->actingAs($saso)
            ->from(route('staff.students.index'))
            ->post(route('staff.students.preview'), ['csv' => $binaryXls])
            ->assertSessionHasErrors('csv');
    }

    public function test_uploaded_non_bsit_programs_resolve_and_prefill_department_and_program(): void
    {
        Mail::fake();
        $this->seed();
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $csv = implode("\n", [
            'student_id,first_name,last_name,program',
            '2021-8001,Elena,Ramos,Bachelor of Secondary Education major in Mathematics',
            '2021-8002,Marco,Santos,BIT Electronics 2nd Year',
            '2021-8003,Carla,Diaz,BSED Science',
            '2021-8004,Antoñita,Carmiña,Bachloer of Scient in Elementary Education',
            '2021-8005,Sanji,Vinsmoke,Bachelor of Science in Hopsitality Management',
            '2021-8006,Zoro,Roronoa,Bachelor of Scient in Industrial Technology',
        ]);

        $this->actingAs($saso)
            ->post(route('staff.students.store'), ['csv' => $this->csvFile($csv, 'multi-programs.csv')])
            ->assertRedirect()
            ->assertSessionHas('status');

        $bsedMath = Program::query()->where('code', 'BSED-MATH')->firstOrFail();
        $bitEt    = Program::query()->where('code', 'BIT-ET')->firstOrFail();
        $bsedSci  = Program::query()->where('code', 'BSED-SCI')->firstOrFail();
        $beed     = Program::query()->where('code', 'BEED')->firstOrFail();
        $bshm     = Program::query()->where('code', 'BSHM')->firstOrFail();
        $dit      = Department::query()->where('code', 'DIT')->firstOrFail();

        $this->getJson('/api/students/lookup/2021-8001')
            ->assertOk()
            ->assertJson([
                'found'         => true,
                'department_id' => $bsedMath->department_id,
                'program_id'    => $bsedMath->id,
            ]);

        $this->getJson('/api/students/lookup/2021-8002')
            ->assertOk()
            ->assertJson([
                'found'         => true,
                'department_id' => $bitEt->department_id,
                'program_id'    => $bitEt->id,
                'year_level'    => 'BIT-ET-2nd',
            ]);

        $this->getJson('/api/students/lookup/2021-8003')
            ->assertOk()
            ->assertJson([
                'found'         => true,
                'department_id' => $bsedSci->department_id,
                'program_id'    => $bsedSci->id,
            ]);

        $this->getJson('/api/students/lookup/2021-8004')
            ->assertOk()
            ->assertJson([
                'found'         => true,
                'department_id' => $beed->department_id,
                'program_id'    => $beed->id,
            ]);

        $this->getJson('/api/students/lookup/2021-8005')
            ->assertOk()
            ->assertJson([
                'found'         => true,
                'department_id' => $bshm->department_id,
                'program_id'    => $bshm->id,
            ]);

        $this->getJson('/api/students/lookup/2021-8006')
            ->assertOk()
            ->assertJson([
                'found'         => true,
                'department_id' => $dit->id,
                'program_id'    => null,
            ]);

        $token = $this->issueFormToken('elena@evsu.edu.ph', '2021-8001');
        $this->get(route('student.form.show', $token))
            ->assertOk()
            ->assertSee('value="'.$bsedMath->department_id.'" selected', false)
            ->assertSee('data-selected-program="'.$bsedMath->id.'"', false);

        $token2 = $this->issueFormToken('antonita@evsu.edu.ph', '2021-8004');
        $this->get(route('student.form.show', $token2))
            ->assertOk()
            ->assertSee('value="'.$beed->department_id.'" selected', false)
            ->assertSee('data-selected-program="'.$beed->id.'"', false);

        $token3 = $this->issueFormToken('zoro@evsu.edu.ph', '2021-8006');
        $this->get(route('student.form.show', $token3))
            ->assertOk()
            ->assertSee('value="'.$dit->id.'" selected', false);
    }

    private function csvFile(string $contents, string $name = 'students.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    private function xlsxFile(): UploadedFile
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'students-'.uniqid().'.xlsx';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets>
</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
</Relationships>');
        $cell = fn (string $ref, string $text) => '<c r="'.$ref.'" t="inlineStr"><is><t>'.$text.'</t></is></c>';
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>
<row r="1">'.$cell('A1', 'student_id').$cell('B1', 'first_name').$cell('C1', 'middle_name').$cell('D1', 'last_name').$cell('E1', 'email').'</row>
<row r="2">'.$cell('A2', '2021-0001').$cell('B2', 'Juan').$cell('C2', 'Dela').$cell('D2', 'Cruz').$cell('E2', 'juan@evsu.edu.ph').'</row>
</sheetData></worksheet>');
        $zip->close();

        return new UploadedFile($path, 'students.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function xlsxCustomSheetFile(): UploadedFile
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'students-custom-'.uniqid().'.xlsx';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
</Types>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets><sheet name="Students" sheetId="2" r:id="rId9"/></sheets>
</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId9" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>
</Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?>
<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<si><t>Ma. Niña</t><rPh sb="0" eb="2"><t>ignored</t></rPh></si>
<si><t>O&#39;Brien-Cañete</t></si>
</sst>');
        $zip->addFromString('xl/worksheets/sheet2.xml', '<?xml version="1.0" encoding="UTF-8"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>
<row r="1"><c t="inlineStr"><is><t>Student ID</t></is></c><c t="inlineStr"><is><t>First Name</t></is></c><c t="inlineStr"><is><t>Last Name</t></is></c><c t="inlineStr"><is><t>Program</t></is></c></row>
<row r="2"><c t="inlineStr"><is><t>2021-7002</t></is></c><c t="s"><v>0</v></c><c t="s"><v>1</v></c><c t="inlineStr"><is><t>BSED</t></is></c></row>
</sheetData></worksheet>');
        $zip->close();

        return new UploadedFile($path, 'students-custom.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function issueFormToken(string $email = 'juan@evsu.edu.ph', string $studentId = '2021-0001'): string
    {
        [$record, $plain] = LoaAccessToken::issueForEmail($email, [
            'student_id'  => $studentId,
            'first_name'  => 'Juan',
            'last_name'   => 'Cruz',
        ]);
        $record->update(['otp_verified' => true]);

        return $plain;
    }

    /** @param  array<string, mixed>  $overrides */
    private function formPayload(int $departmentId, int $programId, array $overrides = []): array
    {
        return array_merge([
            'student_id'          => '2021-0001',
            'first_name'          => 'Juan',
            'middle_name'         => 'Dela',
            'last_name'           => 'Cruz',
            'department_id'       => $departmentId,
            'program_id'          => $programId,
            'year_level'          => 'BSIT-1st',
            'academic_year'       => '2026-2027',
            'semester'            => 'first',
            'start_date'          => '2026-10-01',
            'return_date'         => '2027-03-01',
            'reason'              => 'Medical treatment requiring extended recovery.',
            'parent_first_name'   => 'Maria',
            'parent_middle_name'  => '',
            'parent_last_name'    => 'Dela Cruz',
            'parent_relationship' => 'mother',
            'parent_phone'        => '917-123-4567',
            'consent'             => '1',
            'attachment_categories' => ['medical', 'valid_id'],
            'attachments'         => [
                UploadedFile::fake()->create('medical.pdf', 120, 'application/pdf'),
                UploadedFile::fake()->image('id.jpg'),
            ],
        ], $overrides);
    }
}
