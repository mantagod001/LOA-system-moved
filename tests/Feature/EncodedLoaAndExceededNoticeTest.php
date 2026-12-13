<?php

namespace Tests\Feature;

use App\Enums\ApprovalStageStatus;
use App\Enums\AttachmentCategory;
use App\Enums\UserRole;
use App\Mail\LoaApprovedMail;
use App\Mail\LoaExceededNoticeMail;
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

class EncodedLoaAndExceededNoticeTest extends TestCase
{
    use RefreshDatabase;

    private Department $dcs;
    private Department $dte;
    private Program $bsit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->dcs = Department::query()->where('code', 'DCS')->firstOrFail();
        $this->dte = Department::query()->where('code', 'DTE')->firstOrFail();
        $this->bsit = Program::query()->where('code', 'BSIT')->firstOrFail();
    }

    public function test_only_saso_can_access_and_submit_encoded_loa_route(): void
    {
        $dh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $cd = User::factory()->create(['role' => UserRole::CampusDirector]);
        $registrar = User::factory()->create(['role' => UserRole::Registrar]);
        $guidance = User::factory()->create(['role' => UserRole::Guidance]);
        $admin = User::factory()->create(['role' => UserRole::Administrator]);
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        foreach ([$dh, $cd, $registrar, $guidance, $admin] as $other) {
            $this->actingAs($other)
                ->get(route('staff.loa.encode.create'))
                ->assertForbidden();

            $this->actingAs($other)
                ->post(route('staff.loa.encode.store'), [])
                ->assertForbidden();
        }

        $this->actingAs($dh)
            ->get(route('staff.pipeline'))
            ->assertOk()
            ->assertDontSeeText('+ Encode Previous LOA');

        $this->actingAs($saso)
            ->get(route('staff.pipeline'))
            ->assertOk()
            ->assertSeeText('+ Encode Previous LOA');

        $this->actingAs($saso)
            ->get(route('staff.loa.encode.create'))
            ->assertOk()
            ->assertSeeText('Encode Previous / Official LOA');
    }

    public function test_saso_can_encode_previous_official_loa_over_one_year_with_attachments_and_emails(): void
    {
        Mail::fake();
        Storage::fake('local');

        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $dh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $cd = User::factory()->create(['role' => UserRole::CampusDirector]);
        $file = UploadedFile::fake()->image('approved-paper-loa.jpg');

        $startDate = now()->subMonths(18)->toDateString();
        $returnDate = now()->subMonths(2)->toDateString();

        $response = $this->actingAs($saso)->post(route('staff.loa.encode.store'), [
            'student_id'            => '2022-10455',
            'first_name'            => 'Carlo',
            'middle_name'           => 'Bautista',
            'last_name'             => 'Santos',
            'email'                 => 'carlo.santos@evsu.edu.ph',
            'department_id'         => $this->dcs->id,
            'program_id'            => $this->bsit->id,
            'year_level'            => 'BSIT-3rd',
            'academic_year'         => '2024-2025',
            'semester'              => 'first',
            'start_date'            => $startDate,
            'return_date'           => $returnDate,
            'reason'                => 'Official paper LOA filed prior to LeaveFlow launch.',
            'parent_first_name'     => 'Maria',
            'parent_last_name'      => 'Santos',
            'parent_relationship'   => 'mother',
            'parent_phone'          => '917-555-0199',
            'attachment_categories' => [AttachmentCategory::Other->value],
            'attachments'           => [$file],
            'notify_student'        => '1',
            'send_exceeded_notice'  => '1',
        ]);

        $loa = LoaRequest::query()->where('student_id', '2022-10455')->firstOrFail();
        $response->assertRedirect(route('staff.loa.show', $loa));

        $this->assertNotEmpty($loa->control_number);
        $this->assertSame('approved', $loa->status);
        $this->assertSame($dh->id, $loa->dept_head_by);
        $this->assertSame($saso->id, $loa->saso_by);
        $this->assertSame($cd->id, $loa->campus_director_by);
        $this->assertSame($saso->id, $loa->encoded_by);
        $this->assertNull($loa->returned_at);
        $this->assertTrue($loa->isOverdue());
        $this->assertNotNull($loa->exceeded_notice_sent_at);
        $this->assertCount(1, $loa->attachments);
        Storage::disk('local')->assertExists($loa->attachments->first()->path);

        // Unlisted encoded student is automatically added to StudentWhitelist with active email and program
        $whitelistEntry = StudentWhitelist::findByStudentId('2022-10455');
        $this->assertNotNull($whitelistEntry);
        $this->assertSame('Carlo', $whitelistEntry->first_name);
        $this->assertSame('Santos', $whitelistEntry->last_name);
        $this->assertSame('carlo.santos@evsu.edu.ph', $whitelistEntry->email);
        $this->assertSame('BSIT-3rd', $whitelistEntry->program);

        Mail::assertSent(LoaApprovedMail::class, fn ($mail) => $mail->hasTo('carlo.santos@evsu.edu.ph') && $mail->loa->is($loa));
        Mail::assertSent(LoaExceededNoticeMail::class, fn ($mail) => $mail->hasTo('carlo.santos@evsu.edu.ph') && $mail->loa->is($loa));

        $this->actingAs($saso)
            ->get(route('staff.loa.show', $loa))
            ->assertOk()
            ->assertSeeText('Encoded by ' . $saso->name)
            ->assertSeeText('Resend Exceeded Notice (Email)');

        // Duplicate active LOA for same student is blocked
        $this->actingAs($saso)->post(route('staff.loa.encode.store'), [
            'student_id'            => '2022-10455',
            'first_name'            => 'Carlo',
            'last_name'             => 'Santos',
            'email'                 => 'carlo.santos@evsu.edu.ph',
            'department_id'         => $this->dcs->id,
            'program_id'            => $this->bsit->id,
            'year_level'            => 'BSIT-3rd',
            'academic_year'         => '2025-2026',
            'semester'              => 'first',
            'start_date'            => now()->subMonths(1)->toDateString(),
            'return_date'           => now()->addMonths(2)->toDateString(),
            'reason'                => 'Duplicate attempt.',
            'parent_first_name'     => 'Maria',
            'parent_last_name'      => 'Santos',
            'parent_relationship'   => 'mother',
            'parent_phone'          => '917-555-0199',
        ])->assertSessionHasErrors('student_id');
    }

    public function test_encoded_returned_loa_locks_historical_dates_on_future_student_request(): void
    {
        Mail::fake();
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);

        StudentWhitelist::create([
            'student_id' => '2022-8080',
            'first_name' => 'Ana',
            'last_name'  => 'Ramos',
            'email'      => 'ana.ramos@evsu.edu.ph',
        ]);

        // Future return_date cannot be encoded with already_returned checked
        $this->actingAs($saso)->post(route('staff.loa.encode.store'), [
            'student_id'          => '2022-8080',
            'first_name'          => 'Ana',
            'last_name'           => 'Ramos',
            'email'               => 'ana.ramos@evsu.edu.ph',
            'department_id'       => $this->dcs->id,
            'program_id'          => $this->bsit->id,
            'year_level'          => 'BSIT-2nd',
            'academic_year'       => '2026-2027',
            'semester'            => 'first',
            'start_date'          => now()->subMonth()->toDateString(),
            'return_date'         => now()->addMonth()->toDateString(),
            'reason'              => 'Active leave.',
            'parent_first_name'   => 'Jose',
            'parent_last_name'    => 'Ramos',
            'parent_relationship' => 'father',
            'parent_phone'        => '917-555-0188',
            'already_returned'    => '1',
        ])->assertSessionHasErrors('already_returned');

        // Encode completed legacy leave (Jan 18 - May 23, 2026) already returned
        $this->actingAs($saso)->post(route('staff.loa.encode.store'), [
            'student_id'          => '2022-8080',
            'first_name'          => 'Ana',
            'last_name'           => 'Ramos',
            'email'               => 'ana.ramos@evsu.edu.ph',
            'department_id'       => $this->dcs->id,
            'program_id'          => $this->bsit->id,
            'year_level'          => 'BSIT-2nd',
            'academic_year'       => '2025-2026',
            'semester'            => 'second',
            'start_date'          => '2026-01-18',
            'return_date'         => '2026-05-23',
            'reason'              => 'Past completed leave.',
            'parent_first_name'   => 'Jose',
            'parent_last_name'    => 'Ramos',
            'parent_relationship' => 'father',
            'parent_phone'        => '917-555-0188',
            'already_returned'    => '1',
        ])->assertRedirect();

        [$token, $plain] = LoaAccessToken::issueForEmail('ana.ramos@evsu.edu.ph', [
            'student_id' => '2022-8080',
            'first_name' => 'Ana',
            'last_name'  => 'Ramos',
        ], '127.0.0.1');
        $token->update(['otp_verified' => true]);

        // Historical leave dates are locked on subsequent student LOA form
        $this->get(route('student.form.show', $plain))
            ->assertOk()
            ->assertSee('min="2026-05-24"', false);
    }

    public function test_exceeded_leave_command_and_manual_staff_trigger_notify_overdue_students(): void
    {
        Mail::fake();

        $overdue = $this->createApprovedLeave(now()->subDays(10)->toDateString(), 'overdue@evsu.edu.ph');
        $returned = $this->createApprovedLeave(now()->subDays(10)->toDateString(), 'returned@evsu.edu.ph');
        $returned->forceFill(['returned_at' => now()])->save();
        $future = $this->createApprovedLeave(now()->addMonth()->toDateString(), 'future@evsu.edu.ph');

        // Scheduled command emails overdue once and skips returned / future
        $this->artisan('loa:send-exceeded-notices')->assertSuccessful();

        Mail::assertSent(LoaExceededNoticeMail::class, fn ($mail) => $mail->hasTo('overdue@evsu.edu.ph'));
        Mail::assertNotSent(LoaExceededNoticeMail::class, fn ($mail) => $mail->hasTo('returned@evsu.edu.ph'));
        Mail::assertNotSent(LoaExceededNoticeMail::class, fn ($mail) => $mail->hasTo('future@evsu.edu.ph'));
        Mail::assertSent(LoaExceededNoticeMail::class, 1);
        $this->assertNotNull($overdue->fresh()->exceeded_notice_sent_at);

        // Second automatic run does not duplicate
        $this->artisan('loa:send-exceeded-notices')->assertSuccessful();
        Mail::assertSent(LoaExceededNoticeMail::class, 1);

        // Manual staff button authorization + resend (SASO only)
        $saso = User::factory()->create(['role' => UserRole::SasoOfficer]);
        $dcsDh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dcs->id]);
        $dteDh = User::factory()->create(['role' => UserRole::DepartmentHead, 'department_id' => $this->dte->id]);
        $registrar = User::factory()->create(['role' => UserRole::Registrar]);

        $this->actingAs($dcsDh)->post(route('staff.loa.exceeded-notice', $overdue))->assertForbidden();
        $this->actingAs($dteDh)->post(route('staff.loa.exceeded-notice', $overdue))->assertForbidden();
        $this->actingAs($registrar)->post(route('staff.loa.exceeded-notice', $overdue))->assertForbidden();
        $this->actingAs($saso)->post(route('staff.loa.exceeded-notice', $future))->assertForbidden();

        $this->actingAs($dcsDh)
            ->get(route('staff.loa.show', $overdue))
            ->assertOk()
            ->assertDontSeeText('Resend Exceeded Notice (Email)')
            ->assertDontSeeText('Send Exceeded Notice (Email)');

        $this->actingAs($saso)
            ->get(route('staff.loa.show', $overdue))
            ->assertOk()
            ->assertSeeText('Resend Exceeded Notice (Email)');

        $this->actingAs($saso)
            ->post(route('staff.loa.exceeded-notice', $overdue))
            ->assertRedirect(route('staff.loa.show', $overdue));

        Mail::assertSent(LoaExceededNoticeMail::class, 2);
    }

    private function createApprovedLeave(string $returnDate, string $email): LoaRequest
    {
        $token = LoaAccessToken::create([
            'student_id'   => fake()->numerify('####-####'),
            'full_name'    => 'Test Student',
            'email'        => $email,
            'token_hash'   => hash('sha256', Str::random(40)),
            'expires_at'   => now()->addHours(24),
            'otp_verified' => true,
        ]);

        $loa = LoaRequest::create([
            'loa_access_token_id'    => $token->id,
            'student_id'             => $token->student_id,
            'full_name'              => $token->full_name,
            'email'                  => $email,
            'department_id'          => $this->dcs->id,
            'program_id'             => $this->bsit->id,
            'year_level'             => 'BSIT-1st',
            'start_date'             => now()->subYear()->toDateString(),
            'return_date'            => $returnDate,
            'reason'                 => 'Legacy leave.',
            'parent_full_name'       => 'Parent Name',
            'parent_relationship'    => 'Mother',
            'parent_phone'           => '+639171234567',
            'status'                 => 'approved',
            'submitted_at'           => now()->subMonth(),
            'dept_head_status'       => ApprovalStageStatus::Approved,
            'saso_status'            => ApprovalStageStatus::Approved,
            'campus_director_status' => ApprovalStageStatus::Approved,
        ]);
        $loa->assignControlNumber();
        $loa->save();

        return $loa->fresh();
    }
}
