<?php

namespace Tests\Feature;

use App\Enums\AcademicSemester;
use App\Enums\ApprovalStageStatus;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\LoaAccessToken;
use App\Models\LoaRequest;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LeaveOverdueTest extends TestCase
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

    public function test_approved_leave_past_return_date_is_overdue(): void
    {
        $loa = $this->createApprovedLeave(now()->subDay()->toDateString());

        $this->assertTrue($loa->isOverdue());
        $this->assertGreaterThan(0, $loa->daysOverdue());
    }

    public function test_future_return_date_is_not_overdue(): void
    {
        $loa = $this->createApprovedLeave(now()->addMonth()->toDateString());

        $this->assertFalse($loa->isOverdue());
    }

    public function test_parent_is_not_overdue_when_extension_is_approved(): void
    {
        $parent = $this->createApprovedLeave(now()->subDay()->toDateString());
        $this->createApprovedExtension($parent, now()->addMonth()->toDateString());

        $this->assertFalse($parent->fresh()->isOverdue());
    }

    public function test_dashboard_lists_overdue_and_staff_can_mark_returned(): void
    {
        $loa = $this->createApprovedLeave(now()->subDays(3)->toDateString());
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $this->actingAs($saso)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSeeText('Exceeded leaves')
            ->assertSeeText($loa->control_number)
            ->assertSeeText('Expected return date has passed');

        $this->actingAs($saso)
            ->get(route('staff.dashboard', ['status' => 'overdue']))
            ->assertOk()
            ->assertSeeText($loa->control_number);

        $this->actingAs($saso)
            ->post(route('staff.loa.returned', $loa))
            ->assertRedirect(route('staff.loa.show', $loa));

        $fresh = $loa->fresh();
        $this->assertNotNull($fresh->returned_at);
        $this->assertSame($saso->id, $fresh->returned_by);
        $this->assertFalse($fresh->isOverdue());

        $this->actingAs($saso)
            ->get(route('staff.loa.show', $loa))
            ->assertOk()
            ->assertSeeText('Marked as returned');

        $this->actingAs($saso)
            ->get(route('staff.dashboard', ['status' => 'overdue']))
            ->assertOk()
            ->assertDontSeeText($loa->control_number, false);
    }

    public function test_department_head_cannot_mark_other_dept_returned(): void
    {
        $loa = $this->createApprovedLeave(now()->subDay()->toDateString());
        $dte = Department::query()->where('code', 'DTE')->firstOrFail();
        $otherDh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $dte->id,
        ]);

        $this->actingAs($otherDh)
            ->post(route('staff.loa.returned', $loa))
            ->assertForbidden();
    }

    public function test_only_saso_can_mark_returned_and_see_button(): void
    {
        $loa = $this->createApprovedLeave(now()->subDay()->toDateString());

        $sameDeptDh = User::factory()->create([
            'role' => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
        ]);
        $cd = User::factory()->create(['role' => UserRole::CampusDirector]);
        $registrar = User::factory()->create(['role' => UserRole::Registrar]);
        $guidance = User::factory()->create(['role' => UserRole::Guidance]);
        $admin = User::factory()->create(['role' => UserRole::Administrator]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        foreach ([$sameDeptDh, $cd, $registrar, $guidance, $admin] as $otherStaff) {
            $this->actingAs($otherStaff)
                ->get(route('staff.loa.show', $loa))
                ->assertOk()
                ->assertDontSeeText('Mark student as returned');

            $this->actingAs($otherStaff)
                ->post(route('staff.loa.returned', $loa))
                ->assertForbidden();
        }

        $this->actingAs($saso)
            ->get(route('staff.loa.show', $loa))
            ->assertOk()
            ->assertSeeText('Mark student as returned');

        $this->actingAs($saso)
            ->post(route('staff.loa.returned', $loa))
            ->assertRedirect(route('staff.loa.show', $loa));

        $this->assertNotNull($loa->fresh()->returned_at);

        $unreturned = $this->createApprovedLeave(now()->addMonth()->toDateString());

        $this->actingAs($saso)
            ->get(route('staff.dashboard', ['status' => 'returned']))
            ->assertOk()
            ->assertSeeText($loa->control_number)
            ->assertDontSeeText($unreturned->control_number);

        $this->actingAs($saso)
            ->get(route('staff.pipeline', ['status' => 'returned']))
            ->assertOk()
            ->assertSeeText($loa->control_number)
            ->assertDontSeeText($unreturned->control_number);
    }

    public function test_student_status_shows_overdue_notice(): void
    {
        $loa = $this->createApprovedLeave(now()->subDay()->toDateString());

        $this->post(route('student.status'), [
            'control_number' => $loa->control_number,
            'student_id' => $loa->student_id,
        ])->assertOk()
            ->assertSeeText('Expected return date has passed');
    }

    public function test_staff_can_record_did_not_enroll_for_return_semester(): void
    {
        $loa = $this->createApprovedLeave(now()->subDays(3)->toDateString());
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $term = $loa->expectedReturnTerm();

        $this->actingAs($saso)
            ->get(route('staff.loa.show', $loa))
            ->assertOk()
            ->assertSeeText('Did not enroll this semester');

        $this->actingAs($saso)
            ->post(route('staff.loa.did-not-enroll', $loa), [
                'academic_year' => $term['year'],
                'semester' => $term['semester']->value,
            ])
            ->assertRedirect(route('staff.loa.show', $loa));

        $fresh = $loa->fresh();
        $this->assertTrue($fresh->didNotEnroll());
        $this->assertFalse($fresh->isOverdue());
        $this->assertSame($saso->id, $fresh->did_not_enroll_by);
        $this->assertSame($term['year'], $fresh->did_not_enroll_academic_year);
        $this->assertSame($term['semester'], $fresh->did_not_enroll_semester);

        $this->actingAs($saso)
            ->get(route('staff.loa.show', $loa))
            ->assertOk()
            ->assertSeeText('Did not enroll')
            ->assertSeeText($fresh->didNotEnrollTermLabel());

        $this->actingAs($saso)
            ->get(route('staff.dashboard', ['status' => 'did_not_enroll']))
            ->assertOk()
            ->assertSeeText($loa->control_number);

        $this->actingAs($saso)
            ->get(route('staff.dashboard', ['status' => 'overdue']))
            ->assertOk()
            ->assertDontSeeText($loa->control_number, false);

        $this->post(route('student.status'), [
            'control_number' => $loa->control_number,
            'student_id' => $loa->student_id,
        ])->assertOk()
            ->assertSeeText('Did not enroll')
            ->assertSeeText($fresh->didNotEnrollTermLabel());
    }

    public function test_cannot_record_did_not_enroll_before_return_date(): void
    {
        $loa = $this->createApprovedLeave(now()->addMonth()->toDateString());
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $this->actingAs($saso)
            ->post(route('staff.loa.did-not-enroll', $loa), [
                'academic_year' => '2026-2027',
                'semester' => AcademicSemester::First->value,
            ])
            ->assertForbidden();
    }

    public function test_only_saso_can_record_did_not_enroll_and_see_button(): void
    {
        $loa = $this->createApprovedLeave(now()->subDay()->toDateString());
        $dcsDh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $cd = User::factory()->create(['role' => UserRole::CampusDirector]);
        $registrar = User::factory()->create(['role' => UserRole::Registrar]);
        $guidance = User::factory()->create(['role' => UserRole::Guidance]);
        $admin = User::factory()->create(['role' => UserRole::Administrator]);

        foreach ([$dcsDh, $cd, $registrar, $guidance, $admin] as $other) {
            $this->actingAs($other)
                ->get(route('staff.loa.show', $loa))
                ->assertOk()
                ->assertDontSeeText('Did not enroll this semester');

            $this->actingAs($other)
                ->post(route('staff.loa.did-not-enroll', $loa), [
                    'academic_year' => '2026-2027',
                    'semester' => AcademicSemester::First->value,
                ])
                ->assertForbidden();
        }
    }

    public function test_cannot_discontinue_once_student_is_marked_returned(): void
    {
        $loa = $this->createApprovedLeave(now()->subDay()->toDateString());
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $dcsDh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);

        $loa->markReturned($saso);

        foreach ([$saso, $dcsDh] as $staff) {
            $this->actingAs($staff)
                ->get(route('staff.loa.show', $loa))
                ->assertOk()
                ->assertDontSeeText('Mark as Discontinued');

            $this->actingAs($staff)
                ->post(route('staff.loa.discontinue', $loa), [
                    'reason' => 'Too late to discontinue.',
                ])
                ->assertForbidden();
        }
    }

    public function test_saso_cannot_mark_returned_before_expected_return_date_and_sees_cancel_leave_instead(): void
    {
        $returnDate = now()->addMonth();
        $loa = $this->createApprovedLeave($returnDate->toDateString());
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $this->actingAs($saso)
            ->get(route('staff.loa.show', $loa))
            ->assertOk()
            ->assertDontSeeText('Mark student as returned')
            ->assertDontSeeText('Mark as Discontinued')
            ->assertSeeText('Cancel Leave')
            ->assertSeeText('Mark as returned unlocks on ' . $returnDate->format('M j, Y'));

        $this->actingAs($saso)
            ->post(route('staff.loa.returned', $loa))
            ->assertForbidden();

        $this->assertNull($loa->fresh()->returned_at);

        // Clicking Cancel Leave triggers discontinuation
        $this->actingAs($saso)
            ->post(route('staff.loa.discontinue', $loa), [
                'reason' => 'Student cancelled leave before returning.',
            ])
            ->assertRedirect(route('staff.loa.show', $loa));

        $this->assertSame('discontinued', $loa->fresh()->status);
    }

    public function test_saso_can_mark_returned_on_expected_return_date(): void
    {
        $loa = $this->createApprovedLeave(now()->toDateString());
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        $this->actingAs($saso)
            ->get(route('staff.loa.show', $loa))
            ->assertOk()
            ->assertSeeText('Mark student as returned')
            ->assertDontSeeText('Cancel Leave');

        $this->actingAs($saso)
            ->post(route('staff.loa.returned', $loa))
            ->assertRedirect(route('staff.loa.show', $loa));

        $this->assertNotNull($loa->fresh()->returned_at);
    }

    private function createApprovedLeave(string $returnDate): LoaRequest
    {
        $token = LoaAccessToken::create([
            'student_id'   => fake()->numerify('####-####'),
            'full_name'    => 'Ana Reyes',
            'email'        => fake()->unique()->safeEmail(),
            'token_hash'   => hash('sha256', Str::random(40)),
            'expires_at'   => now()->addHours(24),
            'otp_verified' => true,
        ]);

        $loa = LoaRequest::create([
            'loa_access_token_id' => $token->id,
            'student_id'          => $token->student_id,
            'full_name'           => $token->full_name,
            'email'               => $token->email,
            'department_id'       => $this->dcs->id,
            'program_id'          => $this->bsit->id,
            'year_level'          => 'BSIT-1st',
            'start_date'          => now()->subMonths(2)->toDateString(),
            'return_date'         => $returnDate,
            'reason'              => 'Medical leave.',
            'parent_full_name'    => 'Maria Reyes',
            'parent_relationship' => 'Mother',
            'parent_phone'        => '+639171234567',
            'status'              => 'approved',
            'submitted_at'        => now()->subMonths(2),
            'dept_head_status'    => ApprovalStageStatus::Approved,
            'saso_status'         => ApprovalStageStatus::Approved,
            'campus_director_status' => ApprovalStageStatus::Approved,
        ]);
        $loa->assignControlNumber();
        $loa->save();

        return $loa->fresh();
    }

    private function createApprovedExtension(LoaRequest $parent, string $returnDate): LoaRequest
    {
        $token = LoaAccessToken::create([
            'student_id'   => $parent->student_id,
            'full_name'    => $parent->full_name,
            'email'        => $parent->email,
            'token_hash'   => hash('sha256', Str::random(40)),
            'expires_at'   => now()->addHours(24),
            'otp_verified' => true,
            'purpose'      => 'extension',
            'parent_loa_id'=> $parent->id,
        ]);

        $loa = LoaRequest::create([
            'loa_access_token_id' => $token->id,
            'parent_loa_id'       => $parent->id,
            'is_extension'        => true,
            'student_id'          => $parent->student_id,
            'full_name'           => $parent->full_name,
            'email'               => $parent->email,
            'department_id'       => $parent->department_id,
            'program_id'          => $parent->program_id,
            'start_date'          => $parent->start_date,
            'return_date'         => $returnDate,
            'reason'              => 'Need more time.',
            'status'              => 'approved',
            'submitted_at'        => now(),
            'dept_head_status'    => ApprovalStageStatus::Approved,
            'saso_status'         => ApprovalStageStatus::Approved,
            'campus_director_status' => ApprovalStageStatus::Approved,
        ]);
        $loa->assignControlNumber();
        $loa->save();

        return $loa->fresh();
    }
}
