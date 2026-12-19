<?php

namespace Tests\Feature;

use App\Enums\ApprovalStageStatus;
use App\Enums\UserRole;
use App\Mail\LoaDiscontinuedMail;
use App\Mail\LoaOutcomeNoticeMail;
use App\Mail\LoaRejectedMail;
use App\Mail\LoaResubmittedStaffMail;
use App\Mail\LoaStaffNotificationMail;
use App\Models\Department;
use App\Models\LoaAccessToken;
use App\Models\LoaRequest;
use App\Models\Program;
use App\Models\StudentWhitelist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApprovalPipelineTest extends TestCase
{
    use RefreshDatabase;

    private Department $dcs;
    private Department $dte;
    private Program $bsit;
    private Program $beed;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->dcs = Department::query()->where('code', 'DCS')->firstOrFail();
        $this->dte = Department::query()->where('code', 'DTE')->firstOrFail();
        $this->bsit = Program::query()->where('code', 'BSIT')->firstOrFail();
        $this->beed = Program::query()->where('code', 'BEED')->firstOrFail();
    }

    /**
     * AC-3: Pipeline page renders with correct 7 column headers.
     */
    public function test_pipeline_page_renders_table_headers_and_stage_badges(): void
    {
        // 1 LOA: DH approved, SASO pending (via model simulate)
        $dhApprovedLoa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $dhApprovedLoa->forceFill([
            'dept_head_status' => ApprovalStageStatus::Approved,
            'dept_head_at' => now(),
            'saso_status' => ApprovalStageStatus::Pending,
        ])->save();

        // 1 LOA: all pending (default)
        $allPendingLoa = $this->createSubmittedLoa($this->dcs, $this->bsit);

        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $this->actingAs($saso)
            ->get(route('staff.pipeline'))
            ->assertOk()
            // Sidebar items present (staff shell)
            ->assertSeeText('Dashboard')
            ->assertSeeText('Approval Pipeline')
            ->assertSeeText('Reports & Analytics')
            ->assertSeeText('User Profile')
            ->assertSeeText('Logout')
            ->assertDontSeeText('Request LOA')
            // Table headers
            ->assertSeeText('App ID')
            ->assertSeeText('Student ID')
            ->assertSeeText('Student Name')
            ->assertDontSeeText('President Status')
            ->assertSeeText('Dept Head Status')
            ->assertSeeText('SASO Status')
            ->assertSeeText('Campus Director Status')
            ->assertDontSeeText('Registrar Status')
            ->assertDontSeeText('Guidance Status')
            ->assertSeeText('Action Options')
            // Stage badges
            ->assertSeeText('Approved')
            ->assertSeeText('Pending');
    }

    /**
     * AC-4: DH can approve own-dept pending LOA → stage advances, saso becomes pending.
     */
    public function test_dh_approve_advances_saso_to_pending(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $this->assertSame('pending', $loa->fresh()->dept_head_status->value);
        $this->assertNull($loa->fresh()->saso_status);
        $this->assertSame('submitted', $loa->fresh()->status);

        $dhDcs = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
        ]);

        $this->actingAs($dhDcs)
            ->post(route('staff.loa.approve', $loa))
            ->assertRedirect(route('staff.pipeline'))
            ->assertSessionHas('status');

        $fresh = $loa->fresh();
        $this->assertTrue($fresh->dept_head_status->is(ApprovalStageStatus::Approved));
        $this->assertNotNull($fresh->dept_head_at);
        $this->assertSame($dhDcs->id, $fresh->dept_head_by);
        $this->assertTrue($fresh->saso_status->is(ApprovalStageStatus::Pending));
        // Overall status stays submitted (still in pipeline)
        $this->assertSame('submitted', $fresh->status);
    }

    /**
     * AC-4: SASO approve fails when DH stage still pending (sequential enforcement).
     */
    public function test_saso_approve_fails_403_when_dh_pending(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        // DH still pending
        $this->assertTrue($loa->dept_head_status->is(ApprovalStageStatus::Pending));

        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $this->actingAs($saso)
            ->post(route('staff.loa.approve', $loa))
            ->assertForbidden()
            ->assertSeeText('Department Head must approve this application first before SASO Officer can review or approve it.');

        // No DB changes
        $fresh = $loa->fresh();
        $this->assertNull($fresh->saso_status);
        $this->assertTrue($fresh->dept_head_status->is(ApprovalStageStatus::Pending));
    }

    /**
     * AC-4: CD approve fails when SASO not done.
     */
    public function test_cd_approve_fails_403_when_saso_still_pending(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        // Move to DH-approved SASO-pending stage first
        $loa->forceFill([
            'dept_head_status' => ApprovalStageStatus::Approved,
            'dept_head_at' => now(),
            'saso_status' => ApprovalStageStatus::Pending,
        ])->save();

        $cd = User::factory()->create(['role' => UserRole::CampusDirector]);

        // SASO still pending -> CD cannot act
        $this->actingAs($cd)
            ->post(route('staff.loa.approve', $loa))
            ->assertForbidden()
            ->assertSeeText('SASO Officer must approve this application first before Campus Director can review or approve it.');

        $this->assertNull($loa->fresh()->campus_director_status);
    }

    public function test_sequential_approval_ui_notices_and_button_locking(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $cd = User::factory()->create(['role' => UserRole::CampusDirector]);
        $dhDcs = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);

        // When DH has not approved yet: SASO and CD cannot see the application yet
        $this->actingAs($saso)->get(route('staff.pipeline'))
            ->assertOk()
            ->assertDontSeeText($loa->control_number);
        $this->actingAs($cd)->get(route('staff.pipeline'))
            ->assertOk()
            ->assertDontSeeText($loa->control_number);

        $this->actingAs($saso)->get(route('staff.loa.show', $loa))->assertForbidden();
        $this->actingAs($cd)->get(route('staff.loa.show', $loa))->assertForbidden();

        // Now DH approves
        $this->actingAs($dhDcs)->post(route('staff.loa.approve', $loa))->assertRedirect();

        // DH views detail page: sees "Your Review Complete"
        $this->actingAs($dhDcs)->get(route('staff.loa.show', $loa))
            ->assertOk()
            ->assertSeeText('Your Review Complete')
            ->assertDontSee('Approve LOA');

        // DH views pipeline: sees "Approved by you"
        $this->actingAs($dhDcs)->get(route('staff.pipeline'))
            ->assertOk()
            ->assertSeeText('Approved by you');

        // SASO now sees the application with unlocked action button, while CD still cannot see it
        $this->actingAs($saso)->get(route('staff.pipeline'))
            ->assertOk()
            ->assertSeeText($loa->control_number)
            ->assertSeeText('Approve LOA');

        $this->actingAs($cd)->get(route('staff.pipeline'))
            ->assertOk()
            ->assertDontSeeText($loa->control_number);
    }

    /**
     * AC-5: SASO reject short-circuits pipeline → overall 'rejected', CD stage never reached.
     */
    public function test_saso_reject_shortcircuits_overall_rejected_cd_null(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        // DH done, SASO pending
        $dhDcs = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $loa->markApprovedBy($dhDcs);
        $this->assertTrue($loa->fresh()->saso_status->is(ApprovalStageStatus::Pending));

        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $this->actingAs($saso)
            ->post(route('staff.loa.reject', $loa), ['reason' => 'Missing supporting docs.'])
            ->assertRedirect(route('staff.pipeline'))
            ->assertSessionHas('status');

        $fresh = $loa->fresh();
        $this->assertTrue($fresh->saso_status->is(ApprovalStageStatus::Rejected));
        $this->assertSame($saso->id, $fresh->saso_by);
        $this->assertNotNull($fresh->saso_at);
        $this->assertSame('rejected', $fresh->status);
        $this->assertSame($saso->id, $fresh->rejected_by);
        $this->assertNotNull($fresh->rejected_at);
        $this->assertSame('Missing supporting docs.', $fresh->rejection_reason);
        // CD stage NEVER reached (still null)
        $this->assertNull($fresh->campus_director_status);
    }

    /**
     * AC-6: CD approve → pipeline complete, overall status becomes 'approved'.
     */
    public function test_cd_approve_sets_overall_approved(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);

        $dhDcs = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $saso  = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $cd    = User::factory()->create(['role' => UserRole::CampusDirector]);

        $loa->markApprovedBy($dhDcs);
        $loa->markApprovedBy($saso);
        $this->assertTrue($loa->fresh()->campus_director_status->is(ApprovalStageStatus::Pending));

        $this->actingAs($cd)
            ->post(route('staff.loa.approve', $loa))
            ->assertRedirect(route('staff.pipeline'))
            ->assertSessionHas('status');

        $fresh = $loa->fresh();
        $this->assertTrue($fresh->campus_director_status->is(ApprovalStageStatus::Approved));
        $this->assertSame($cd->id, $fresh->campus_director_by);
        // CD is the final stage — status becomes 'approved'
        $this->assertSame('approved', $fresh->status);
        // Registrar and Guidance columns remain null (view-only, never auto-set)
        $this->assertNull($fresh->registrar_status);
        $this->assertNull($fresh->guidance_status);
    }

    /**
     * AC-6b: All 3 stages approved → overall status becomes 'approved'.
     */
    public function test_all_three_stages_approve_sets_overall_approved(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);

        $dh   = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $cd   = User::factory()->create(['role' => UserRole::CampusDirector]);

        $loa->markApprovedBy($dh);
        $this->assertSame('submitted', $loa->fresh()->status);
        $loa->markApprovedBy($saso);
        $this->assertSame('submitted', $loa->fresh()->status);
        $loa->markApprovedBy($cd);

        $fresh = $loa->fresh();
        $this->assertSame('approved', $fresh->status);
        $this->assertTrue($fresh->dept_head_status->is(ApprovalStageStatus::Approved));
        $this->assertTrue($fresh->saso_status->is(ApprovalStageStatus::Approved));
        $this->assertTrue($fresh->campus_director_status->is(ApprovalStageStatus::Approved));
    }

    /**
     * AC-8: Registrar and Guidance are view-only — they never see Approve/Reject buttons.
     */
    public function test_registrar_and_guidance_never_see_action_buttons(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);

        // Even after all 3 approving roles have acted, Registrar/Guidance still view-only
        $dh   = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $cd   = User::factory()->create(['role' => UserRole::CampusDirector]);
        $loa->markApprovedBy($dh);
        $loa->markApprovedBy($saso);
        $loa->markApprovedBy($cd);

        foreach ([UserRole::Registrar, UserRole::Guidance] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)
                ->get(route('staff.pipeline'))
                ->assertOk()
                ->assertSeeText('View')
                ->assertDontSeeText('Approve LOA')
                ->assertDontSeeText('Reject LOA');

            // Also blocked via HTTP POST
            $this->actingAs($user)
                ->post(route('staff.loa.approve', $loa))
                ->assertForbidden();
        }
    }

    /**
     * AC-7: Cross-dept DH POST approve → 403 from middleware (no DB change).
     */
    public function test_cross_dept_dh_post_approve_returns_403_and_no_db_change(): void
    {
        $dteLoa = $this->createSubmittedLoa($this->dte, $this->beed);

        $dcsDh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
        ]);

        $this->actingAs($dcsDh)
            ->post(route('staff.loa.approve', $dteLoa))
            ->assertForbidden();

        $fresh = $dteLoa->fresh();
        // Still pending, no changes
        $this->assertTrue($fresh->dept_head_status->is(ApprovalStageStatus::Pending));
        $this->assertNull($fresh->dept_head_by);
    }

    /**
     * Reports page skeleton sections present (AC-9).
     */
    public function test_reports_page_renders_filters_stats_charts(): void
    {
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $this->seedLoas(3, 2);

        $this->actingAs($saso)
            ->get(route('staff.reports'))
            ->assertOk()
            // Sidebar (staff shell)
            ->assertSeeText('Dashboard')
            ->assertSeeText('Approval Pipeline')
            ->assertSeeText('Reports & Analytics')
            ->assertSeeText('User Profile')
            ->assertSeeText('Logout')
            ->assertDontSeeText('Request LOA')
            // Filter labels
            ->assertSeeText('Year')
            ->assertSeeText('Department')
            ->assertSeeText('Status')
            ->assertSeeText('Apply')
            // No "future release" text
            ->assertDontSeeText('future release')
            // Stat card headings
            ->assertSeeText('LOA Count')
            ->assertSeeText('Processing Time')
            ->assertSeeText('Highest Program')
            // Chart section labels
            ->assertSeeText('Volume by Department')
            ->assertSeeText('Monthly Submissions')
            ->assertSeeText('Status Distribution')
            ->assertSeeText('Top Programs by Submission Volume');
    }

    /**
     * Reports export downloads an Excel (.xlsx) workbook with clickable PDF links, and supports ?format=csv.
     */
    public function test_staff_can_export_reports_to_excel_csv(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $dteDh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dte->id,
        ]);

        $approvedLoa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $approvedLoa->update([
            'first_name' => 'Antoñita',
            'last_name' => 'Carmiña',
            'full_name' => 'Antoñita Carmiña',
            'email' => 'antonita.active@evsu.edu.ph',
            'status' => 'approved',
            'dept_head_status' => ApprovalStageStatus::Approved,
            'saso_status' => ApprovalStageStatus::Approved,
            'campus_director_status' => ApprovalStageStatus::Approved,
            'returned_at' => now(),
            'returned_by' => $saso->id,
        ]);
        \Illuminate\Support\Facades\Storage::disk('local')->put("loa-attachments/{$approvedLoa->id}/med.pdf", '%PDF-1.4 fake');
        $attachment = $approvedLoa->attachments()->create([
            'original_name' => 'medical.pdf',
            'category' => \App\Enums\AttachmentCategory::Medical->value,
            'path' => "loa-attachments/{$approvedLoa->id}/med.pdf",
            'mime_type' => 'application/pdf',
            'size' => 13,
        ]);

        $pendingLoa = $this->createSubmittedLoa($this->dte, $this->beed);
        $pendingLoa->forceFill([
            'program_coordinator_status' => ApprovalStageStatus::Approved,
            'program_coordinator_at'     => now(),
            'dept_head_status'           => ApprovalStageStatus::Approved,
            'dept_head_at'               => now(),
            'saso_status'                => ApprovalStageStatus::Pending,
        ])->save();

        // Default Excel (.xlsx) export includes clickable PDF links
        $response = $this->actingAs($saso)->get(route('staff.reports.export'));
        $response->assertOk();
        $this->assertStringContainsString('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('attachment; filename=LOA-Records-All-AY-All-Sem.xlsx', (string) $response->headers->get('content-disposition'));

        $xlsx = new \ZipArchive();
        $this->assertTrue($xlsx->open($response->baseResponse->getFile()->getPathname()) === true);
        $sheetXml = (string) $xlsx->getFromName('xl/worksheets/sheet1.xml');
        $relsXml = (string) $xlsx->getFromName('xl/worksheets/_rels/sheet1.xml.rels');
        $xlsx->close();

        $this->assertStringContainsString('Control Number', $sheetXml);
        $this->assertStringContainsString('Email', $sheetXml);
        $this->assertStringContainsString('antonita.active@evsu.edu.ph', $sheetXml);
        $this->assertStringContainsString('LOA Form PDF', $sheetXml);
        $this->assertStringContainsString('Certificate of Return PDF', $sheetXml);
        $this->assertStringContainsString('Uploaded PDF Attachments', $sheetXml);
        $this->assertStringContainsString('Antoñita Carmiña', $sheetXml);
        $this->assertStringContainsString('Open LOA Form PDF', $sheetXml);
        $this->assertStringContainsString('Open Certificate of Return PDF', $sheetXml);
        $this->assertStringContainsString('Open medical.pdf', $sheetXml);
        $this->assertStringContainsString('Not yet approved', $sheetXml);
        $this->assertStringContainsString('Not yet returned', $sheetXml);
        $this->assertStringContainsString('<hyperlinks>', $sheetXml);

        $this->assertStringContainsString(route('staff.loa.pdf', $approvedLoa), $relsXml);
        $this->assertStringContainsString(route('staff.loa.certificate', $approvedLoa), $relsXml);
        $this->assertStringContainsString(route('staff.loa.attachment', [$approvedLoa, $attachment]), $relsXml);

        // Dept Head sees ONLY their own department's rows in XLSX
        $dhRes = $this->actingAs($dteDh)->get(route('staff.reports.export'));
        $dhRes->assertOk();
        $dhXlsx = new \ZipArchive();
        $this->assertTrue($dhXlsx->open($dhRes->baseResponse->getFile()->getPathname()) === true);
        $dhSheet = (string) $dhXlsx->getFromName('xl/worksheets/sheet1.xml');
        $dhXlsx->close();
        $this->assertStringContainsString($pendingLoa->control_number, $dhSheet);
        $this->assertStringNotContainsString($approvedLoa->control_number, $dhSheet);

        // Optional ?format=csv still works cleanly and includes PDF URLs
        $csvRes = $this->actingAs($saso)->get(route('staff.reports.export', ['format' => 'csv']));
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('content-type'));
        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString('Control Number', $csvContent);
        $this->assertStringContainsString(route('staff.loa.pdf', $approvedLoa), $csvContent);
    }

    /**
     * Profile page shows basic user info.
     */
    public function test_profile_page_shows_user_info(): void
    {
        $user = User::factory()->create([
            'first_name' => 'Maria',
            'middle_name' => null,
            'last_name' => 'Santos',
            'email' => 'maria@evsu.edu.ph',
            'role' => UserRole::Registrar,
        ]);

        $this->actingAs($user)
            ->get(route('staff.profile'))
            ->assertOk()
            ->assertSeeText('Maria Santos')
            ->assertSeeText('maria@evsu.edu.ph')
            ->assertSeeText('Registrar')
            ->assertSeeText('Edit name')
            ->assertDontSeeText('Change Password')
            ->assertDontSeeText('Your Activity')
            ->assertDontSeeText('Account actions coming soon')
            ->assertDontSeeText('future release');
    }

    /**
     * Double-approve prevented by policy (policy refuses second approve).
     */
    public function test_double_approve_prevented(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $dhDcs = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);

        // First approve → OK
        $this->actingAs($dhDcs)->post(route('staff.loa.approve', $loa))->assertRedirect();
        $this->assertTrue($loa->fresh()->dept_head_status->is(ApprovalStageStatus::Approved));

        // Second approve at same stage → cleanly redirects without error or double action
        $this->actingAs($dhDcs)->post(route('staff.loa.approve', $loa))
            ->assertRedirect(route('staff.pipeline'))
            ->assertSessionHas('status');

        $this->assertTrue($loa->fresh()->dept_head_status->is(ApprovalStageStatus::Approved));
    }

    /**
     * Double-reject prevented and redirects cleanly without throwing 403.
     */
    public function test_double_reject_prevented_and_redirects_cleanly(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $dhDcs = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);

        // First reject → OK
        $this->actingAs($dhDcs)->post(route('staff.loa.reject', $loa), [
            'reason' => 'First rejection reason',
        ])->assertRedirect(route('staff.pipeline'));
        $this->assertSame('rejected', $loa->fresh()->status);

        // Second reject (e.g. double-click) → redirects cleanly to pipeline with session status
        $this->actingAs($dhDcs)->post(route('staff.loa.reject', $loa), [
            'reason' => 'Duplicate rejection attempt',
        ])
            ->assertRedirect(route('staff.pipeline'))
            ->assertSessionHas('status');

        $this->assertSame('rejected', $loa->fresh()->status);
    }

    /**
     * Approve on an already fully approved LOA redirects cleanly without throwing 403.
     */
    public function test_approve_on_already_approved_loa_redirects_cleanly(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $dh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $cd = User::factory()->create(['role' => UserRole::CampusDirector]);

        $loa->markApprovedBy($dh);
        $loa->markApprovedBy($saso);
        $loa->markApprovedBy($cd);
        $this->assertSame('approved', $loa->fresh()->status);

        // Any subsequent approve post redirects cleanly
        $this->actingAs($cd)->post(route('staff.loa.approve', $loa))
            ->assertRedirect(route('staff.pipeline'))
            ->assertSessionHas('status');
    }

    // ===============================
    // Helpers
    // ===============================

    private function createSubmittedLoa(Department $dept, Program $prog): LoaRequest
    {
        $token = LoaAccessToken::create([
            'student_id'   => fake()->numerify('####-####'),
            'full_name'    => fake()->name(),
            'email'        => fake()->safeEmail(),
            'token_hash'   => hash('sha256', Str::random(40)),
            'expires_at'   => now()->addHours(24),
            'otp_verified' => true, // pre-verified so resolveToken() guard passes
        ]);

        $loa = LoaRequest::create([
            'loa_access_token_id' => $token->id,
            'student_id'          => $token->student_id,
            'full_name'           => $token->full_name,
            'email'               => $token->email,
            'department_id'       => $dept->id,
            'program_id'          => $prog->id,
            'year_level'          => $prog->code . '-1st',
            'start_date'          => now()->addDays(5)->toDateString(),
            'return_date'         => now()->addDays(60)->toDateString(),
            'reason'              => fake()->paragraph(),
            'parent_full_name'    => fake()->name(),
            'parent_relationship' => 'Parent',
            'parent_phone'        => '+639171234567',
            'status'              => 'submitted',
            'submitted_at'        => now(),
            'dept_head_status'    => ApprovalStageStatus::Pending,
        ]);

        $loa->assignControlNumber();
        $loa->save();

        return $loa->fresh();
    }

    public function test_pdf_download_forbidden_when_not_approved(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $this->actingAs($saso)
            ->get(route('staff.loa.pdf', $loa))
            ->assertStatus(403);
    }

    public function test_pdf_download_forbidden_for_cross_department_dh(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $loa->forceFill(['status' => 'approved'])->save();

        $dteHead = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dte->id,
        ]);

        $this->actingAs($dteHead)
            ->get(route('staff.loa.pdf', $loa))
            ->assertStatus(403);
    }

    public function test_pdf_download_succeeds_for_approved_loa(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $loa->forceFill(['status' => 'approved'])->save();

        $dcsHead = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
        ]);

        $response = $this->actingAs($dcsHead)
            ->get(route('staff.loa.pdf', $loa));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('LOA-' . $loa->control_number . '.pdf', $response->headers->get('Content-Disposition') ?? '');
    }

    public function test_loa_approved_mail_has_pdf_attachment(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $loa->forceFill(['status' => 'approved'])->save();

        $mailable = new \App\Mail\LoaApprovedMail($loa);
        $attachments = $mailable->attachments();

        $this->assertCount(1, $attachments);
        $this->assertSame('LOA-' . $loa->control_number . '.pdf', $attachments[0]->as);
        $this->assertSame('application/pdf', $attachments[0]->mime);
    }

    public function test_dh_reject_emails_student(): void
    {
        Mail::fake();

        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $dh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);

        $this->actingAs($dh)
            ->post(route('staff.loa.reject', $loa), ['reason' => 'Incomplete documents.'])
            ->assertRedirect(route('staff.pipeline'));

        $this->assertSame('rejected', $loa->fresh()->status);

        // Duplicate reject submit by same user redirects gracefully without 403
        $this->actingAs($dh)
            ->post(route('staff.loa.reject', $loa), ['reason' => 'Incomplete documents.'])
            ->assertRedirect(route('staff.pipeline'))
            ->assertSessionHas('status');

        Mail::assertSent(LoaRejectedMail::class, function ($mail) use ($loa) {
            return $mail->loa->id === $loa->id && $mail->hasTo($loa->email);
        });
    }

    public function test_saso_reject_emails_student(): void
    {
        Mail::fake();

        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $dh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $loa->markApprovedBy($dh);

        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $this->actingAs($saso)
            ->post(route('staff.loa.reject', $loa), ['reason' => 'SASO grounds for rejection.'])
            ->assertRedirect(route('staff.pipeline'));

        $this->assertSame('rejected', $loa->fresh()->status);

        // Duplicate reject submit by same user redirects gracefully without 403
        $this->actingAs($saso)
            ->post(route('staff.loa.reject', $loa), ['reason' => 'SASO grounds for rejection.'])
            ->assertRedirect(route('staff.pipeline'))
            ->assertSessionHas('status');

        Mail::assertSent(LoaRejectedMail::class, function ($mail) use ($loa) {
            return $mail->loa->id === $loa->id && $mail->hasTo($loa->email);
        });
    }

    public function test_campus_director_reject_emails_student(): void
    {
        Mail::fake();

        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $dh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $cd = User::factory()->create(['role' => UserRole::CampusDirector]);

        $loa->markApprovedBy($dh);
        $loa->markApprovedBy($saso);

        $this->assertTrue($loa->fresh()->campus_director_status->is(ApprovalStageStatus::Pending));

        $this->actingAs($cd)
            ->post(route('staff.loa.reject', $loa), ['reason' => 'Campus Director disapproved.'])
            ->assertRedirect(route('staff.pipeline'));

        $this->assertSame('rejected', $loa->fresh()->status);
        $this->assertTrue($loa->fresh()->campus_director_status->is(ApprovalStageStatus::Rejected));

        Mail::assertSent(LoaRejectedMail::class, function ($mail) use ($loa) {
            return $mail->loa->id === $loa->id && $mail->hasTo($loa->email);
        });
    }

    public function test_student_can_check_status_using_control_number_only(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);

        $this->get(route('student.status'))
            ->assertOk()
            ->assertDontSee('id="student_id"', false);

        $this->post(route('student.status'), [])
            ->assertSessionHasErrors('control_number');

        $this->post(route('student.status'), [
            'control_number' => $loa->control_number,
        ])
        ->assertOk()
        ->assertSeeText($loa->control_number)
        ->assertSeeText($loa->full_name)
        ->assertDontSeeText('No application found.');
    }

    public function test_student_can_check_status_of_discontinued_loa(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $loa->markDiscontinued($saso, 'Student withdrew request voluntarily.');

        $this->post(route('student.status'), [
            'control_number' => $loa->control_number,
            'student_id'     => $loa->student_id,
        ])
        ->assertOk()
        ->assertSeeText($loa->control_number)
        ->assertSeeText('Discontinued / Withdrawn')
        ->assertSeeText('Student withdrew request voluntarily.')
        ->assertDontSeeText('No application found.');
    }

    public function test_staff_can_discontinue_loa_and_email_student(): void
    {
        Mail::fake();

        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $dh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        // Before DH approves, SASO cannot view or discontinue this LOA
        $this->actingAs($saso)
            ->post(route('staff.loa.discontinue', $loa), ['reason' => 'Too early.'])
            ->assertForbidden();

        // Once DH approves (now at SASO stage), SASO can discontinue it
        $loa->markApprovedBy($dh);

        $this->actingAs($saso)
            ->post(route('staff.loa.discontinue', $loa), ['reason' => 'Student opted for study leave cancellation.'])
            ->assertRedirect(route('staff.loa.show', $loa))
            ->assertSessionHas('status');

        $fresh = $loa->fresh();
        $this->assertSame('discontinued', $fresh->status);
        $this->assertSame('Student opted for study leave cancellation.', $fresh->discontinuation_reason);
        $this->assertSame($saso->id, $fresh->discontinued_by);
        $this->assertNotNull($fresh->discontinued_at);

        Mail::assertSent(LoaDiscontinuedMail::class, function ($mail) use ($loa) {
            return $mail->loa->id === $loa->id
                && $mail->hasTo($loa->email)
                && $mail->statusUrl === url('/loa/status');
        });
    }

    public function test_cross_dept_dh_cannot_discontinue_loa(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $dteHead = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dte->id,
        ]);

        $this->actingAs($dteHead)
            ->post(route('staff.loa.discontinue', $loa), ['reason' => 'Test reason'])
            ->assertForbidden();

        $this->assertSame('submitted', $loa->fresh()->status);
    }

    public function test_cannot_discontinue_already_rejected_loa(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $loa->forceFill(['status' => 'rejected'])->save();

        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $response = $this->actingAs($saso)
            ->post(route('staff.loa.discontinue', $loa), ['reason' => 'Test reason'])
            ->assertForbidden();

        $this->assertStringContainsString('This LOA application has already been rejected and cannot be discontinued.', $response->content());
    }

    public function test_guidance_cannot_discontinue_loa(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $guidance = User::factory()->create(['role' => UserRole::Guidance]);

        $this->actingAs($guidance)
            ->get(route('staff.loa.show', $loa))
            ->assertOk()
            ->assertDontSeeText('Mark as Discontinued');

        $response = $this->actingAs($guidance)
            ->post(route('staff.loa.discontinue', $loa), ['reason' => 'Guidance attempt'])
            ->assertForbidden();

        $this->assertStringContainsString('Guidance counselors do not have permission to discontinue LOA applications.', $response->content());
    }

    public function test_campus_director_registrar_and_admin_cannot_discontinue_loa(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $loa->forceFill([
            'dept_head_status'       => ApprovalStageStatus::Approved,
            'dept_head_at'           => now(),
            'saso_status'            => ApprovalStageStatus::Approved,
            'saso_at'                => now(),
            'campus_director_status' => ApprovalStageStatus::Pending,
        ])->save();

        foreach ([
            UserRole::CampusDirector,
            UserRole::Registrar,
            UserRole::Administrator,
        ] as $role) {
            $staff = User::factory()->create(['role' => $role]);

            $this->actingAs($staff)
                ->get(route('staff.loa.show', $loa))
                ->assertOk()
                ->assertDontSeeText('Mark as Discontinued');

            $this->actingAs($staff)
                ->post(route('staff.loa.discontinue', $loa), ['reason' => 'Not permitted'])
                ->assertForbidden();
        }

        $this->assertSame('submitted', $loa->fresh()->status);
    }

    public function test_own_dept_dh_and_saso_see_discontinue_button(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $dcsHead = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
        ]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        // Own DH sees discontinue immediately
        $this->actingAs($dcsHead)
            ->get(route('staff.loa.show', $loa))
            ->assertOk()
            ->assertSeeText('Mark as Discontinued');

        // SASO sees discontinue once DH approves
        $loa->markApprovedBy($dcsHead);
        $this->actingAs($saso)
            ->get(route('staff.loa.show', $loa))
            ->assertOk()
            ->assertSeeText('Mark as Discontinued');
    }

    public function test_pipeline_extension_tab_filters_extensions(): void
    {
        $regularLoa = $this->createSubmittedLoa($this->dcs, $this->bsit);

        $parentLoa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $parentLoa->update(['status' => 'approved']);

        $extensionLoa = LoaRequest::create([
            'loa_access_token_id' => $parentLoa->loa_access_token_id,
            'parent_loa_id' => $parentLoa->id,
            'is_extension' => true,
            'student_id' => '2023-9999',
            'first_name' => 'Extended',
            'last_name' => 'Student',
            'full_name' => 'Extended Student',
            'email' => 'extended@evsu.edu.ph',
            'department_id' => $this->dcs->id,
            'program_id' => $this->bsit->id,
            'year_level' => 'BSIT-3rd',
            'start_date' => now()->toDateString(),
            'return_date' => now()->addMonths(6)->toDateString(),
            'reason' => 'Need extended leave.',
            'parent_full_name' => 'Parent Name',
            'parent_relationship' => 'Mother',
            'parent_phone' => '09123456789',
            'status' => 'submitted',
            'submitted_at' => now(),
            'dept_head_status' => ApprovalStageStatus::Approved,
            'dept_head_at' => now(),
            'saso_status' => ApprovalStageStatus::Pending,
        ]);
        $extensionLoa->assignControlNumber();
        $extensionLoa->save();

        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        // Extension tab should be present
        $this->actingAs($saso)
            ->get(route('staff.pipeline'))
            ->assertOk()
            ->assertSeeText('Extensions');

        // Extension tab filter
        $this->actingAs($saso)
            ->get(route('staff.pipeline', ['status' => 'extension']))
            ->assertOk()
            ->assertSeeText($extensionLoa->control_number)
            ->assertDontSeeText($regularLoa->control_number);
    }

    public function test_pipeline_status_tabs_and_rejected_filter_display(): void
    {
        $submittedLoa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $rejectedLoa = $this->createSubmittedLoa($this->dcs, $this->bsit);

        $dh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
        ]);

        $rejectedLoa->markRejectedBy($dh, 'Incomplete medical requirements from clinic.');

        $this->actingAs($dh)
            ->get(route('staff.pipeline'))
            ->assertOk()
            ->assertSeeText('All Applications')
            ->assertSeeText('Under Review')
            ->assertSeeText('Approved')
            ->assertSeeText('Rejected')
            ->assertSeeText($submittedLoa->control_number)
            ->assertSeeText($rejectedLoa->control_number);

        // Filter by rejected
        $this->actingAs($dh)
            ->get(route('staff.pipeline', ['status' => 'rejected']))
            ->assertOk()
            ->assertSeeText($rejectedLoa->control_number)
            ->assertSeeText('Rejected by Department Head')
            ->assertSeeText('Incomplete medical requirements from clinic.')
            ->assertDontSeeText($submittedLoa->control_number);

        // Filter by submitted (under review)
        $this->actingAs($dh)
            ->get(route('staff.pipeline', ['status' => 'submitted']))
            ->assertOk()
            ->assertSeeText($submittedLoa->control_number)
            ->assertDontSeeText($rejectedLoa->control_number);
    }

    public function test_pipeline_status_bar_includes_all_statuses_and_filters_table(): void
    {
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $submitted = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $submitted->forceFill([
            'dept_head_status' => ApprovalStageStatus::Approved,
            'dept_head_at'     => now(),
            'saso_status'      => ApprovalStageStatus::Pending,
        ])->save();

        $overdue = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $overdue->forceFill([
            'status' => 'approved',
            'return_date' => now()->subDays(5)->toDateString(),
        ])->save();

        $returned = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $returned->forceFill([
            'status' => 'approved',
            'return_date' => now()->subDays(3)->toDateString(),
            'returned_at' => now(),
            'returned_by' => $saso->id,
        ])->save();

        $didNotEnroll = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $didNotEnroll->forceFill([
            'status' => 'approved',
            'return_date' => now()->subDays(10)->toDateString(),
            'did_not_enroll_at' => now(),
            'did_not_enroll_by' => $saso->id,
        ])->save();

        $discontinued = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $discontinued->forceFill([
            'dept_head_status' => ApprovalStageStatus::Approved,
            'dept_head_at'     => now(),
            'saso_status'      => ApprovalStageStatus::Pending,
            'status' => 'discontinued',
            'discontinued_at' => now(),
            'discontinued_by' => $saso->id,
        ])->save();

        $index = $this->actingAs($saso)->get(route('staff.pipeline'))->assertOk();
        foreach ([
            'All Applications',
            'Under Review',
            'Approved',
            'Returned',
            'Exceeded leave',
            'Rejected',
            'Discontinued',
            'Extensions',
        ] as $tabLabel) {
            $index->assertSeeText($tabLabel);
        }

        $index->assertDontSee('value="did_not_enroll"', false);

        // Filtering by Exceeded leave (overdue) shows the overdue record in the table
        $this->actingAs($saso)
            ->get(route('staff.pipeline', ['status' => 'overdue']))
            ->assertOk()
            ->assertSeeText($overdue->control_number)
            ->assertSeeText('Exceeded leave')
            ->assertDontSeeText($submitted->control_number)
            ->assertDontSeeText($returned->control_number)
            ->assertDontSeeText($didNotEnroll->control_number);

        // Filtering by Discontinued shows only the discontinued record with a visible dark active tab
        $this->actingAs($saso)
            ->get(route('staff.pipeline', ['status' => 'discontinued']))
            ->assertOk()
            ->assertSee('bg-gray-600 text-white', false)
            ->assertSeeText($discontinued->control_number)
            ->assertDontSeeText($overdue->control_number);
    }

    public function test_staff_can_undo_rejection_and_reopen_application(): void
    {
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $dh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
        ]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        // DH rejects LOA
        $this->actingAs($dh)->post(route('staff.loa.reject', $loa), ['reason' => 'Accidental click'])->assertRedirect();
        $this->assertSame('rejected', $loa->fresh()->status);
        $this->assertSame('rejected', $loa->fresh()->dept_head_status?->value);

        // Detail page shows Re-approve button
        $this->actingAs($dh)
            ->get(route('staff.loa.show', $loa))
            ->assertOk()
            ->assertSeeText('Re-approve Application');

        // SASO cannot see or reopen a rejection that never reached SASO
        $this->actingAs($saso)->post(route('staff.loa.reopen', $loa))->assertForbidden();

        // DH re-opens their own rejection
        $this->actingAs($dh)->post(route('staff.loa.reopen', $loa))->assertRedirect();

        // Duplicate reopen request redirects cleanly without error
        $this->actingAs($dh)->post(route('staff.loa.reopen', $loa))->assertRedirect();

        $fresh = $loa->fresh();
        $this->assertSame('submitted', $fresh->status);
        $this->assertSame('pending', $fresh->dept_head_status?->value);
        $this->assertNull($fresh->rejected_at);
        $this->assertNull($fresh->rejection_reason);

        // Now DH can approve it
        $this->actingAs($dh)->post(route('staff.loa.approve', $loa))->assertRedirect();
        $this->assertSame('approved', $loa->fresh()->dept_head_status?->value);
        $this->assertSame('pending', $loa->fresh()->saso_status?->value);
    }

    public function test_submitting_loa_and_advancing_stages_notifies_concerned_personnel_with_direct_link(): void
    {
        Mail::fake();
        \Illuminate\Support\Facades\Storage::fake('local');

        $dcsDh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
            'email' => 'dcs-head@evsu.edu.ph',
        ]);
        $pendingInviteDh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
            'email' => 'pending-dcs@evsu.edu.ph',
            'invitation_accepted_at' => null,
        ]);
        $otherDeptDh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dte->id,
            'email' => 'dte-head@evsu.edu.ph',
        ]);
        $saso = User::factory()->create([
            'role' => UserRole::SasoOfficer,
            'email' => 'saso-notify@evsu.edu.ph',
        ]);
        $cd = User::factory()->create([
            'role' => UserRole::CampusDirector,
            'email' => 'cd-notify@evsu.edu.ph',
        ]);

        StudentWhitelist::create([
            'student_id' => '2023-55555',
            'first_name' => 'Lia',
            'last_name' => 'Santos',
            'program' => 'BSIT',
            'email' => 'lia@evsu.edu.ph',
        ]);

        [$accessRecord, $plainToken] = LoaAccessToken::issueForEmail('lia@evsu.edu.ph', [
            'student_id' => '2023-55555',
            'first_name' => 'Lia',
            'last_name' => 'Santos',
        ]);
        $accessRecord->update(['otp_verified' => true]);

        $this->get(route('student.form.show', $plainToken))->assertOk();

        $this->post(route('student.form.store', $plainToken), [
            'student_id' => '2023-55555',
            'first_name' => 'Lia',
            'last_name' => 'Santos',
            'department_id' => $this->dcs->id,
            'program_id' => $this->bsit->id,
            'year_level' => 'BSIT-2nd',
            'academic_year' => \App\Enums\AcademicSemester::yearOptions()[1],
            'semester' => \App\Enums\AcademicSemester::First->value,
            'start_date' => now()->addDays(5)->toDateString(),
            'return_date' => now()->addMonths(4)->toDateString(),
            'reason' => 'Family financial obligations requiring temporary leave.',
            'parent_first_name' => 'Rosa',
            'parent_last_name' => 'Santos',
            'parent_relationship' => 'mother',
            'parent_phone' => '917-555-1234',
            'consent' => '1',
        ])->assertRedirect(route('student.form.submitted', $plainToken));

        $loa = LoaRequest::query()->where('student_id', '2023-55555')->firstOrFail();
        $expectedUrl = route('staff.loa.show', $loa);

        // On initial submit: concerned DCS DH gets direct review link; other dept / unactivated / next stages do not yet
        Mail::assertSent(LoaStaffNotificationMail::class, function (LoaStaffNotificationMail $mail) use ($dcsDh, $expectedUrl) {
            return $mail->hasTo($dcsDh->email)
                && $mail->reviewUrl === $expectedUrl
                && str_contains($mail->render(), $expectedUrl);
        });
        Mail::assertNotSent(LoaStaffNotificationMail::class, fn ($mail) => $mail->hasTo($pendingInviteDh->email));
        Mail::assertNotSent(LoaStaffNotificationMail::class, fn ($mail) => $mail->hasTo($otherDeptDh->email));
        Mail::assertNotSent(LoaStaffNotificationMail::class, fn ($mail) => $mail->hasTo($saso->email));

        // DH approves -> SASO gets notified with direct link
        $this->actingAs($dcsDh)->post(route('staff.loa.approve', $loa))->assertRedirect();
        Mail::assertSent(LoaStaffNotificationMail::class, function (LoaStaffNotificationMail $mail) use ($saso, $expectedUrl) {
            return $mail->hasTo($saso->email) && $mail->reviewUrl === $expectedUrl;
        });

        // SASO approves -> Campus Director gets notified with direct link
        $this->actingAs($saso)->post(route('staff.loa.approve', $loa))->assertRedirect();
        Mail::assertSent(LoaStaffNotificationMail::class, function (LoaStaffNotificationMail $mail) use ($cd, $expectedUrl) {
            return $mail->hasTo($cd->email) && $mail->reviewUrl === $expectedUrl;
        });

        // Resubmit notification mailable also includes direct link
        $resubmitMail = new LoaResubmittedStaffMail($loa->fresh(), $dcsDh);
        $this->assertSame($expectedUrl, $resubmitMail->reviewUrl);
        $this->assertStringContainsString($expectedUrl, $resubmitMail->render());
    }

    public function test_extend_and_update_submissions_notify_concerned_staff_with_direct_links(): void
    {
        Mail::fake();
        \Illuminate\Support\Facades\Storage::fake('local');

        $dtePc = User::factory()->create([
            'role' => UserRole::ProgramCoordinator,
            'department_id' => $this->dte->id,
            'program_id' => $this->beed->id,
            'email' => 'beed-coord@evsu.edu.ph',
        ]);
        $dteDh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dte->id,
            'email' => 'dte-notify@evsu.edu.ph',
        ]);
        $dcsDh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
            'email' => 'dcs-ignore@evsu.edu.ph',
        ]);
        $saso = User::factory()->create([
            'role' => UserRole::SasoOfficer,
            'email' => 'saso-extupd@evsu.edu.ph',
        ]);

        // Approved parent LOA under DTE (4 stages: Program Coordinator -> DH -> SASO -> CD)
        $parent = $this->createSubmittedLoa($this->dte, $this->beed);
        $start = now()->startOfDay();
        $parent->update([
            'student_id' => '2022-88888',
            'email' => 'parent-dte@evsu.edu.ph',
            'start_date' => $start->toDateString(),
            'return_date' => $start->copy()->addMonths(4)->toDateString(),
            'status' => 'approved',
            'program_coordinator_status' => ApprovalStageStatus::Approved,
            'dept_head_status' => ApprovalStageStatus::Approved,
            'saso_status' => ApprovalStageStatus::Approved,
            'campus_director_status' => ApprovalStageStatus::Approved,
        ]);

        // 1. Submit Leave Extension under DTE -> notifies BEED Program Coordinator first
        [$extTok, $extPlain] = LoaAccessToken::issueForEmail('parent-dte@evsu.edu.ph', [
            'student_id' => '2022-88888',
            'first_name' => $parent->first_name,
            'last_name' => $parent->last_name,
        ], '127.0.0.1', ['purpose' => 'extension', 'parent_loa_id' => $parent->id]);
        $extTok->update(['otp_verified' => true]);

        $this->get(route('student.form.show', $extPlain))->assertOk();
        $this->post(route('student.form.store', $extPlain), [
            'start_date' => $parent->start_date->toDateString(),
            'return_date' => $start->copy()->addMonths(6)->toDateString(),
            'reason' => 'Continuing recovery period for two more months.',
            'parent_first_name' => 'Maria',
            'parent_last_name' => 'Cruz',
            'parent_relationship' => 'mother',
            'parent_phone' => '917-555-8888',
            'consent' => '1',
        ])->assertRedirect(route('student.form.submitted', $extPlain));

        $extLoa = LoaRequest::query()->where('is_extension', true)->where('student_id', '2022-88888')->firstOrFail();
        $extUrl = route('staff.loa.show', $extLoa);

        Mail::assertSent(LoaStaffNotificationMail::class, function (LoaStaffNotificationMail $mail) use ($dtePc, $extLoa, $extUrl) {
            return $mail->hasTo($dtePc->email)
                && $mail->loa->is($extLoa)
                && $mail->reviewUrl === $extUrl
                && str_contains($mail->envelope()->subject, 'Leave Extension')
                && str_contains($mail->render(), $extUrl);
        });
        Mail::assertNotSent(LoaStaffNotificationMail::class, fn (LoaStaffNotificationMail $mail) => $mail->loa->is($extLoa) && $mail->hasTo($dteDh->email));
        Mail::assertNotSent(LoaStaffNotificationMail::class, fn (LoaStaffNotificationMail $mail) => $mail->loa->is($extLoa) && $mail->hasTo($dcsDh->email));

        // 2. Submit Early Return Update (on another approved DTE leave)
        $parent2 = $this->createSubmittedLoa($this->dte, $this->beed);
        $parent2->update([
            'student_id' => '2022-99999',
            'email' => 'parent2-dte@evsu.edu.ph',
            'start_date' => $start->toDateString(),
            'return_date' => $start->copy()->addMonths(6)->toDateString(),
            'status' => 'approved',
            'program_coordinator_status' => ApprovalStageStatus::Approved,
            'dept_head_status' => ApprovalStageStatus::Approved,
            'saso_status' => ApprovalStageStatus::Approved,
            'campus_director_status' => ApprovalStageStatus::Approved,
        ]);

        [$updTok, $updPlain] = LoaAccessToken::issueForEmail('parent2-dte@evsu.edu.ph', [
            'student_id' => '2022-99999',
            'first_name' => $parent2->first_name,
            'last_name' => $parent2->last_name,
        ], '127.0.0.1', ['purpose' => 'update', 'parent_loa_id' => $parent2->id]);
        $updTok->update(['otp_verified' => true]);

        $this->get(route('student.form.show', $updPlain))->assertOk();
        $this->post(route('student.form.store', $updPlain), [
            'start_date' => $parent2->start_date->toDateString(),
            'return_date' => $start->copy()->addMonths(3)->toDateString(),
            'reason' => 'Medically cleared to resume classes earlier.',
            'parent_first_name' => 'Maria',
            'parent_last_name' => 'Cruz',
            'parent_relationship' => 'mother',
            'parent_phone' => '917-555-9999',
            'consent' => '1',
        ])->assertRedirect(route('student.form.submitted', $updPlain));

        $updLoa = LoaRequest::query()->where('is_update', true)->where('student_id', '2022-99999')->firstOrFail();
        $updUrl = route('staff.loa.show', $updLoa);

        Mail::assertSent(LoaStaffNotificationMail::class, function (LoaStaffNotificationMail $mail) use ($dtePc, $updLoa, $updUrl) {
            return $mail->hasTo($dtePc->email)
                && $mail->loa->is($updLoa)
                && $mail->reviewUrl === $updUrl
                && str_contains($mail->envelope()->subject, 'Early Return Update')
                && str_contains($mail->render(), $updUrl);
        });

        // Program Coordinator approves -> DTE DH receives direct link -> DTE DH approves -> SASO receives direct link
        $this->actingAs($dtePc)->post(route('staff.loa.approve', $updLoa))->assertRedirect();
        Mail::assertSent(LoaStaffNotificationMail::class, function (LoaStaffNotificationMail $mail) use ($dteDh, $updLoa, $updUrl) {
            return $mail->hasTo($dteDh->email)
                && $mail->loa->is($updLoa)
                && $mail->reviewUrl === $updUrl;
        });

        $this->actingAs($dteDh)->post(route('staff.loa.approve', $updLoa))->assertRedirect();
        Mail::assertSent(LoaStaffNotificationMail::class, function (LoaStaffNotificationMail $mail) use ($saso, $updLoa, $updUrl) {
            return $mail->hasTo($saso->email)
                && $mail->loa->is($updLoa)
                && $mail->reviewUrl === $updUrl;
        });
    }

    public function test_registrar_and_guidance_receive_email_with_direct_link_only_on_final_approval(): void
    {
        // Clear seeded Registrar/Guidance so we only inspect our test accounts.
        User::query()->whereIn('role', [UserRole::Registrar->value, UserRole::Guidance->value])->delete();

        $dcsDh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $cd = User::factory()->create(['role' => UserRole::CampusDirector]);
        $registrar = User::factory()->create(['role' => UserRole::Registrar, 'email' => 'registrar.active@evsu.edu.ph']);
        $guidance = User::factory()->create(['role' => UserRole::Guidance, 'email' => 'guidance.active@evsu.edu.ph']);
        $pendingRegistrar = User::factory()->create([
            'role' => UserRole::Registrar,
            'email' => 'registrar.pending@evsu.edu.ph',
            'invitation_accepted_at' => null,
        ]);

        // 1) Final Approval: mid-pipeline (DH / SASO) does NOT email Registrar/Guidance; CD final approval DOES.
        Mail::fake();
        $approvedLoa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $this->actingAs($dcsDh)->post(route('staff.loa.approve', $approvedLoa))->assertRedirect();
        $this->actingAs($saso)->post(route('staff.loa.approve', $approvedLoa))->assertRedirect();
        Mail::assertNotSent(LoaOutcomeNoticeMail::class);

        $this->actingAs($cd)->post(route('staff.loa.approve', $approvedLoa))->assertRedirect();
        $approvedUrl = route('staff.loa.show', $approvedLoa);

        foreach ([$registrar, $guidance] as $recipient) {
            Mail::assertSent(LoaOutcomeNoticeMail::class, function (LoaOutcomeNoticeMail $mail) use ($recipient, $approvedLoa, $approvedUrl) {
                return $mail->hasTo($recipient->email)
                    && $mail->loa->is($approvedLoa)
                    && $mail->outcome === 'approved'
                    && $mail->recordUrl === $approvedUrl
                    && str_contains($mail->envelope()->subject, 'Approved')
                    && str_contains($mail->render(), $approvedUrl);
            });
        }
        Mail::assertNotSent(LoaOutcomeNoticeMail::class, fn (LoaOutcomeNoticeMail $mail) => $mail->hasTo($pendingRegistrar->email));
    }

    public function test_registrar_and_guidance_do_not_receive_email_on_rejection_or_discontinuation(): void
    {
        $dcsDh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        Mail::fake();

        $rejectedLoa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $this->actingAs($dcsDh)->post(route('staff.loa.reject', $rejectedLoa), [
            'reason' => 'Incomplete supporting documents.',
        ])->assertRedirect();

        $discontinuedLoa = $this->createSubmittedLoa($this->dcs, $this->bsit);
        $discontinuedLoa->markApprovedBy($dcsDh);
        $this->actingAs($saso)->post(route('staff.loa.discontinue', $discontinuedLoa), [
            'reason' => 'Student withdrew request.',
        ])->assertRedirect();

        Mail::assertNotSent(LoaOutcomeNoticeMail::class);
    }

    public function test_supporting_documents_support_inline_preview_and_download_for_all_supported_formats(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $dcsDh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $loa = $this->createSubmittedLoa($this->dcs, $this->bsit);

        $formats = [
            ['name' => 'medical-cert.pdf', 'mime' => 'application/pdf', 'type' => 'pdf', 'body' => '%PDF-1.4 fake'],
            ['name' => 'id-front.jpg', 'mime' => 'image/jpeg', 'type' => 'image', 'body' => 'fake-jpg'],
            ['name' => 'id-back.jpeg', 'mime' => 'image/jpeg', 'type' => 'image', 'body' => 'fake-jpeg'],
            ['name' => 'guardian-consent.png', 'mime' => 'image/png', 'type' => 'image', 'body' => 'fake-png'],
            ['name' => 'barangay-cert.webp', 'mime' => 'image/webp', 'type' => 'image', 'body' => 'fake-webp'],
        ];

        $attachments = [];
        foreach ($formats as $index => $spec) {
            $path = "loa-attachments/{$loa->id}/file-{$index}-{$spec['name']}";
            \Illuminate\Support\Facades\Storage::disk('local')->put($path, $spec['body']);
            $attachments[] = [
                'spec' => $spec,
                'model' => $loa->attachments()->create([
                    'original_name' => $spec['name'],
                    'category' => \App\Enums\AttachmentCategory::Other->value,
                    'path' => $path,
                    'mime_type' => $spec['mime'],
                    'size' => strlen($spec['body']),
                ]),
            ];
        }

        $showResponse = $this->actingAs($dcsDh)->get(route('staff.loa.show', $loa));
        $showResponse->assertOk();

        foreach ($attachments as ['spec' => $spec, 'model' => $attachment]) {
            $previewUrl = route('staff.loa.attachment', [$loa, $attachment]);
            $downloadUrl = route('staff.loa.attachment', [$loa, $attachment, 'download' => 1]);

            $showResponse->assertSee($spec['name']);
            $showResponse->assertSee('data-preview-type="' . $spec['type'] . '"', false);
            $showResponse->assertSee('data-preview-url="' . e($previewUrl) . '"', false);
            $showResponse->assertSee('data-download-url="' . e($downloadUrl) . '"', false);

            // Default attachment URL previews inline instead of auto-downloading
            $inlineRes = $this->actingAs($dcsDh)->get($previewUrl);
            $inlineRes->assertOk();
            $this->assertStringStartsWith('inline;', (string) $inlineRes->headers->get('content-disposition'));
            $this->assertSame($spec['mime'], $inlineRes->headers->get('content-type'));
            $this->assertSame('nosniff', $inlineRes->headers->get('x-content-type-options'));

            // Explicit ?download=1 forces attachment download
            $downloadRes = $this->actingAs($dcsDh)->get($downloadUrl);
            $downloadRes->assertOk();
            $this->assertStringStartsWith('attachment;', (string) $downloadRes->headers->get('content-disposition'));
        }
    }

    private function seedLoas(int $dcsCount, int $dteCount): void
    {
        foreach (range(1, $dcsCount) as $i) {
            $this->createSubmittedLoa($this->dcs, $this->bsit);
        }
        foreach (range(1, $dteCount) as $i) {
            $this->createSubmittedLoa($this->dte, $this->beed);
        }
    }
}

