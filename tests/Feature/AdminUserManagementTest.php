<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\StaffInvitationMail;
use App\Models\Department;
use App\Models\LoaAccessToken;
use App\Models\LoaRequest;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Department $dcs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->admin = User::factory()->create([
            'first_name' => 'Admin',
            'last_name'  => 'Tester',
            'role'       => UserRole::Administrator,
        ]);

        $this->dcs = Department::query()->where('code', 'DCS')->firstOrFail();
    }

    public function test_index_renders_summary_scope_filters_and_self_profile_link(): void
    {
        $dh = User::factory()->create([
            'first_name'    => 'Maria',
            'last_name'     => 'Santos',
            'role'          => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
        ]);

        $pendingExpired = User::factory()->create([
            'first_name'             => 'Juan',
            'last_name'              => 'Cruz',
            'role'                   => UserRole::SasoOfficer,
            'invitation_sent_at'     => now()->subHours(50),
            'invitation_accepted_at' => null,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSeeText('Total Staff')
            ->assertSeeText('Active Accounts')
            ->assertSeeText('Pending Invites')
            ->assertSeeText('Role & Scope')
            ->assertSeeText('Campus-wide')
            ->assertSeeText($this->dcs->name)
            ->assertSeeText('Invite expired')
            ->assertSeeText('My Profile')
            ->assertSeeText($dh->name)
            ->assertSeeText($pendingExpired->name);

        $this->actingAs($this->admin)
            ->get(route('admin.users.index', ['status' => 'expired']))
            ->assertOk()
            ->assertSeeText($pendingExpired->name)
            ->assertDontSeeText($dh->name);

        $this->actingAs($this->admin)
            ->get(route('admin.users.index', ['role' => UserRole::DepartmentHead->value, 'search' => 'Maria']))
            ->assertOk()
            ->assertSeeText($dh->name)
            ->assertDontSeeText($pendingExpired->name);
    }

    public function test_admin_can_invite_staff_with_non_evsu_email(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), [
                'first_name' => 'Personal',
                'last_name'  => 'Email',
                'email'      => 'staff.member@gmail.com',
                'role'       => UserRole::Guidance->value,
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'email'         => 'staff.member@gmail.com',
            'role'          => UserRole::Guidance->value,
            'department_id' => null,
        ]);

        Mail::assertSent(StaffInvitationMail::class, function (StaffInvitationMail $mail) {
            return $mail->hasTo('staff.member@gmail.com');
        });
    }

    public function test_edit_own_account_redirects_to_profile(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.users.edit', $this->admin))
            ->assertRedirect(route('staff.profile'));
    }

    public function test_pending_user_email_can_be_updated_and_invalidates_old_token(): void
    {
        $pending = User::factory()->create([
            'first_name'             => 'Typo',
            'last_name'              => 'User',
            'email'                  => 'typo@gmail.com',
            'role'                   => UserRole::Registrar,
            'invitation_token'       => hash('sha256', str_repeat('a', 48)),
            'invitation_sent_at'     => now()->subHour(),
            'invitation_accepted_at' => null,
        ]);

        $this->actingAs($this->admin)
            ->patch(route('admin.users.update', $pending), [
                'first_name' => 'Fixed',
                'last_name'  => 'User',
                'email'      => 'fixed@gmail.com',
                'role'       => UserRole::Registrar->value,
            ])
            ->assertRedirect(route('admin.users.index'));

        $pending->refresh();
        $this->assertSame('fixed@gmail.com', $pending->email);
        $this->assertNull($pending->invitation_token);
        $this->assertNull($pending->invitation_sent_at);
    }

    public function test_active_user_email_can_be_updated_uniquely_and_clears_sessions(): void
    {
        $other = User::factory()->create([
            'email' => 'taken@gmail.com',
        ]);

        $active = User::factory()->create([
            'first_name'             => 'Active',
            'last_name'              => 'Staff',
            'email'                  => 'old.staff@evsu.edu.ph',
            'role'                   => UserRole::SasoOfficer,
            'invitation_accepted_at' => now(),
        ]);

        DB::table('sessions')->insert([
            'id'            => Str::random(40),
            'user_id'       => $active->id,
            'ip_address'    => '127.0.0.1',
            'user_agent'    => 'PHPUnit',
            'payload'       => base64_encode('test'),
            'last_activity' => time(),
        ]);

        // Duplicate email belonging to another user is rejected.
        $this->actingAs($this->admin)
            ->patch(route('admin.users.update', $active), [
                'first_name' => 'Active',
                'last_name'  => 'Staff',
                'email'      => 'TAKEN@GMAIL.COM',
                'role'       => UserRole::SasoOfficer->value,
            ])
            ->assertSessionHasErrors('email');

        // Updating to a unique email succeeds, normalizes case, preserves activation, and clears old sessions.
        $this->actingAs($this->admin)
            ->patch(route('admin.users.update', $active), [
                'first_name' => 'Active',
                'last_name'  => 'Updated',
                'email'      => 'New.Staff@Gmail.com',
                'role'       => UserRole::SasoOfficer->value,
            ])
            ->assertRedirect(route('admin.users.index'));

        $active->refresh();
        $this->assertSame('new.staff@gmail.com', $active->email);
        $this->assertSame('Active Updated', $active->name);
        $this->assertTrue($active->isActivated());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $active->id)->count());
    }

    public function test_admin_cannot_delete_self_and_can_demote_extra_admin(): void
    {
        $this->actingAs($this->admin)
            ->delete(route('admin.users.destroy', $this->admin))
            ->assertSessionHasErrors('delete');

        $extraAdmin = User::factory()->create([
            'role' => UserRole::Administrator,
        ]);

        $this->actingAs($this->admin)
            ->patch(route('admin.users.update', $extraAdmin), [
                'first_name' => $extraAdmin->first_name,
                'last_name'  => $extraAdmin->last_name,
                'email'      => $extraAdmin->email,
                'role'       => UserRole::SasoOfficer->value,
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertSame(UserRole::SasoOfficer, $extraAdmin->fresh()->role);
    }

    public function test_admin_store_lowercases_email_and_destroy_blocks_staff_with_loa_history(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)
            ->post(route('admin.users.store'), [
                'first_name' => 'Mixed',
                'last_name'  => 'Case',
                'email'      => 'Mixed.Case@Gmail.COM',
                'role'       => UserRole::Guidance->value,
            ])
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'mixed.case@gmail.com',
        ]);

        $dh = User::factory()->create([
            'role'          => UserRole::DepartmentHead,
            'department_id' => $this->dcs->id,
        ]);

        $prog = Program::query()->where('department_id', $this->dcs->id)->firstOrFail();

        $token = LoaAccessToken::create([
            'student_id' => '2024-00011',
            'full_name'  => 'Test Student',
            'email'      => 'student@gmail.com',
            'token_hash' => hash('sha256', Str::random(40)),
            'expires_at' => now()->addHours(24),
        ]);

        LoaRequest::create([
            'loa_access_token_id' => $token->id,
            'student_id'          => '2024-00011',
            'full_name'           => 'Test Student',
            'email'               => 'student@gmail.com',
            'department_id'       => $this->dcs->id,
            'program_id'          => $prog->id,
            'year_level'          => $prog->code . '-1st',
            'start_date'          => now()->addDays(5)->toDateString(),
            'return_date'         => now()->addMonths(2)->toDateString(),
            'reason'              => 'Medical leave for recovery.',
            'parent_full_name'    => 'Parent Name',
            'parent_relationship' => 'Parent',
            'parent_phone'        => '+639171234567',
            'status'              => 'submitted',
            'submitted_at'        => now(),
            'dept_head_by'        => $dh->id,
        ]);

        $this->actingAs($this->admin)
            ->delete(route('admin.users.destroy', $dh))
            ->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('users', ['id' => $dh->id]);
    }
}
