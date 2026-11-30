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
            'gender'     => 'male',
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

        // Add with dashes
        $this->actingAs($saso)->post(route('staff.students.manual'), [
            'student_id'  => '2023-99881',
            'first_name'  => 'Carlos',
            'last_name'   => 'Mendoza',
            'program'     => 'BSIT',
        ])->assertRedirect();

        $this->assertEquals(1, StudentWhitelist::where('student_id', '2023-99881')->count());

        // Add same student with unhyphenated ID: updates in place, does not create duplicate
        $this->actingAs($saso)->post(route('staff.students.manual'), [
            'student_id'  => '202399881',
            'first_name'  => 'Carlos Updated',
            'last_name'   => 'Mendoza',
            'program'     => 'BSIT',
        ])->assertRedirect();

        $this->assertEquals(1, StudentWhitelist::where('student_id', '2023-99881')->count());
        $this->assertEquals(0, StudentWhitelist::where('student_id', '202399881')->count());
        $this->assertEquals('Carlos Updated', StudentWhitelist::where('student_id', '2023-99881')->value('first_name'));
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
        $this->assertStringContainsString('juan@evsu.edu.ph', $export->streamedContent());
        $this->assertStringNotContainsString('2021-0002', $export->streamedContent());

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
            'attachment_categories' => ['medical', 'valid_id'],
            'attachments'         => [
                UploadedFile::fake()->create('medical.pdf', 120, 'application/pdf'),
                UploadedFile::fake()->image('id.jpg'),
            ],
        ], $overrides);
    }
}
