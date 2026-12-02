<?php

namespace Tests\Feature;

use App\Enums\ApprovalStageStatus;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\LoaAccessToken;
use App\Models\LoaRequest;
use App\Models\Program;
use App\Models\User;
use App\Services\CertificateOfReturnPdfGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CertificateOfReturnTest extends TestCase
{
    use RefreshDatabase;

    private Department $dcs;
    private Program $bsit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->dcs = Department::query()->where('code', 'DCS')->firstOrFail();
        $this->bsit = Program::query()->where('code', 'BSIT')->firstOrFail();
    }

    public function test_cannot_download_certificate_if_not_returned(): void
    {
        $parent = $this->createApprovedLeave('2021-0901', 'notyet@evsu.edu.ph');
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $this->actingAs($saso)
            ->get(route('staff.loa.certificate', $parent))
            ->assertForbidden();
    }

    public function test_staff_can_download_certificate_when_returned(): void
    {
        $parent = $this->createApprovedLeave('2021-0902', 'returned@evsu.edu.ph');
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer, 'name' => 'Prof. Dionisio Cecelio']);

        $parent->update([
            'returned_at' => now(),
            'returned_by' => $saso->id,
        ]);

        $response = $this->actingAs($saso)
            ->get(route('staff.loa.certificate', $parent));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_student_can_download_certificate_with_matching_student_id(): void
    {
        $parent = $this->createApprovedLeave('2021-0903', 'student@evsu.edu.ph');
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $parent->update([
            'returned_at' => now(),
            'returned_by' => $saso->id,
        ]);

        $response = $this->get(route('student.certificate.pdf', [
            'control_number' => $parent->control_number,
            'student_id'     => '2021-0903',
        ]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_student_cannot_download_certificate_with_mismatched_student_id(): void
    {
        $parent = $this->createApprovedLeave('2021-0904', 'student2@evsu.edu.ph');
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $parent->update([
            'returned_at' => now(),
            'returned_by' => $saso->id,
        ]);

        $this->get(route('student.certificate.pdf', [
            'control_number' => $parent->control_number,
            'student_id'     => '2021-9999',
        ]))->assertNotFound();
    }

    public function test_certificate_generator_generates_valid_pdf_with_all_fields(): void
    {
        $parent = $this->createApprovedLeave('2021-0905', 'fields@evsu.edu.ph');
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer, 'name' => 'Joergen T. Arradaza']);

        $parent->update([
            'returned_at' => now(),
            'returned_by' => $saso->id,
            'year_level'  => '3rd Year',
        ]);

        $generator = new CertificateOfReturnPdfGenerator();
        $pdfContent = $generator->generate($parent);

        $this->assertNotEmpty($pdfContent);
        $this->assertStringStartsWith('%PDF-', $pdfContent);
        $this->assertGreaterThan(10000, strlen($pdfContent));
    }

    public function test_views_show_download_buttons_when_returned(): void
    {
        $parent = $this->createApprovedLeave('2021-0906', 'views@evsu.edu.ph');
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $parent->update([
            'returned_at' => now(),
            'returned_by' => $saso->id,
        ]);

        // Staff detail view shows Certificate of Return button
        $this->actingAs($saso)
            ->get(route('staff.loa.show', $parent))
            ->assertOk()
            ->assertSee('Certificate of Return (PDF)')
            ->assertSee(route('staff.loa.certificate', $parent));

        // Student status view shows Download Certificate of Return button
        $this->post(route('student.status'), [
            'control_number' => $parent->control_number,
            'student_id'     => '2021-0906',
        ])
            ->assertOk()
            ->assertSee('Download Certificate of Return (PDF)')
            ->assertSee(route('student.certificate.pdf', [
                'control_number' => $parent->control_number,
                'student_id'     => '2021-0906',
            ]));
    }

    public function test_loa_and_certificate_pdfs_embed_unicode_fonts_for_enye_and_special_chars(): void
    {
        $loa = $this->createApprovedLeave('2021-0999', 'enye@evsu.edu.ph');
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer, 'name' => 'Engr. José Muñoz-Peña']);
        $loa->update([
            'first_name'  => 'Niña',
            'last_name'   => 'Peña-Cañete',
            'full_name'   => 'Niña Peña-Cañete',
            'reason'      => "Medical & financial support — need ₱5,000 allowance for José's recovery.",
            'returned_at' => now(),
            'returned_by' => $saso->id,
        ]);

        $loaPdf = (new \App\Services\LoaPdfGenerator())->generate($loa->fresh());
        $certPdf = (new CertificateOfReturnPdfGenerator())->generate($loa->fresh());

        $this->assertStringStartsWith('%PDF-', $loaPdf);
        $this->assertStringContainsString('ToUnicode', $loaPdf);

        $this->assertStringStartsWith('%PDF-', $certPdf);
        $this->assertStringContainsString('ToUnicode', $certPdf);
    }

    private function createApprovedLeave(string $studentId, string $email): LoaRequest
    {
        $token = LoaAccessToken::create([
            'student_id'   => $studentId,
            'full_name'    => 'Juan Dela Cruz',
            'first_name'   => 'Juan',
            'last_name'    => 'Dela Cruz',
            'email'        => $email,
            'token_hash'   => hash('sha256', Str::random(40)),
            'expires_at'   => now()->subHour(),
            'used_at'      => now()->subDay(),
            'otp_verified' => true,
            'purpose'      => 'leave',
        ]);

        $loa = LoaRequest::create([
            'loa_access_token_id' => $token->id,
            'student_id'          => $studentId,
            'first_name'          => 'Juan',
            'last_name'           => 'Dela Cruz',
            'full_name'           => 'Juan Dela Cruz',
            'email'               => $email,
            'department_id'       => $this->dcs->id,
            'program_id'          => $this->bsit->id,
            'year_level'          => 'BSIT-3rd',
            'start_date'          => now()->subMonths(3)->toDateString(),
            'return_date'         => now()->addMonths(1)->toDateString(),
            'reason'              => 'Medical rest and rehabilitation.',
            'parent_first_name'   => 'Maria',
            'parent_last_name'    => 'Dela Cruz',
            'parent_full_name'    => 'Maria Dela Cruz',
            'parent_relationship' => 'Mother',
            'parent_phone'        => '+639171234567',
            'status'              => 'approved',
            'submitted_at'        => now()->subMonths(3),
            'dept_head_status'    => ApprovalStageStatus::Approved,
            'saso_status'         => ApprovalStageStatus::Approved,
            'campus_director_status' => ApprovalStageStatus::Approved,
        ]);
        $loa->assignControlNumber();
        $loa->save();

        return $loa->fresh();
    }
}
