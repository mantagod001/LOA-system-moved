<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\LoaAccessToken;
use App\Models\LoaRequest;
use App\Models\Program;
use App\Models\StudentWhitelist;
use App\Models\User;
use App\Support\PersonName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MiddleNameNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_person_name_normalizes_single_letter_initials_and_preserves_full_middle_names(): void
    {
        $this->assertSame('M.', PersonName::normalizeMiddle('m'));
        $this->assertSame('M.', PersonName::normalizeMiddle(' M '));
        $this->assertSame('M.', PersonName::normalizeMiddle('m.'));
        $this->assertSame('Santos', PersonName::normalizeMiddle('  Santos  '));
        $this->assertSame('De La Cruz', PersonName::normalizeMiddle('De   La   Cruz'));
        $this->assertNull(PersonName::normalizeMiddle(''));
        $this->assertNull(PersonName::normalizeMiddle('.'));
        $this->assertNull(PersonName::normalizeMiddle('-'));

        $this->assertSame('Juan M. Dela Cruz', PersonName::compose('Juan', 'm', 'Dela Cruz'));
        $this->assertSame('Juan S. Dela Cruz', PersonName::composeWithInitial('Juan', 'Santos', 'Dela Cruz'));
        $this->assertSame('Juan D. Dela Cruz', PersonName::composeWithInitial('Juan', 'De La Cruz', 'Dela Cruz'));
        $this->assertSame('Dela Cruz, Juan M.', PersonName::formatLastFirst('Juan', 'm', 'Dela Cruz'));
        $this->assertSame('Dela Cruz, Juan', PersonName::formatLastFirst('Juan', '', 'Dela Cruz'));
    }

    public function test_pdf_generators_use_single_letter_middle_initial_to_prevent_overlap(): void
    {
        $dept = Department::create(['code' => 'DCS', 'name' => 'Department of Computer Studies']);
        $prog = Program::create([
            'department_id' => $dept->id,
            'code'          => 'BSIT',
            'name'          => 'BS in Information Technology',
        ]);
        $dh = User::factory()->create([
            'role'          => UserRole::DepartmentHead,
            'department_id' => $dept->id,
            'first_name'    => 'Roberto',
            'middle_name'   => 'Villanueva',
            'last_name'     => 'Cruz',
        ]);
        $saso = User::factory()->create([
            'role'        => UserRole::SasoOfficer,
            'first_name'  => 'Dionisio',
            'middle_name' => 'Reyes',
            'last_name'   => 'Cecelio',
        ]);
        $cd = User::factory()->create([
            'role'        => UserRole::CampusDirector,
            'first_name'  => 'Maria',
            'middle_name' => 'Alvarez',
            'last_name'   => 'Santos',
        ]);

        $this->assertSame('Roberto V. Cruz', $dh->displayNameWithInitial());
        $this->assertSame('Dionisio R. Cecelio', $saso->displayNameWithInitial());
        $this->assertSame('Maria A. Santos', $cd->displayNameWithInitial());

        $token = LoaAccessToken::create([
            'student_id'   => '2024-8100',
            'first_name'   => 'Juan',
            'middle_name'  => 'Magtanggol',
            'last_name'    => 'Luna',
            'full_name'    => 'Juan Magtanggol Luna',
            'email'        => 'juan.luna@evsu.edu.ph',
            'token_hash'   => hash('sha256', 'tok8100'),
            'expires_at'   => now()->addDay(),
            'used_at'      => now(),
            'otp_verified' => true,
        ]);

        $loa = LoaRequest::create([
            'loa_access_token_id'    => $token->id,
            'control_number'         => 'EVSU-OC-LOA-2026-8100',
            'student_id'             => '2024-8100',
            'first_name'             => 'Juan',
            'middle_name'            => 'Magtanggol',
            'last_name'              => 'Luna',
            'email'                  => 'juan.luna@evsu.edu.ph',
            'department_id'          => $dept->id,
            'program_id'             => $prog->id,
            'year_level'             => 'BSIT-3rd',
            'academic_year'          => '2026-2027',
            'semester'               => 'first',
            'start_date'             => now()->subMonths(4)->toDateString(),
            'return_date'            => now()->subDays(5)->toDateString(),
            'reason'                 => 'Medical leave.',
            'parent_first_name'      => 'Elena',
            'parent_middle_name'     => 'Castillo',
            'parent_last_name'       => 'Luna',
            'parent_relationship'    => 'Mother',
            'parent_phone'           => '+639171234567',
            'status'                 => 'approved',
            'submitted_at'           => now()->subMonths(4),
            'dept_head_by'           => $dh->id,
            'saso_by'                => $saso->id,
            'campus_director_by'     => $cd->id,
            'returned_at'            => now(),
            'returned_by'            => $saso->id,
        ]);

        $loaPdf = (new \App\Services\LoaPdfGenerator())->generate($loa);
        $certPdf = (new \App\Services\CertificateOfReturnPdfGenerator())->generate($loa);

        $this->assertStringStartsWith('%PDF-', $loaPdf);
        $this->assertStringStartsWith('%PDF-', $certPdf);
    }

    public function test_staff_invite_accept_admin_edit_and_profile_update_normalize_middle_name(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => UserRole::Administrator]);
        $dept = Department::create(['code' => 'DCS', 'name' => 'Department of Computer Studies']);

        // 1. Admin creates staff invite with lowercase single-letter middle initial
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'first_name'    => 'Elena',
            'middle_name'   => 'r',
            'last_name'     => 'Cruz',
            'email'         => 'elena.cruz@evsu.edu.ph',
            'role'          => UserRole::DepartmentHead->value,
            'department_id' => $dept->id,
        ])->assertRedirect(route('admin.users.index'));

        $invited = User::query()->where('email', 'elena.cruz@evsu.edu.ph')->firstOrFail();
        $this->assertSame('R.', $invited->middle_name);
        $this->assertSame('Elena R. Cruz', $invited->name);

        // 2. Staff accepts invite updating middle initial with extra spaces
        $plain = $invited->generateInvitationToken();
        auth()->logout();
        $this->post(route('invitation.store', $plain), [
            'first_name'            => 'Elena',
            'middle_name'           => ' s. ',
            'last_name'             => 'Cruz',
            'password'              => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertRedirect(route('staff.dashboard'));

        $invited->refresh();
        $this->assertSame('S.', $invited->middle_name);
        $this->assertSame('Elena S. Cruz', $invited->name);

        // 3. Staff updates profile middle name to full middle name -> preserved cleanly
        $this->actingAs($invited)->patch(route('staff.profile.name'), [
            'first_name'  => 'Elena',
            'middle_name' => '  Santos  ',
            'last_name'   => 'Cruz',
        ])->assertRedirect();

        $invited->refresh();
        $this->assertSame('Santos', $invited->middle_name);
        $this->assertSame('Elena Santos Cruz', $invited->name);

        // 4. Admin edits staff user clearing middle name with "." -> becomes null
        $this->actingAs($admin)->patch(route('admin.users.update', $invited), [
            'first_name'    => 'Elena',
            'middle_name'   => '.',
            'last_name'     => 'Cruz',
            'email'         => 'elena.cruz@evsu.edu.ph',
            'role'          => UserRole::DepartmentHead->value,
            'department_id' => $dept->id,
        ])->assertRedirect(route('admin.users.index'));

        $invited->refresh();
        $this->assertNull($invited->middle_name);
        $this->assertSame('Elena Cruz', $invited->name);
    }

    public function test_student_whitelist_and_loa_request_normalize_student_and_parent_middle_names(): void
    {
        Mail::fake();

        $dept = Department::create(['code' => 'DCS', 'name' => 'Department of Computer Studies']);
        $prog = Program::create([
            'department_id' => $dept->id,
            'code'          => 'BSIT',
            'name'          => 'BS in Information Technology',
        ]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $this->actingAs($saso)->post(route('staff.students.manual'), [
            'student_id'  => '2024-7001',
            'first_name'  => 'Marco',
            'middle_name' => 'd',
            'last_name'   => 'Villanueva',
            'gender'      => 'Male',
            'program'     => 'BSIT',
            'email'       => 'marco.v@evsu.edu.ph',
        ])->assertRedirect();

        $student = StudentWhitelist::findByStudentId('2024-7001');
        $this->assertNotNull($student);
        $this->assertSame('D.', $student->middle_name);
        $this->assertSame('Marco D. Villanueva', $student->name);

        $this->actingAs($saso)
            ->get(route('staff.students.index'))
            ->assertOk()
            ->assertSeeText('Villanueva, Marco D.');

        [$access, $plain] = LoaAccessToken::issueForEmail('marco.v@evsu.edu.ph', [
            'student_id'  => '2024-7001',
            'first_name'  => 'Marco',
            'middle_name' => 'd',
            'last_name'   => 'Villanueva',
        ], '127.0.0.1');
        $access->update(['otp_verified' => true]);

        $this->get(route('student.form.show', $plain))->assertOk();
        $this->post(route('student.form.store', $plain), [
            'student_id'          => '2024-7001',
            'first_name'          => 'Marco',
            'middle_name'         => 'd',
            'last_name'           => 'Villanueva',
            'department_id'       => $dept->id,
            'program_id'          => $prog->id,
            'year_level'          => 'BSIT-2nd',
            'academic_year'       => \App\Enums\AcademicSemester::yearOptions()[1],
            'semester'            => 'first',
            'start_date'          => now()->addDays(5)->toDateString(),
            'return_date'         => now()->addMonths(4)->toDateString(),
            'reason'              => 'Medical recovery leave.',
            'parent_first_name'   => 'Teresa',
            'parent_middle_name'  => 'g',
            'parent_last_name'    => 'Villanueva',
            'parent_relationship' => 'mother',
            'parent_phone'        => '917-123-4567',
            'consent'             => '1',
        ])->assertRedirect(route('student.form.submitted', $plain));

        $loa = LoaRequest::query()->where('student_id', '2024-7001')->firstOrFail();
        $this->assertSame('D.', $loa->middle_name);
        $this->assertSame('Marco D. Villanueva', $loa->full_name);
        $this->assertSame('G.', $loa->parent_middle_name);
        $this->assertSame('Teresa G. Villanueva', $loa->parent_full_name);
    }
}
