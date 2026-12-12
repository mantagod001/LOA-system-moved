<?php

namespace Tests\Feature;

use App\Enums\ApprovalStageStatus;
use App\Enums\UserRole;
use App\Mail\LoaOtpMail;
use App\Models\Department;
use App\Models\LoaAccessToken;
use App\Models\LoaRequest;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class LeaveExtensionTest extends TestCase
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

    public function test_extend_page_renders(): void
    {
        $this->get(route('student.extend'))
            ->assertOk()
            ->assertSeeText('Extend an approved leave')
            ->assertDontSee('name="first_name"', false)
            ->assertDontSeeText('First name');
    }

    public function test_cannot_extend_without_approved_leave(): void
    {
        Mail::fake();

        $this->from(route('student.extend'))
            ->post(route('student.extend.store'), [
                'student_id' => '2021-0099',
                'email' => 'ana@evsu.edu.ph',
            ])
            ->assertSessionHasErrors(['email']);

        Mail::assertNothingSent();
    }

    public function test_cannot_extend_when_id_and_email_do_not_match_same_leave(): void
    {
        Mail::fake();

        $this->createApprovedLeave('2021-0100', 'ana@evsu.edu.ph');
        $this->createApprovedLeave('2021-0101', 'lee@evsu.edu.ph');

        $this->from(route('student.extend'))
            ->post(route('student.extend.store'), [
                'student_id' => '2021-0100',
                'email' => 'lee@evsu.edu.ph',
            ])
            ->assertSessionHasErrors(['email', 'student_id']);

        Mail::assertNothingSent();
    }

    public function test_approved_leave_blocks_new_request_and_allows_extension(): void
    {
        Mail::fake();

        $parent = $this->createApprovedLeave('2021-0100', 'ana@evsu.edu.ph');

        \App\Models\StudentWhitelist::query()->create([
            'student_id'  => '2021-0100',
            'first_name'  => 'Ana',
            'middle_name' => null,
            'last_name'   => 'Reyes',
        ]);

        $this->from(route('student.identity'))
            ->post(route('student.identity.store'), [
                'student_id' => '2021-0100',
                'first_name' => 'Ana',
                'last_name'  => 'Reyes',
            ])
            ->assertSessionHasErrors(['student_id']);

        $this->post(route('student.extend.store'), [
            'student_id' => '2021-0100',
            'email' => 'ana@evsu.edu.ph',
        ])->assertRedirect();

        Mail::assertSent(LoaOtpMail::class);

        $token = LoaAccessToken::query()->where('parent_loa_id', $parent->id)->firstOrFail();
        $this->assertSame('extension', $token->purpose);
        $this->assertSame('Ana', $token->first_name);
        $this->assertSame('Reyes', $token->last_name);
    }

    public function test_extension_form_is_prefilled_and_locks_identity(): void
    {
        $parent = $this->createApprovedLeave('2021-0500', 'mia@evsu.edu.ph');
        $plain = Str::random(40);

        $token = LoaAccessToken::create([
            'student_id'    => $parent->student_id,
            'full_name'     => $parent->full_name,
            'first_name'    => $parent->first_name,
            'last_name'     => $parent->last_name,
            'email'         => $parent->email,
            'token_hash'    => LoaAccessToken::hashPlainToken($plain),
            'expires_at'    => now()->addHours(24),
            'otp_verified'  => true,
            'purpose'       => 'extension',
            'parent_loa_id' => $parent->id,
        ]);

        $this->get(route('student.form.show', $plain))
            ->assertOk()
            ->assertSeeText('From your approved leave')
            ->assertSeeText('Ana Reyes')
            ->assertSeeText('2021-0500')
            ->assertSee('name="student_id"', false)
            ->assertDontSee('id="first_name"', false)
            ->assertDontSee('data-department-filter', false)
            ->assertSee('value="917-123-4567"', false);

        $this->assertDatabaseHas('loa_requests', [
            'loa_access_token_id' => $token->id,
            'is_extension' => true,
            'parent_loa_id' => $parent->id,
            'student_id' => '2021-0500',
            'status' => 'draft',
        ]);
    }

    public function test_expired_extension_form_link_returns_to_extend_page(): void
    {
        $plain = Str::random(40);

        LoaAccessToken::create([
            'student_id'   => '2021-0600',
            'full_name'    => 'Ana Reyes',
            'email'        => 'ana@evsu.edu.ph',
            'token_hash'   => LoaAccessToken::hashPlainToken($plain),
            'expires_at'   => now()->subHour(),
            'otp_verified' => true,
            'purpose'      => 'extension',
        ]);

        $response = $this->get(route('student.form.show', $plain));
        $response->assertRedirect(route('student.extend'));

        $this->followRedirects($response)
            ->assertOk()
            ->assertSeeText('expired after one day')
            ->assertSeeText('What to do next');
    }

    public function test_saso_cannot_approve_extension_before_department_head(): void
    {
        $parent = $this->createApprovedLeave('2021-0300', 'lee@evsu.edu.ph');
        $extension = $this->createSubmittedExtension($parent);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $this->actingAs($saso)
            ->post(route('staff.loa.approve', $extension))
            ->assertForbidden();
    }

    public function test_extension_runs_three_campus_steps(): void
    {
        $parent = $this->createApprovedLeave('2021-0400', 'mia@evsu.edu.ph');
        $extension = $this->createSubmittedExtension($parent);

        $dh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
        ]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $cd = User::factory()->create(['role' => UserRole::CampusDirector]);

        $this->actingAs($dh)->post(route('staff.loa.approve', $extension))->assertRedirect();

        $fresh = $extension->fresh();
        $this->assertTrue($fresh->dept_head_status->is(ApprovalStageStatus::Approved));
        $this->assertTrue($fresh->saso_status->is(ApprovalStageStatus::Pending));
        $this->assertSame('submitted', $fresh->status);

        $this->actingAs($saso)->post(route('staff.loa.approve', $extension))->assertRedirect();
        $this->actingAs($cd)->post(route('staff.loa.approve', $extension))->assertRedirect();

        $done = $extension->fresh();
        $this->assertSame('approved', $done->status);
        $this->assertTrue($done->campus_director_status->is(ApprovalStageStatus::Approved));
        // Increments revision suffix on the parent tracking number
        $this->assertSame($parent->nextControlNumber(), $done->control_number);
        $this->assertSame((int) $parent->resubmit_count + 1, $done->resubmit_count);
    }

    private function createSubmittedLeave(): LoaRequest
    {
        $token = LoaAccessToken::create([
            'student_id'   => fake()->numerify('####-####'),
            'full_name'    => fake()->name(),
            'email'        => fake()->unique()->safeEmail(),
            'token_hash'   => hash('sha256', Str::random(40)),
            'expires_at'   => now()->addHours(24),
            'otp_verified' => true,
            'purpose'      => 'leave',
        ]);

        $loa = LoaRequest::create([
            'loa_access_token_id' => $token->id,
            'student_id'          => $token->student_id,
            'full_name'           => $token->full_name,
            'email'               => $token->email,
            'department_id'       => $this->dcs->id,
            'program_id'          => $this->bsit->id,
            'year_level'          => 'BSIT-1st',
            'start_date'          => now()->addDays(5)->toDateString(),
            'return_date'         => now()->addDays(60)->toDateString(),
            'reason'              => fake()->paragraph(),
            'parent_full_name'    => fake()->name(),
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

    public function test_extended_loa_shows_only_extension_on_dashboard_and_pipeline_no_duplicates(): void
    {
        $dh = User::query()->where('role', UserRole::DepartmentHead)->firstOrFail();
        $parent = $this->createApprovedLeave('2021-0200', 'student200@evsu.edu.ph');
        $ext = $this->createSubmittedExtension($parent);

        // Child extension increments the parent tracking number revision suffix
        $this->assertSame($parent->nextControlNumber(), $ext->control_number);
        $this->assertSame((int) $parent->resubmit_count + 1, $ext->resubmit_count);

        // On Dashboard: only extension row appears, parent LOA is excluded
        $res = $this->actingAs($dh)->get(route('staff.dashboard'));
        $res->assertOk();
        $res->assertSee($ext->control_number);
        $res->assertSee('Extension');
        $this->assertEquals(1, substr_count($res->getContent(), route('staff.loa.show', $ext)));
        $this->assertEquals(0, substr_count($res->getContent(), route('staff.loa.show', $parent)));

        // On Pipeline: only extension appears, parent LOA is excluded
        $pipe = $this->actingAs($dh)->get(route('staff.pipeline'));
        $pipe->assertOk();
        $pipe->assertSee($ext->control_number);
        $pipe->assertSee('Extension');
        $this->assertGreaterThanOrEqual(1, substr_count($pipe->getContent(), route('staff.loa.show', $ext)));
        $this->assertEquals(0, substr_count($pipe->getContent(), route('staff.loa.show', $parent)));

        // On Parent LOA detail page: shows extension notice banner
        $detail = $this->actingAs($dh)->get(route('staff.loa.show', $parent));
        $detail->assertOk();
        $detail->assertSee('An extension request has been filed for this leave');
        $detail->assertSee($ext->control_number);

        // On Extension detail page: shows link to view original leave
        $extDetail = $this->actingAs($dh)->get(route('staff.loa.show', $ext));
        $extDetail->assertOk();
        $extDetail->assertSee('View Original Leave');
        $extDetail->assertSee($parent->control_number);
    }

    public function test_extension_lookup_api_returns_approved_leave_and_locks_email(): void
    {
        $parent = $this->createApprovedLeave('2021-0205', 'verified205@evsu.edu.ph');

        $res = $this->getJson(route('api.students.extension-lookup', ['student_id' => '2021-0205']));
        $res->assertOk();
        $res->assertJson([
            'found'          => true,
            'student_id'     => '2021-0205',
            'email'          => 'verified205@evsu.edu.ph',
            'control_number' => $parent->control_number,
        ]);
    }

    public function test_extension_submission_enforces_approved_leave_email(): void
    {
        Mail::fake();

        $parent = $this->createApprovedLeave('2021-0206', 'owner206@evsu.edu.ph');

        // Submitting with matching student ID even without typing email resolves the approved email
        $res = $this->post(route('student.extend.store'), [
            'student_id' => '2021-0206',
        ]);
        $res->assertRedirect();

        Mail::assertSent(LoaOtpMail::class, function ($mail) {
            return $mail->hasTo('owner206@evsu.edu.ph');
        });
    }

    public function test_extension_requires_minimum_one_month_duration(): void
    {
        $parent = $this->createApprovedLeave('2021-0301', 'min1mo@gmail.com');
        $parent->update([
            'start_date' => now()->toDateString(),
            'return_date' => now()->addMonths(3)->toDateString(),
        ]);

        $plain = Str::random(40);
        $token = LoaAccessToken::create([
            'student_id'   => $parent->student_id,
            'full_name'    => $parent->full_name,
            'email'        => $parent->email,
            'token_hash'   => hash('sha256', $plain),
            'expires_at'   => now()->addHours(24),
            'otp_verified' => true,
            'purpose'      => 'extension',
            'parent_loa_id'=> $parent->id,
        ]);

        $this->get(route('student.form.show', ['token' => $plain]))->assertOk();

        // Attempting to extend by only 5 days (less than 1 month)
        $invalidReturn = $parent->return_date->copy()->addDays(5)->toDateString();

        $response = $this->post(route('student.form.store', ['token' => $plain]), [
            'student_id'          => $parent->student_id,
            'department_id'       => $parent->department_id,
            'program_id'          => $parent->program_id,
            'year_level'          => $parent->year_level,
            'academic_year'       => '2026-2027',
            'semester'            => '1st',
            'start_date'          => $parent->start_date->toDateString(),
            'return_date'         => $invalidReturn,
            'reason'              => 'Need a few more days.',
            'parent_first_name'   => 'Juan',
            'parent_last_name'    => 'Dela Cruz',
            'parent_relationship' => 'father',
            'parent_phone'        => '917-123-4567',
            'consent'             => '1',
        ]);

        $response->assertSessionHasErrors(['return_date' => 'The minimum Leave of Absence period is one (1) month. Please select a valid leave duration.']);
    }

    public function test_extension_cannot_exceed_twelve_months_total_duration(): void
    {
        $parent = $this->createApprovedLeave('2021-0302', 'max12mo@gmail.com');
        $parent->update([
            'start_date' => now()->toDateString(),
            'return_date' => now()->addMonths(6)->toDateString(),
        ]);

        $plain = Str::random(40);
        $token = LoaAccessToken::create([
            'student_id'   => $parent->student_id,
            'full_name'    => $parent->full_name,
            'email'        => $parent->email,
            'token_hash'   => hash('sha256', $plain),
            'expires_at'   => now()->addHours(24),
            'otp_verified' => true,
            'purpose'      => 'extension',
            'parent_loa_id'=> $parent->id,
        ]);

        $this->get(route('student.form.show', ['token' => $plain]))->assertOk();

        // Attempting to extend to 15 months from original start date
        $invalidReturn = $parent->start_date->copy()->addMonths(15)->toDateString();

        $response = $this->post(route('student.form.store', ['token' => $plain]), [
            'student_id'          => $parent->student_id,
            'department_id'       => $parent->department_id,
            'program_id'          => $parent->program_id,
            'year_level'          => $parent->year_level,
            'academic_year'       => '2026-2027',
            'semester'            => '1st',
            'start_date'          => $parent->start_date->toDateString(),
            'return_date'         => $invalidReturn,
            'reason'              => 'Need extended leave beyond one year.',
            'parent_first_name'   => 'Juan',
            'parent_last_name'    => 'Dela Cruz',
            'parent_relationship' => 'father',
            'parent_phone'        => '917-123-4567',
            'consent'             => '1',
        ]);

        $response->assertSessionHasErrors(['return_date' => 'The total Leave of Absence period cannot exceed one (1) year (12 months) from the original start date.']);
    }

    public function test_retaining_original_control_number_on_extension_submission(): void
    {
        $parent = $this->createApprovedLeave('2021-0303', 'samenum@gmail.com');

        $plain = Str::random(40);
        $token = LoaAccessToken::create([
            'student_id'   => $parent->student_id,
            'full_name'    => $parent->full_name,
            'email'        => $parent->email,
            'token_hash'   => hash('sha256', $plain),
            'expires_at'   => now()->addHours(24),
            'otp_verified' => true,
            'purpose'      => 'extension',
            'parent_loa_id'=> $parent->id,
        ]);

        $this->get(route('student.form.show', ['token' => $plain]))->assertOk();

        // Valid extension: 2 months after current return, within 12 months total
        $validReturn = $parent->return_date->copy()->addMonths(2)->toDateString();

        $response = $this->post(route('student.form.store', ['token' => $plain]), [
            'student_id'          => $parent->student_id,
            'department_id'       => $parent->department_id,
            'program_id'          => $parent->program_id,
            'year_level'          => $parent->year_level,
            'academic_year'       => '2026-2027',
            'semester'            => '1st',
            'start_date'          => $parent->start_date->toDateString(),
            'return_date'         => $validReturn,
            'reason'              => 'Need 2 more months for recovery.',
            'parent_first_name'   => 'Juan',
            'parent_last_name'    => 'Dela Cruz',
            'parent_relationship' => 'father',
            'parent_phone'        => '917-123-4567',
            'consent'             => '1',
        ]);

        $response->assertRedirect(route('student.form.submitted', ['token' => $plain]));

        $extension = LoaRequest::query()->where('parent_loa_id', $parent->id)->firstOrFail();
        // Child extension advances revision suffix while keeping original base tracking number
        $this->assertSame($parent->nextControlNumber(), $extension->control_number);
        $this->assertSame(1, $extension->resubmit_count);
    }

    public function test_reaching_twelve_months_blocks_extension_request(): void
    {
        $parent = $this->createApprovedLeave('2021-0304', 'twelve@gmail.com');
        // Set parent to full 12 months
        $parent->update([
            'start_date'  => now()->subMonths(12)->toDateString(),
            'return_date' => now()->toDateString(),
        ]);

        $response = $this->from(route('student.extend'))->post(route('student.extend.store'), [
            'student_id' => '2021-0304',
            'email'      => 'twelve@gmail.com',
        ]);

        $response->assertSessionHasErrors(['student_id' => 'You have reached the maximum allowable Leave of Absence duration of one (1) academic year (12 months).']);
    }

    private function createApprovedLeave(string $studentId, string $email): LoaRequest
    {
        $token = LoaAccessToken::create([
            'student_id'   => $studentId,
            'full_name'    => 'Ana Reyes',
            'first_name'   => 'Ana',
            'last_name'    => 'Reyes',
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
            'first_name'          => 'Ana',
            'last_name'           => 'Reyes',
            'full_name'           => 'Ana Reyes',
            'email'               => $email,
            'department_id'       => $this->dcs->id,
            'program_id'          => $this->bsit->id,
            'year_level'          => 'BSIT-1st',
            'start_date'          => now()->subMonth()->toDateString(),
            'return_date'         => now()->addMonths(2)->toDateString(),
            'reason'              => 'Medical treatment.',
            'parent_first_name'   => 'Maria',
            'parent_last_name'    => 'Reyes',
            'parent_full_name'    => 'Maria Reyes',
            'parent_relationship' => 'Mother',
            'parent_phone'        => '+639171234567',
            'status'              => 'approved',
            'submitted_at'        => now()->subMonth(),
            'dept_head_status'    => ApprovalStageStatus::Approved,
            'saso_status'         => ApprovalStageStatus::Approved,
            'campus_director_status' => ApprovalStageStatus::Approved,
        ]);
        $loa->assignControlNumber();
        $loa->save();

        return $loa->fresh();
    }

    private function createSubmittedExtension(LoaRequest $parent): LoaRequest
    {
        $token = LoaAccessToken::create([
            'student_id'   => $parent->student_id,
            'full_name'    => $parent->full_name,
            'email'        => $parent->email,
            'token_hash'   => hash('sha256', Str::random(40)),
            'expires_at'   => now()->addHours(24),
            'otp_verified' => true,
            'used_at'      => now(),
            'purpose'      => 'extension',
            'parent_loa_id'=> $parent->id,
        ]);

        $loa = LoaRequest::create([
            'loa_access_token_id' => $token->id,
            'parent_loa_id'       => $parent->id,
            'is_extension'        => true,
            'student_id'          => $parent->student_id,
            'first_name'          => $parent->first_name,
            'last_name'           => $parent->last_name,
            'full_name'           => $parent->full_name,
            'email'               => $parent->email,
            'department_id'       => $parent->department_id,
            'program_id'          => $parent->program_id,
            'year_level'          => $parent->year_level,
            'start_date'          => $parent->start_date,
            'return_date'         => $parent->return_date->copy()->addMonths(6)->toDateString(),
            'reason'              => 'Need additional recovery time.',
            'parent_full_name'    => $parent->parent_full_name,
            'parent_relationship' => $parent->parent_relationship,
            'parent_phone'        => $parent->parent_phone,
            'status'              => 'submitted',
            'submitted_at'        => now(),
            'dept_head_status'    => ApprovalStageStatus::Pending,
        ]);
        $loa->assignControlNumber();
        $loa->save();

        return $loa->fresh();
    }
}
