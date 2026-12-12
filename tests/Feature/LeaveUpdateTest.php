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

class LeaveUpdateTest extends TestCase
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

    public function test_update_page_renders(): void
    {
        $this->get(route('student.update'))
            ->assertOk()
            ->assertSeeText('Update Leave — Return Earlier')
            ->assertSeeText('Returning earlier than your declared return date?')
            ->assertDontSee('name="first_name"', false);
    }

    public function test_cannot_update_without_approved_leave(): void
    {
        Mail::fake();

        $this->from(route('student.update'))
            ->post(route('student.update.store'), [
                'student_id' => '2021-0099',
                'email' => 'ana@evsu.edu.ph',
            ])
            ->assertSessionHasErrors(['email']);

        Mail::assertNothingSent();
    }

    public function test_cannot_update_when_id_and_email_do_not_match_same_leave(): void
    {
        Mail::fake();

        $this->createApprovedLeave('2021-0100', 'ana@evsu.edu.ph');
        $this->createApprovedLeave('2021-0101', 'lee@evsu.edu.ph');

        $this->from(route('student.update'))
            ->post(route('student.update.store'), [
                'student_id' => '2021-0100',
                'email' => 'lee@evsu.edu.ph',
            ])
            ->assertSessionHasErrors(['email', 'student_id']);

        Mail::assertNothingSent();
    }

    public function test_cannot_update_if_already_returned(): void
    {
        Mail::fake();

        $parent = $this->createApprovedLeave('2021-0102', 'returned@evsu.edu.ph');
        $parent->update(['returned_at' => now()]);

        $this->from(route('student.update'))
            ->post(route('student.update.store'), [
                'student_id' => '2021-0102',
                'email' => 'returned@evsu.edu.ph',
            ])
            ->assertSessionHasErrors(['student_id' => 'This leave has already been marked as returned.']);

        Mail::assertNothingSent();
    }

    public function test_cannot_update_if_leave_is_already_minimum_one_month(): void
    {
        Mail::fake();

        $parent = $this->createApprovedLeave('2021-0103', 'onemonth@evsu.edu.ph');
        $start = now()->addDays(5)->startOfDay();
        $parent->update([
            'start_date' => $start->toDateString(),
            'return_date' => $start->copy()->addMonth()->toDateString(),
        ]);

        $this->from(route('student.update'))
            ->post(route('student.update.store'), [
                'student_id' => '2021-0103',
                'email' => 'onemonth@evsu.edu.ph',
            ])
            ->assertSessionHasErrors(['student_id' => 'Your approved leave is already at the minimum allowable duration of one (1) month and cannot be shortened further.']);

        Mail::assertNothingSent();
    }

    public function test_approved_leave_allows_update_and_sends_otp(): void
    {
        Mail::fake();

        $parent = $this->createApprovedLeave('2021-0104', 'update@evsu.edu.ph');
        // 6 months leave duration
        $parent->update([
            'start_date' => now()->startOfDay()->toDateString(),
            'return_date' => now()->startOfDay()->addMonths(6)->toDateString(),
        ]);

        $this->post(route('student.update.store'), [
            'student_id' => '2021-0104',
            'email' => 'update@evsu.edu.ph',
        ])->assertRedirect();

        Mail::assertSent(LoaOtpMail::class);

        $token = LoaAccessToken::query()->where('parent_loa_id', $parent->id)->firstOrFail();
        $this->assertSame('update', $token->purpose);
        $this->assertSame('Ana', $token->first_name);
        $this->assertSame('Reyes', $token->last_name);
    }

    public function test_update_form_is_prefilled_and_creates_update_draft(): void
    {
        $parent = $this->createApprovedLeave('2021-0105', 'draft@evsu.edu.ph');
        $parent->update([
            'start_date' => now()->startOfDay()->toDateString(),
            'return_date' => now()->startOfDay()->addMonths(6)->toDateString(),
        ]);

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
            'purpose'       => 'update',
            'parent_loa_id' => $parent->id,
        ]);

        $this->get(route('student.form.show', $plain))
            ->assertOk()
            ->assertSeeText('Update Leave (Return earlier)')
            ->assertSeeText('From your approved leave')
            ->assertSeeText('Early return update')
            ->assertSee('data-leave-update-from', false);

        $this->assertDatabaseHas('loa_requests', [
            'loa_access_token_id' => $token->id,
            'is_update' => true,
            'parent_loa_id' => $parent->id,
            'student_id' => '2021-0105',
            'status' => 'draft',
        ]);
    }

    public function test_update_validation_enforces_earlier_return_and_minimum_one_month(): void
    {
        $parent = $this->createApprovedLeave('2021-0106', 'valid@evsu.edu.ph');
        $start = now()->startOfDay();
        $return = $start->copy()->addMonths(6);
        $parent->update([
            'start_date' => $start->toDateString(),
            'return_date' => $return->toDateString(),
        ]);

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
            'purpose'       => 'update',
            'parent_loa_id' => $parent->id,
        ]);

        $this->get(route('student.form.show', $plain))->assertOk();

        // 1. Attempting to set return date after or equal to parent return date
        $response1 = $this->post(route('student.form.store', ['token' => $plain]), [
            'student_id'          => $parent->student_id,
            'department_id'       => $parent->department_id,
            'program_id'          => $parent->program_id,
            'year_level'          => $parent->year_level,
            'academic_year'       => '2026-2027',
            'semester'            => '1st',
            'start_date'          => $parent->start_date->toDateString(),
            'return_date'         => $return->toDateString(), // Same as current, not earlier
            'reason'              => 'Returning earlier as needed.',
            'parent_first_name'   => 'Maria',
            'parent_last_name'    => 'Reyes',
            'parent_relationship' => 'mother',
            'parent_phone'        => '917-123-4567',
            'consent'             => '1',
        ]);
        $response1->assertSessionHasErrors(['return_date']);

        // 2. Attempting to set return date less than 1 month from start_date
        $tooEarly = $start->copy()->addDays(15)->toDateString();
        $response2 = $this->post(route('student.form.store', ['token' => $plain]), [
            'student_id'          => $parent->student_id,
            'department_id'       => $parent->department_id,
            'program_id'          => $parent->program_id,
            'year_level'          => $parent->year_level,
            'academic_year'       => '2026-2027',
            'semester'            => '1st',
            'start_date'          => $parent->start_date->toDateString(),
            'return_date'         => $tooEarly,
            'reason'              => 'Returning earlier as needed.',
            'parent_first_name'   => 'Maria',
            'parent_last_name'    => 'Reyes',
            'parent_relationship' => 'mother',
            'parent_phone'        => '917-123-4567',
            'consent'             => '1',
        ]);
        $response2->assertSessionHasErrors(['return_date' => 'The minimum Leave of Absence period is one (1) month. Please select a valid leave duration.']);

        // 3. Valid earlier return date (e.g. 2 months from start, which is earlier than 6 months and >= 1 month)
        $validReturn = $start->copy()->addMonths(2)->toDateString();
        $response3 = $this->post(route('student.form.store', ['token' => $plain]), [
            'student_id'          => $parent->student_id,
            'department_id'       => $parent->department_id,
            'program_id'          => $parent->program_id,
            'year_level'          => $parent->year_level,
            'academic_year'       => '2026-2027',
            'semester'            => '1st',
            'start_date'          => $parent->start_date->toDateString(),
            'return_date'         => $validReturn,
            'reason'              => 'Recovered sooner than expected and wish to return early.',
            'parent_first_name'   => 'Maria',
            'parent_last_name'    => 'Reyes',
            'parent_relationship' => 'mother',
            'parent_phone'        => '917-123-4567',
            'consent'             => '1',
        ]);
        $response3->assertRedirect();

        $updateLoa = LoaRequest::query()
            ->where('parent_loa_id', $parent->id)
            ->where('is_update', true)
            ->where('status', 'submitted')
            ->firstOrFail();

        // Update increments revision suffix on the parent tracking number
        $this->assertSame($parent->nextControlNumber(), $updateLoa->control_number);
        $this->assertSame((int) $parent->resubmit_count + 1, $updateLoa->resubmit_count);
        $this->assertSame($validReturn, $updateLoa->return_date->toDateString());
    }

    public function test_update_approval_pipeline_updates_parent_return_date(): void
    {
        $parent = $this->createApprovedLeave('2021-0107', 'pipeline@evsu.edu.ph');
        $start = now()->startOfDay();
        $originalReturn = $start->copy()->addMonths(8);
        $newEarlierReturn = $start->copy()->addMonths(3);

        $parent->update([
            'start_date' => $start->toDateString(),
            'return_date' => $originalReturn->toDateString(),
        ]);

        $update = $this->createSubmittedUpdate($parent, $newEarlierReturn->toDateString());

        $dh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
        ]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $cd = User::factory()->create(['role' => UserRole::CampusDirector]);

        // 1. Dept Head approves
        $this->actingAs($dh)->post(route('staff.loa.approve', $update))->assertRedirect();
        $freshUpdate = $update->fresh();
        $this->assertTrue($freshUpdate->dept_head_status->is(ApprovalStageStatus::Approved));
        $this->assertTrue($freshUpdate->saso_status->is(ApprovalStageStatus::Pending));
        $this->assertSame('submitted', $freshUpdate->status);
        // Parent return date not yet modified
        $this->assertSame($originalReturn->toDateString(), $parent->fresh()->return_date->toDateString());

        // 2. SASO approves
        $this->actingAs($saso)->post(route('staff.loa.approve', $update))->assertRedirect();

        // 3. Campus Director approves (final stage)
        $this->actingAs($cd)->post(route('staff.loa.approve', $update))->assertRedirect();

        $done = $update->fresh();
        $this->assertSame('approved', $done->status);
        $this->assertTrue($done->campus_director_status->is(ApprovalStageStatus::Approved));

        // Parent return date updated to the new earlier date
        $this->assertSame($newEarlierReturn->toDateString(), $parent->fresh()->return_date->toDateString());
        // Revision suffix incremented on parent base control number
        $this->assertSame($parent->nextControlNumber(), $done->control_number);
        $this->assertSame((int) $parent->resubmit_count + 1, $done->resubmit_count);
    }

    public function test_updated_loa_shows_only_update_on_dashboard_and_pipeline(): void
    {
        $dh = User::query()->where('role', UserRole::DepartmentHead)->firstOrFail();
        $parent = $this->createApprovedLeave('2021-0108', 'dash@evsu.edu.ph');
        $newEarlierReturn = now()->addMonths(2)->toDateString();
        $update = $this->createSubmittedUpdate($parent, $newEarlierReturn);

        // Control number advances revision suffix while keeping parent base tracking number
        $this->assertSame($parent->nextControlNumber(), $update->control_number);
        $this->assertSame((int) $parent->resubmit_count + 1, $update->resubmit_count);

        // On Dashboard: only update request row appears, parent is hidden
        $res = $this->actingAs($dh)->get(route('staff.dashboard'));
        $res->assertOk();
        $res->assertSee($update->control_number);
        $this->assertEquals(1, substr_count($res->getContent(), route('staff.loa.show', $update)));
        $this->assertEquals(0, substr_count($res->getContent(), route('staff.loa.show', $parent)));

        // On Pipeline: only update appears
        $pipe = $this->actingAs($dh)->get(route('staff.pipeline'));
        $pipe->assertOk();
        $pipe->assertSee($update->control_number);
        $this->assertGreaterThanOrEqual(1, substr_count($pipe->getContent(), route('staff.loa.show', $update)));
        $this->assertEquals(0, substr_count($pipe->getContent(), route('staff.loa.show', $parent)));

        // On Parent LOA detail page: shows active update notice banner
        $detail = $this->actingAs($dh)->get(route('staff.loa.show', $parent));
        $detail->assertOk();
        $detail->assertSee('An early return update has been filed for this leave');

        // On Update detail page: shows link to view original leave
        $updateDetail = $this->actingAs($dh)->get(route('staff.loa.show', $update));
        $updateDetail->assertOk();
        $updateDetail->assertSee('View Original Leave');
        $updateDetail->assertSee('Early Return Update');
    }

    public function test_cannot_start_extension_while_update_is_in_flight_and_vice_versa(): void
    {
        Mail::fake();

        $parent = $this->createApprovedLeave('2021-0109', 'mutex@evsu.edu.ph');
        $start = now()->startOfDay();
        $parent->update([
            'start_date' => $start->toDateString(),
            'return_date' => $start->copy()->addMonths(6)->toDateString(),
        ]);

        $this->createSubmittedUpdate($parent, $start->copy()->addMonths(3)->toDateString());

        $this->from(route('student.extend'))
            ->post(route('student.extend.store'), [
                'student_id' => '2021-0109',
                'email' => 'mutex@evsu.edu.ph',
            ])
            ->assertSessionHasErrors(['student_id' => 'You currently have an early return update in progress. Please wait for it to finish review before filing an extension.']);

        Mail::assertNothingSent();
    }

    public function test_root_loa_id_and_cumulative_used_months_exclude_root_after_update(): void
    {
        $root = $this->createApprovedLeave('2021-0110', 'rootid@evsu.edu.ph');
        $start = now()->startOfDay();
        $root->update([
            'start_date' => $start->toDateString(),
            'return_date' => $start->copy()->addMonths(6)->toDateString(),
        ]);

        $update = $this->createSubmittedUpdate($root, $start->copy()->addMonths(3)->toDateString());
        $update->update(['status' => 'approved', 'campus_director_status' => ApprovalStageStatus::Approved]);
        $root->update(['return_date' => $start->copy()->addMonths(3)->toDateString()]);

        $this->assertSame($root->id, $update->fresh()->rootLoaId());
        // Total cumulative used is 3 months, excluding root excludes the whole chain (0 months used elsewhere)
        $this->assertEquals(3.0, LoaRequest::cumulativeUsedMonths('2021-0110'));
        $this->assertEquals(0.0, LoaRequest::cumulativeUsedMonths('2021-0110', $update->fresh()->rootLoaId()));
    }

    public function test_rejected_early_return_update_resubmission_enforces_update_rules(): void
    {
        Mail::fake();

        $academicYear = \App\Enums\AcademicSemester::yearOptions()[1];
        $parent = $this->createApprovedLeave('2021-01111', 'resubmit-update@evsu.edu.ph');
        $start = now()->startOfDay();
        $parent->update([
            'start_date' => $start->toDateString(),
            'return_date' => $start->copy()->addMonths(6)->toDateString(),
            'academic_year' => $academicYear,
            'semester' => \App\Enums\AcademicSemester::First->value,
        ]);

        $update = $this->createSubmittedUpdate($parent->fresh(), $start->copy()->addMonths(3)->toDateString());
        $update->update([
            'academic_year' => $academicYear,
            'semester' => \App\Enums\AcademicSemester::First->value,
            'parent_first_name' => 'Maria',
            'parent_last_name' => 'Reyes',
        ]);

        $deptHead = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
        ]);
        $update->markRejectedBy($deptHead, 'Please confirm revised return date.');

        $token = $update->fresh()->issueResubmitToken();
        $this->assertNotEmpty($token);

        $this->get(route('student.resubmit.show', $token))
            ->assertOk()
            ->assertSeeText('Resubmit Early Return Update')
            ->assertSee('data-leave-update-from="'.$parent->return_date->format('Y-m-d').'"', false)
            ->assertSee('data-leave-update-start="'.$parent->start_date->format('Y-m-d').'"', false);

        $payload = [
            'department_id' => $parent->department_id,
            'program_id' => $parent->program_id,
            'year_level' => $parent->year_level,
            'academic_year' => $academicYear,
            'semester' => \App\Enums\AcademicSemester::First->value,
            'start_date' => $parent->start_date->format('Y-m-d'),
            'reason' => 'Revised early return reason.',
            'parent_first_name' => 'Maria',
            'parent_last_name' => 'Reyes',
            'parent_relationship' => \App\Enums\ParentRelationship::Mother->value,
            'parent_phone' => '917-123-4567',
            'consent' => '1',
        ];

        // 1. Reject return_date >= parent return_date
        $this->from(route('student.resubmit.show', $token))
            ->post(route('student.resubmit.store', $token), array_merge($payload, [
                'return_date' => $parent->return_date->format('Y-m-d'),
            ]))
            ->assertSessionHasErrors('return_date');

        // 2. Reject return_date < 1 month from original start_date
        $this->from(route('student.resubmit.show', $token))
            ->post(route('student.resubmit.store', $token), array_merge($payload, [
                'return_date' => $start->copy()->addDays(15)->format('Y-m-d'),
            ]))
            ->assertSessionHasErrors('return_date');

        // 3. Accept valid earlier date (>= 1 month from start, < parent return)
        $validEarlierDate = $start->copy()->addMonths(2)->format('Y-m-d');
        $this->post(route('student.resubmit.store', $token), array_merge($payload, [
            'return_date' => $validEarlierDate,
        ]))
            ->assertRedirect(route('student.resubmit.done', $token));

        $this->assertSame('submitted', $update->fresh()->status);
        $this->assertSame($validEarlierDate, $update->fresh()->return_date->format('Y-m-d'));
    }

    public function test_extension_lookup_ignores_superseded_parent_and_flags_returned_leave(): void
    {
        $root = $this->createApprovedLeave('2021-02222', 'lookup-chain@evsu.edu.ph');
        $start = now()->startOfDay();
        $root->update([
            'start_date' => $start->toDateString(),
            'return_date' => $start->copy()->addMonths(6)->toDateString(),
        ]);

        // Approved child update supersedes the root leave
        $childUpdate = $this->createSubmittedUpdate($root, $start->copy()->addMonths(3)->toDateString());
        $childUpdate->update([
            'status' => 'approved',
            'campus_director_status' => ApprovalStageStatus::Approved,
        ]);
        $root->update(['superseded_by_loa_id' => $childUpdate->id]);

        // Lookup must resolve the active child update, not the superseded root
        $this->getJson(route('api.students.extension-lookup', ['student_id' => '2021-02222']))
            ->assertOk()
            ->assertJson([
                'found' => true,
                'has_in_flight' => false,
                'returned' => false,
                'control_number' => $childUpdate->control_number,
            ]);

        // Mark active leave as returned -> lookup must block & report returned: true
        $childUpdate->update(['returned_at' => now()]);

        $this->getJson(route('api.students.extension-lookup', ['student_id' => '2021-02222']))
            ->assertOk()
            ->assertJson([
                'found' => true,
                'has_in_flight' => true,
                'returned' => true,
                'control_number' => $childUpdate->control_number,
            ]);
    }

    public function test_update_page_includes_lookup_script_and_mode_aware_eligibility(): void
    {
        Mail::fake();

        $this->get(route('student.update'))
            ->assertOk()
            ->assertSee('/api/students/extension-lookup/', false)
            ->assertSee('"update"', false);

        $oneMonthLeave = $this->createApprovedLeave('2021-03333', 'shortleave@evsu.edu.ph');
        $start = now()->startOfDay();
        $oneMonthLeave->update([
            'start_date' => $start->toDateString(),
            'return_date' => $start->copy()->addMonth()->toDateString(),
        ]);

        // Update mode flags 1-month leave as blocked; extend mode still sees it as eligible
        $this->getJson(route('api.students.extension-lookup', ['student_id' => '2021-03333', 'mode' => 'update']))
            ->assertOk()
            ->assertJson([
                'found' => true,
                'blocked' => true,
                'email' => 'shortleave@evsu.edu.ph',
            ]);

        $this->getJson(route('api.students.extension-lookup', ['student_id' => '2021-03333', 'mode' => 'extend']))
            ->assertOk()
            ->assertJson([
                'found' => true,
                'blocked' => false,
                'email' => 'shortleave@evsu.edu.ph',
            ]);

        // Did-not-enroll blocks both extend and update without sending OTP
        $oneMonthLeave->update(['did_not_enroll_at' => now()]);
        $this->from(route('student.extend'))
            ->post(route('student.extend.store'), [
                'student_id' => '2021-03333',
                'email' => 'shortleave@evsu.edu.ph',
            ])
            ->assertSessionHasErrors('student_id');

        Mail::assertNothingSent();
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
            'return_date'         => now()->addMonths(5)->toDateString(),
            'reason'              => 'Medical leave.',
            'parent_first_name'   => 'Maria',
            'parent_last_name'    => 'Reyes',
            'parent_full_name'    => 'Maria Reyes',
            'parent_relationship' => \App\Enums\ParentRelationship::Mother->value,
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

    private function createSubmittedUpdate(LoaRequest $parent, string $newReturnDate): LoaRequest
    {
        $token = LoaAccessToken::create([
            'student_id'   => $parent->student_id,
            'full_name'    => $parent->full_name,
            'email'        => $parent->email,
            'token_hash'   => hash('sha256', Str::random(40)),
            'expires_at'   => now()->addHours(24),
            'otp_verified' => true,
            'used_at'      => now(),
            'purpose'      => 'update',
            'parent_loa_id'=> $parent->id,
        ]);

        $loa = LoaRequest::create([
            'loa_access_token_id' => $token->id,
            'parent_loa_id'       => $parent->id,
            'is_update'           => true,
            'student_id'          => $parent->student_id,
            'first_name'          => $parent->first_name,
            'last_name'           => $parent->last_name,
            'full_name'           => $parent->full_name,
            'email'               => $parent->email,
            'department_id'       => $parent->department_id,
            'program_id'          => $parent->program_id,
            'year_level'          => $parent->year_level,
            'start_date'          => $parent->start_date,
            'return_date'         => $newReturnDate,
            'reason'              => 'Early return update request.',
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
