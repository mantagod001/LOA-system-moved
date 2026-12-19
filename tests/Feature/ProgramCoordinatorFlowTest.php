<?php

namespace Tests\Feature;

use App\Enums\ApprovalStageStatus;
use App\Enums\AttachmentCategory;
use App\Enums\UserRole;
use App\Mail\LoaApprovedMail;
use App\Mail\LoaRejectedMail;
use App\Mail\LoaStaffNotificationMail;
use App\Mail\LoaSubmittedMail;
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
use Illuminate\Support\Str;
use Tests\TestCase;

class ProgramCoordinatorFlowTest extends TestCase
{
    use RefreshDatabase;

    private Department $dte;
    private Department $dcs;
    private Program $beed;
    private Program $bsedMath;
    private Program $bsit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->dte      = Department::query()->where('code', 'DTE')->firstOrFail();
        $this->dcs      = Department::query()->where('code', 'DCS')->firstOrFail();
        $this->beed     = Program::query()->where('code', 'BEED')->firstOrFail();
        $this->bsedMath = Program::query()->where('code', 'BSED-MATH')->firstOrFail();
        $this->bsit     = Program::query()->where('code', 'BSIT')->firstOrFail();
    }

    public function test_admin_can_invite_edit_filter_and_protect_program_coordinator_only_for_dte(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => UserRole::Administrator]);

        // Create view lists DTE programs cleanly
        $this->actingAs($admin)
            ->get(route('admin.users.create'))
            ->assertOk()
            ->assertSee('Program Coordinator')
            ->assertSee('BEED')
            ->assertSee('BSED-MATH')
            ->assertDontSee($this->bsit->name);

        // Program Coordinator cannot be assigned to non-DTE program (BSIT)
        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'first_name' => 'Non',
                'last_name'  => 'Education',
                'email'      => 'non.ed@evsu.edu.ph',
                'role'       => UserRole::ProgramCoordinator->value,
                'program_id' => $this->bsit->id,
            ])
            ->assertSessionHasErrors('program_id');

        // Program Coordinator missing program_id is rejected
        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'first_name' => 'Missing',
                'last_name'  => 'Prog',
                'email'      => 'missing.prog@evsu.edu.ph',
                'role'       => UserRole::ProgramCoordinator->value,
            ])
            ->assertSessionHasErrors('program_id');

        // Valid BEED Program Coordinator invite auto-links DTE department
        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'first_name' => 'Elena',
                'last_name'  => 'Reyes',
                'email'      => 'elena.beed@evsu.edu.ph',
                'role'       => UserRole::ProgramCoordinator->value,
                'program_id' => $this->beed->id,
            ])
            ->assertRedirect(route('admin.users.index'));

        $pc = User::query()->where('email', 'elena.beed@evsu.edu.ph')->firstOrFail();
        $this->assertSame(UserRole::ProgramCoordinator, $pc->role);
        $this->assertSame($this->dte->id, $pc->department_id);
        $this->assertSame($this->beed->id, $pc->program_id);

        // Index filters by Program Coordinator and shows BEED scope
        $this->actingAs($admin)
            ->get(route('admin.users.index', ['role' => UserRole::ProgramCoordinator->value]))
            ->assertOk()
            ->assertSee('Elena Reyes')
            ->assertSee('BEED (DTE)');

        // Edit can reassign to BSED-MATH
        $this->actingAs($admin)
            ->patch(route('admin.users.update', $pc), [
                'first_name' => 'Elena',
                'last_name'  => 'Reyes',
                'email'      => 'elena.beed@evsu.edu.ph',
                'role'       => UserRole::ProgramCoordinator->value,
                'program_id' => $this->bsedMath->id,
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertSame($this->bsedMath->id, $pc->fresh()->program_id);

        // Delete is blocked when referenced as program_coordinator_by
        $loa = $this->createEducationLoa($this->bsedMath, '2024-3001', 'math@evsu.edu.ph');
        $loa->update(['program_coordinator_by' => $pc->id]);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $pc))
            ->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('users', ['id' => $pc->id]);
    }

    public function test_program_coordinator_strictly_scoped_to_assigned_program(): void
    {
        Storage::fake('local');

        $beedLoa = $this->createEducationLoa($this->beed, '2024-4001', 'beed@evsu.edu.ph');
        $mathLoa = $this->createEducationLoa($this->bsedMath, '2024-4002', 'math@evsu.edu.ph');
        $bsitLoa = $this->createNonDteLoa('2024-4003', 'bsit@evsu.edu.ph');

        Storage::disk('local')->put("loa-attachments/{$mathLoa->id}/doc.pdf", '%PDF-1.4 fake');
        $mathAttachment = $mathLoa->attachments()->create([
            'original_name' => 'doc.pdf',
            'category'      => AttachmentCategory::Other->value,
            'path'          => "loa-attachments/{$mathLoa->id}/doc.pdf",
            'mime_type'     => 'application/pdf',
            'size'          => 13,
        ]);

        $beedCoordinator = User::factory()->create([
            'role'          => UserRole::ProgramCoordinator,
            'department_id' => $this->dte->id,
            'program_id'    => $this->beed->id,
        ]);

        // Dashboard, Pipeline, Reports only show BEED
        foreach (['staff.dashboard', 'staff.pipeline', 'staff.reports'] as $routeName) {
            $this->actingAs($beedCoordinator)
                ->get(route($routeName))
                ->assertOk()
                ->assertSeeText($beedLoa->control_number)
                ->assertDontSeeText($mathLoa->control_number)
                ->assertDontSeeText($bsitLoa->control_number);
        }

        // Cannot bypass reports filter using another department_id
        $this->actingAs($beedCoordinator)
            ->get(route('staff.reports', ['department_id' => $this->dcs->id]))
            ->assertOk()
            ->assertSeeText($beedLoa->control_number)
            ->assertDontSeeText($bsitLoa->control_number);

        // Own program detail OK; other DTE program & other dept 403
        $this->actingAs($beedCoordinator)->get(route('staff.loa.show', $beedLoa))->assertOk();
        $this->actingAs($beedCoordinator)->get(route('staff.loa.show', $mathLoa))->assertForbidden();
        $this->actingAs($beedCoordinator)->get(route('staff.loa.show', $bsitLoa))->assertForbidden();
        $this->actingAs($beedCoordinator)->get(route('staff.loa.attachment', [$mathLoa, $mathAttachment]))->assertForbidden();

        // Cannot approve, reject, or discontinue other DTE program
        $this->actingAs($beedCoordinator)->post(route('staff.loa.approve', $mathLoa))->assertForbidden();
        $this->actingAs($beedCoordinator)->post(route('staff.loa.reject', $mathLoa), ['reason' => 'No access.'])->assertForbidden();
        $this->actingAs($beedCoordinator)->post(route('staff.loa.discontinue', $mathLoa), ['reason' => 'No access.'])->assertForbidden();

        // Seeded BSED-SCI coordinator cannot see BSED-MATH LOA anywhere, and BSED-MATH coordinator sees only BSED-MATH
        $bsedSci = Program::query()->where('code', 'BSED-SCI')->firstOrFail();
        $sciLoa = $this->createEducationLoa($bsedSci, '2024-4004', 'sci@evsu.edu.ph');
        $sciCoordinator = User::query()->where('email', 'dte.bsed.sci@evsu.edu.ph')->firstOrFail();
        $mathCoordinator = User::query()->where('email', 'dte.bsed.math@evsu.edu.ph')->firstOrFail();

        foreach (['staff.dashboard', 'staff.pipeline', 'staff.reports'] as $routeName) {
            $this->actingAs($sciCoordinator)
                ->get(route($routeName))
                ->assertOk()
                ->assertSeeText($sciLoa->control_number)
                ->assertDontSeeText($mathLoa->control_number)
                ->assertDontSeeText($beedLoa->control_number);

            $this->actingAs($mathCoordinator)
                ->get(route($routeName))
                ->assertOk()
                ->assertSeeText($mathLoa->control_number)
                ->assertDontSeeText($sciLoa->control_number)
                ->assertDontSeeText($beedLoa->control_number);
        }

        $this->actingAs($sciCoordinator)->get(route('staff.loa.show', $mathLoa))->assertForbidden();
        $this->actingAs($mathCoordinator)->get(route('staff.loa.show', $sciLoa))->assertForbidden();
    }

    public function test_education_student_four_stage_request_extend_update_and_resubmit_flow(): void
    {
        Mail::fake();

        $beedPc = User::factory()->create([
            'role'          => UserRole::ProgramCoordinator,
            'department_id' => $this->dte->id,
            'program_id'    => $this->beed->id,
            'email'         => 'beed.coord@evsu.edu.ph',
        ]);
        $mathPc = User::factory()->create([
            'role'          => UserRole::ProgramCoordinator,
            'department_id' => $this->dte->id,
            'program_id'    => $this->bsedMath->id,
            'email'         => 'math.coord@evsu.edu.ph',
        ]);
        $dteDh = User::factory()->create([
            'role'          => UserRole::DepartmentHead,
            'department_id' => $this->dte->id,
            'email'         => 'dte.dh@evsu.edu.ph',
        ]);
        $saso = User::factory()->create([
            'role'  => UserRole::SasoOfficer,
            'email' => 'saso.edu@evsu.edu.ph',
        ]);
        $cd = User::factory()->create([
            'role'  => UserRole::CampusDirector,
            'email' => 'cd.edu@evsu.edu.ph',
        ]);

        // SASO adds BEED Education student to whitelist
        StudentWhitelist::create([
            'student_id' => '2024-5001',
            'first_name' => 'Claudine',
            'last_name'  => 'Reyes',
            'program'    => 'BEED 2nd Year',
            'email'      => 'claudine.beed@evsu.edu.ph',
        ]);

        [$access, $plain] = LoaAccessToken::issueForEmail('claudine.beed@evsu.edu.ph', [
            'student_id' => '2024-5001',
            'first_name' => 'Claudine',
            'last_name'  => 'Reyes',
        ], '127.0.0.1');
        $access->update(['otp_verified' => true]);

        $start = now()->addDays(5)->startOfDay();
        $return = $start->copy()->addMonths(4);

        // Open form first to initialize draft, then student submits BEED LOA under DTE
        $this->get(route('student.form.show', $plain))->assertOk();

        $this->post(route('student.form.store', $plain), [
            'student_id'          => '2024-5001',
            'first_name'          => 'Claudine',
            'last_name'           => 'Reyes',
            'department_id'       => $this->dte->id,
            'program_id'          => $this->beed->id,
            'year_level'          => 'BEED-2nd',
            'academic_year'       => \App\Enums\AcademicSemester::yearOptions()[1],
            'semester'            => 'first',
            'start_date'          => $start->toDateString(),
            'return_date'         => $return->toDateString(),
            'reason'              => 'Medical recovery under Teacher Education.',
            'parent_first_name'   => 'Rosa',
            'parent_last_name'    => 'Reyes',
            'parent_relationship' => 'mother',
            'parent_phone'        => '917-123-4567',
            'consent'             => '1',
        ])->assertRedirect(route('student.form.submitted', $plain));

        $loa = LoaRequest::query()->where('student_id', '2024-5001')->firstOrFail();

        // Starts at Program Coordinator (stage 1 of 4), DH/SASO/CD still null
        $this->assertSame(ApprovalStageStatus::Pending, $loa->program_coordinator_status);
        $this->assertNull($loa->dept_head_status);
        $this->assertNull($loa->saso_status);
        $this->assertNull($loa->campus_director_status);
        $this->assertSame(['program_coordinator', 'dept_head', 'saso', 'campus_director'], $loa->approvalStageOrder());

        // Submitted confirmation & email reflect 4-stage Education flow
        $this->get(route('student.form.submitted', $plain))
            ->assertOk()
            ->assertSee('Your Program Coordinator will review your application first, followed by your Department Head, the SASO Officer, and Campus Director.');
        Mail::assertSent(LoaSubmittedMail::class, fn ($m) => str_contains($m->render(), 'Program Coordinator reviews first'));

        // Only BEED Program Coordinator notified; BSED-MATH coordinator & DTE DH not notified yet
        Mail::assertSent(LoaStaffNotificationMail::class, fn ($m) => $m->hasTo($beedPc->email) && $m->loa->is($loa));
        Mail::assertNotSent(LoaStaffNotificationMail::class, fn ($m) => $m->hasTo($mathPc->email) && $m->loa->is($loa));
        Mail::assertNotSent(LoaStaffNotificationMail::class, fn ($m) => $m->hasTo($dteDh->email) && $m->loa->is($loa));

        // Pipeline shows Program Coordinator stage and DTE DH / SASO / CD are locked (403)
        $this->actingAs($dteDh)->post(route('staff.loa.approve', $loa))->assertForbidden();
        $this->actingAs($saso)->post(route('staff.loa.approve', $loa))->assertForbidden();
        $this->actingAs($cd)->post(route('staff.loa.approve', $loa))->assertForbidden();

        // Status page shows all 4 steps
        $this->post(route('student.status'), ['control_number' => $loa->control_number])
            ->assertOk()
            ->assertSeeText('Program Coordinator')
            ->assertSeeText('Department Head')
            ->assertSeeText('SASO Officer')
            ->assertSeeText('Campus Director');

        // Step 1: BEED Program Coordinator rejects -> Student resubmits -> resumes at Program Coordinator
        $this->actingAs($beedPc)->post(route('staff.loa.reject', $loa), ['reason' => 'Attach medical certificate.'])->assertRedirect();
        $this->assertSame('rejected', $loa->fresh()->status);

        // BEED Coordinator can also reopen rejected BEED LOA, and reject again for resubmit test
        $this->actingAs($beedPc)->post(route('staff.loa.reopen', $loa))->assertRedirect();
        $this->assertSame('submitted', $loa->fresh()->status);
        $this->assertSame(ApprovalStageStatus::Pending, $loa->fresh()->program_coordinator_status);

        $this->actingAs($beedPc)->post(route('staff.loa.reject', $loa), ['reason' => 'Please attach file.'])->assertRedirect();
        Mail::assertSent(LoaRejectedMail::class);
        $resubmitToken = $loa->fresh()->issueResubmitToken();

        $this->post(route('student.resubmit.store', $resubmitToken), [
            'department_id'       => $this->dte->id,
            'program_id'          => $this->beed->id,
            'year_level'          => 'BEED-2nd',
            'academic_year'       => \App\Enums\AcademicSemester::yearOptions()[1],
            'semester'            => 'first',
            'start_date'          => $start->toDateString(),
            'return_date'         => $return->toDateString(),
            'reason'              => 'Updated with medical certificate.',
            'parent_first_name'   => 'Rosa',
            'parent_last_name'    => 'Reyes',
            'parent_relationship' => 'mother',
            'parent_phone'        => '917-123-4567',
            'consent'             => '1',
        ])->assertRedirect(route('student.resubmit.done', $resubmitToken));

        $loa->refresh();
        $this->assertSame(ApprovalStageStatus::Pending, $loa->program_coordinator_status);
        $this->assertNull($loa->dept_head_status);

        // Step 1 -> 2 -> 3: Program Coordinator approves, then DTE DH approves, then SASO rejects
        $this->actingAs($beedPc)->post(route('staff.loa.approve', $loa))->assertRedirect();
        $this->assertSame(ApprovalStageStatus::Pending, $loa->fresh()->dept_head_status);
        Mail::assertSent(LoaStaffNotificationMail::class, fn ($m) => $m->hasTo($dteDh->email) && $m->loa->is($loa));

        $this->actingAs($dteDh)->post(route('staff.loa.approve', $loa))->assertRedirect();
        $this->assertSame(ApprovalStageStatus::Pending, $loa->fresh()->saso_status);

        $this->actingAs($saso)->post(route('staff.loa.reject', $loa), ['reason' => 'Clarify semester.'])->assertRedirect();
        $resubmitToken2 = $loa->fresh()->issueResubmitToken();

        // Resubmitting after SASO rejection keeps Program Coordinator AND DTE DH approved!
        $this->post(route('student.resubmit.store', $resubmitToken2), [
            'department_id'       => $this->dte->id,
            'program_id'          => $this->beed->id,
            'year_level'          => 'BEED-2nd',
            'academic_year'       => \App\Enums\AcademicSemester::yearOptions()[1],
            'semester'            => 'first',
            'start_date'          => $start->toDateString(),
            'return_date'         => $return->toDateString(),
            'reason'              => 'Clarified academic semester.',
            'parent_first_name'   => 'Rosa',
            'parent_last_name'    => 'Reyes',
            'parent_relationship' => 'mother',
            'parent_phone'        => '917-123-4567',
            'consent'             => '1',
        ])->assertRedirect(route('student.resubmit.done', $resubmitToken2));

        $loa->refresh();
        $this->assertSame(ApprovalStageStatus::Approved, $loa->program_coordinator_status);
        $this->assertSame(ApprovalStageStatus::Approved, $loa->dept_head_status);
        $this->assertSame(ApprovalStageStatus::Pending, $loa->saso_status);

        // Finish approval: SASO -> CD -> Approved
        $this->actingAs($saso)->post(route('staff.loa.approve', $loa))->assertRedirect();
        $this->actingAs($cd)->post(route('staff.loa.approve', $loa))->assertRedirect();

        $loa->refresh();
        $this->assertSame('approved', $loa->status);
        Mail::assertSent(LoaApprovedMail::class, fn ($m) => $m->hasTo('claudine.beed@evsu.edu.ph'));

        // Student extends approved Education leave -> starts at Program Coordinator again!
        [$extTok, $extPlain] = LoaAccessToken::issueForEmail('claudine.beed@evsu.edu.ph', [
            'student_id' => '2024-5001',
            'first_name' => 'Claudine',
            'last_name'  => 'Reyes',
        ], '127.0.0.1', ['purpose' => 'extension', 'parent_loa_id' => $loa->id]);
        $extTok->update(['otp_verified' => true]);

        $this->get(route('student.form.show', $extPlain))
            ->assertOk()
            ->assertSee('Program Coordinator, Department Head, SASO, and Campus Director');

        $this->post(route('student.form.store', $extPlain), [
            'start_date'          => $start->toDateString(),
            'return_date'         => $return->copy()->addMonths(2)->toDateString(),
            'reason'              => 'Need two more months for recovery.',
            'parent_first_name'   => 'Rosa',
            'parent_last_name'    => 'Reyes',
            'parent_relationship' => 'mother',
            'parent_phone'        => '917-123-4567',
            'consent'             => '1',
        ])->assertRedirect(route('student.form.submitted', $extPlain));

        $ext = LoaRequest::query()->where('is_extension', true)->where('student_id', '2024-5001')->firstOrFail();
        $this->assertSame(ApprovalStageStatus::Pending, $ext->program_coordinator_status);
        $this->assertNull($ext->dept_head_status);

        // BEED Program Coordinator can discontinue extension, cannot mark returned / encode
        $this->actingAs($beedPc)->get(route('staff.loa.encode.create'))->assertForbidden();
        $this->actingAs($beedPc)->post(route('staff.loa.returned', $loa))->assertForbidden();
        $this->actingAs($beedPc)->post(route('staff.loa.discontinue', $ext), ['reason' => 'Withdrawn by student.'])->assertRedirect();
        $this->assertSame('discontinued', $ext->fresh()->status);

        // Non-DTE LOA remains 3 stages and pipeline shows N/A for Program Coordinator once at SASO
        $dcsLoa = $this->createNonDteLoa('2024-6001', 'dcs@evsu.edu.ph');
        $dcsDh = User::factory()->create([
            'role'          => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
        ]);
        $dcsLoa->markApprovedBy($dcsDh);

        $this->assertSame(['dept_head', 'saso', 'campus_director'], $dcsLoa->approvalStageOrder());
        $this->actingAs($saso)
            ->get(route('staff.pipeline'))
            ->assertOk()
            ->assertSeeText('Program Coordinator Status')
            ->assertSeeText('N/A');
    }

    public function test_sequential_stage_visibility_hides_unreached_pending_and_upstream_rejections(): void
    {
        Mail::fake();

        $beedPc = User::factory()->create([
            'role'          => UserRole::ProgramCoordinator,
            'department_id' => $this->dte->id,
            'program_id'    => $this->beed->id,
        ]);
        $dteDh = User::factory()->create([
            'role'          => UserRole::DepartmentHead,
            'department_id' => $this->dte->id,
        ]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $cd   = User::factory()->create(['role' => UserRole::CampusDirector]);

        $loa = $this->createEducationLoa($this->beed, '2024-8811', 'seq.beed@evsu.edu.ph');

        // Stage 1 (Pending at Program Coordinator): only BEED PC sees it; DTE DH, SASO, CD do not
        $this->actingAs($beedPc)->get(route('staff.pipeline'))->assertOk()->assertSeeText($loa->control_number);
        foreach ([$dteDh, $saso, $cd] as $downstream) {
            $this->actingAs($downstream)->get(route('staff.pipeline'))->assertOk()->assertDontSeeText($loa->control_number);
            $this->actingAs($downstream)->get(route('staff.loa.show', $loa))->assertForbidden();
        }

        // Rejected at Stage 1 by PC: downstream stages still do not see the rejected application
        $this->actingAs($beedPc)->post(route('staff.loa.reject', $loa), ['reason' => 'Fix form.'])->assertRedirect();
        session()->forget('status');
        foreach ([$dteDh, $saso, $cd] as $downstream) {
            $this->actingAs($downstream)->get(route('staff.pipeline', ['status' => 'rejected']))->assertOk()->assertDontSeeText($loa->control_number);
            $this->actingAs($downstream)->get(route('staff.reports'))->assertOk()->assertDontSeeText($loa->control_number);
        }

        // Reopen and PC approves -> now visible to DTE DH (Stage 2), still hidden from SASO & CD
        $this->actingAs($beedPc)->post(route('staff.loa.reopen', $loa))->assertRedirect();
        $this->actingAs($beedPc)->post(route('staff.loa.approve', $loa))->assertRedirect();
        session()->forget('status');

        $this->actingAs($dteDh)->get(route('staff.pipeline'))->assertOk()->assertSeeText($loa->control_number);
        $this->actingAs($dteDh)->get(route('staff.loa.show', $loa))->assertOk();
        foreach ([$saso, $cd] as $downstream) {
            $this->actingAs($downstream)->get(route('staff.pipeline'))->assertOk()->assertDontSeeText($loa->control_number);
            $this->actingAs($downstream)->get(route('staff.loa.show', $loa))->assertForbidden();
        }

        // DTE DH approves -> now visible to SASO (Stage 3), still hidden from CD
        $this->actingAs($dteDh)->post(route('staff.loa.approve', $loa))->assertRedirect();
        session()->forget('status');
        $this->actingAs($saso)->get(route('staff.pipeline'))->assertOk()->assertSeeText($loa->control_number);
        $this->actingAs($saso)->get(route('staff.loa.show', $loa))->assertOk();
        $this->actingAs($cd)->get(route('staff.pipeline'))->assertOk()->assertDontSeeText($loa->control_number);
        $this->actingAs($cd)->get(route('staff.loa.show', $loa))->assertForbidden();

        // SASO approves -> now visible to Campus Director (Stage 4)
        $this->actingAs($saso)->post(route('staff.loa.approve', $loa))->assertRedirect();
        session()->forget('status');
        $this->actingAs($cd)->get(route('staff.pipeline'))->assertOk()->assertSeeText($loa->control_number);
        $this->actingAs($cd)->get(route('staff.loa.show', $loa))->assertOk();
    }

    public function test_saso_encoded_education_loa_populates_program_coordinator_approval_stage(): void
    {
        Mail::fake();

        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $beedPc = User::factory()->create([
            'role'          => UserRole::ProgramCoordinator,
            'department_id' => $this->dte->id,
            'program_id'    => $this->beed->id,
        ]);

        $this->actingAs($saso)->post(route('staff.loa.encode.store'), [
            'student_id'          => '2023-7770',
            'first_name'          => 'Nina',
            'last_name'           => 'Lopez',
            'email'               => 'nina.beed@evsu.edu.ph',
            'department_id'       => $this->dte->id,
            'program_id'          => $this->beed->id,
            'year_level'          => 'BEED-3rd',
            'academic_year'       => '2025-2026',
            'semester'            => 'first',
            'start_date'          => now()->subMonths(8)->toDateString(),
            'return_date'         => now()->subMonths(2)->toDateString(),
            'reason'              => 'Official historical Education LOA.',
            'parent_first_name'   => 'Maria',
            'parent_last_name'    => 'Lopez',
            'parent_relationship' => 'mother',
            'parent_phone'        => '917-555-7770',
        ])->assertRedirect();

        $encoded = LoaRequest::query()->where('student_id', '2023-7770')->firstOrFail();
        $this->assertSame(ApprovalStageStatus::Approved, $encoded->program_coordinator_status);
        $this->assertSame($beedPc->id, $encoded->program_coordinator_by);

        $this->actingAs($beedPc)
            ->get(route('staff.loa.show', $encoded))
            ->assertOk()
            ->assertSeeText('Program Coordinator');
    }

    public function test_seeded_program_coordinators_exist_for_all_dte_programs_with_default_password(): void
    {
        $expected = [
            'dte.beed.coord@evsu.edu.ph' => ['code' => 'BEED', 'name' => 'Glenda M. Barquin, Ph.D.'],
            'dte.bsed.math@evsu.edu.ph'  => ['code' => 'BSED-MATH', 'name' => 'Hyacinth T. Gallarde, MAEd'],
            'dte.bsed.sci@evsu.edu.ph'   => ['code' => 'BSED-SCI', 'name' => 'Kristine Lovele E. Navarrete, RMT, MATMRS'],
            'dte.bped@evsu.edu.ph'       => ['code' => 'BPED', 'name' => 'Guillermo M. Sodomia, Ed.D.'],
            'dte.btvted@evsu.edu.ph'     => ['code' => 'BTVTED', 'name' => 'Arnie M. Candiente, Ph.D.'],
        ];

        foreach ($expected as $email => $spec) {
            $user = User::query()->where('email', $email)->first();
            $this->assertNotNull($user, "Missing seeded coordinator {$email}");
            $this->assertSame(UserRole::ProgramCoordinator, $user->role);
            $this->assertSame($this->dte->id, $user->department_id);
            $this->assertSame($spec['code'], $user->program?->code);
            $this->assertSame($spec['name'], $user->name);
            $this->assertTrue(\Illuminate\Support\Facades\Hash::check('12345678', $user->password));
            $this->assertTrue($user->isActivated());
        }
    }

    private function createEducationLoa(Program $program, string $studentId, string $email): LoaRequest
    {
        $token = LoaAccessToken::create([
            'student_id'   => $studentId,
            'full_name'    => 'Edu Student',
            'email'        => $email,
            'token_hash'   => hash('sha256', Str::random(40)),
            'expires_at'   => now()->addHours(24),
            'otp_verified' => true,
        ]);

        $loa = LoaRequest::create([
            'loa_access_token_id'        => $token->id,
            'student_id'                 => $studentId,
            'full_name'                  => 'Edu Student',
            'email'                      => $email,
            'department_id'              => $this->dte->id,
            'program_id'                 => $program->id,
            'year_level'                 => $program->code . '-1st',
            'start_date'                 => now()->addDays(5)->toDateString(),
            'return_date'                => now()->addDays(60)->toDateString(),
            'reason'                     => 'Medical recovery.',
            'parent_full_name'           => 'Parent Edu',
            'parent_relationship'        => 'Mother',
            'parent_phone'               => '+639171234567',
            'status'                     => 'submitted',
            'submitted_at'               => now(),
            'program_coordinator_status' => ApprovalStageStatus::Pending,
        ]);
        $loa->assignControlNumber();
        $loa->save();

        return $loa->fresh();
    }

    private function createNonDteLoa(string $studentId, string $email): LoaRequest
    {
        $token = LoaAccessToken::create([
            'student_id'   => $studentId,
            'full_name'    => 'CS Student',
            'email'        => $email,
            'token_hash'   => hash('sha256', Str::random(40)),
            'expires_at'   => now()->addHours(24),
            'otp_verified' => true,
        ]);

        $loa = LoaRequest::create([
            'loa_access_token_id' => $token->id,
            'student_id'          => $studentId,
            'full_name'           => 'CS Student',
            'email'               => $email,
            'department_id'       => $this->dcs->id,
            'program_id'          => $this->bsit->id,
            'year_level'          => 'BSIT-1st',
            'start_date'          => now()->addDays(5)->toDateString(),
            'return_date'         => now()->addDays(60)->toDateString(),
            'reason'              => 'Medical recovery.',
            'parent_full_name'    => 'Parent CS',
            'parent_relationship' => 'Mother',
            'parent_phone'        => '+639171234567',
            'status'              => 'submitted',
            'submitted_at'        => now(),
            'dept_head_status'    => ApprovalStageStatus::Pending,
        ]);
        $loa->assignControlNumber();
        $loa->save();

        return $loa->fresh();
    }
}
