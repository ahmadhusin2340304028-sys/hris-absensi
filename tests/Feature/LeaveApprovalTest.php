<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\LeaveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class LeaveApprovalTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-25 10:00:00'); // Rabu
        $this->setUpWorkplace();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function leave(Employee $employee, array $attributes = []): LeaveRequest
    {
        return LeaveRequest::create($attributes + [
            'employee_id' => $employee->id, 'type' => 'leave', 'status' => 'pending', 'reason' => 'x',
            'start_date' => '2026-11-30', 'end_date' => '2026-12-02', 'total_days' => 3,
        ]);
    }

    private function hrd(): User
    {
        return User::factory()->create(['role' => Role::Hrd]);
    }

    private function service(): LeaveService
    {
        return app(LeaveService::class);
    }

    public function test_only_approvers_can_open_the_approval_page(): void
    {
        $this->actingAs($this->makeEmployee()->user)->get('/persetujuan')->assertForbidden();
        $this->actingAs($this->makeEmployee(Role::Manager)->user)->get('/persetujuan')->assertOk();
        $this->actingAs($this->hrd())->get('/persetujuan')->assertOk();
    }

    public function test_scope_defaults_and_own_requests_are_excluded(): void
    {
        $manager = $this->makeEmployee(Role::Manager);
        $member = $this->makeEmployee(Role::Employee, $manager);
        $outsider = $this->makeEmployee();
        $this->leave($member);
        $this->leave($outsider);
        $this->leave($member, ['status' => 'approved', 'start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'total_days' => 1]);
        $this->leave($manager);

        $this->actingAs($manager->user)->get('/persetujuan')
            ->assertViewHas('requests', fn ($p) => $p->total() === 1 && $p->first()->employee_id === $member->id);
        $this->get('/persetujuan?status=all')->assertViewHas('requests', fn ($p) => $p->total() === 2);

        // HRD melihat semua pengajuan menunggu, termasuk milik manager
        $this->actingAs($this->hrd())->get('/persetujuan')->assertViewHas('requests', fn ($p) => $p->total() === 3);
    }

    public function test_approve_and_reject_flow(): void
    {
        $employee = $this->makeEmployee();
        $leave = $this->leave($employee);
        $hrd = $this->hrd();
        $this->actingAs($hrd);

        $this->putJson(route('approvals.reject', $leave), [])->assertStatus(422)->assertJsonValidationErrors('note');
        $this->putJson(route('approvals.approve', $leave), ['note' => 'Selamat berlibur'])->assertOk();

        $leave->refresh();
        $this->assertSame('approved', $leave->status->value);
        $this->assertSame($hrd->id, $leave->approved_by);
        $this->assertNotNull($leave->decided_at);
        $this->assertSame('Selamat berlibur', $leave->decision_note);
        $this->assertSame(1, $employee->user->notifications()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'leave.approved', 'user_id' => $hrd->id]);

        // Sudah diproses
        $this->putJson(route('approvals.approve', $leave))->assertStatus(409);
        $this->putJson(route('approvals.reject', $leave), ['note' => 'Terlambat'])->assertStatus(409);

        $other = $this->leave($employee, ['start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'total_days' => 1]);
        $this->putJson(route('approvals.reject', $other), ['note' => 'Proyek sedang padat'])->assertOk();
        $this->assertSame('rejected', $other->fresh()->status->value);
        $this->assertSame('Proyek sedang padat', $other->fresh()->decision_note);
        $this->assertSame(2, $employee->user->notifications()->count());
    }

    public function test_authority_limits(): void
    {
        $manager = $this->makeEmployee(Role::Manager);
        $member = $this->makeEmployee(Role::Employee, $manager);
        $outsider = $this->makeEmployee();
        $own = $this->leave($manager);

        $this->actingAs($manager->user);
        $this->putJson(route('approvals.approve', $this->leave($outsider)))->assertForbidden();
        $this->putJson(route('approvals.approve', $own))->assertForbidden();
        $this->putJson(route('approvals.approve', $this->leave($member)))->assertOk();

        // HRD tidak dapat menyetujui pengajuannya sendiri
        $hrdEmployee = $this->makeEmployee(Role::Hrd);
        $this->actingAs($hrdEmployee->user)->putJson(route('approvals.approve', $this->leave($hrdEmployee)))->assertForbidden();
    }

    public function test_approval_updates_past_attendance_but_not_actual_presence(): void
    {
        $employee = $this->makeEmployee();
        Attendance::create(['employee_id' => $employee->id, 'attendance_date' => '2026-11-23', 'status' => 'absent']);
        Attendance::create(['employee_id' => $employee->id, 'attendance_date' => '2026-11-25', 'status' => 'present']);
        $leave = $this->leave($employee, ['type' => 'sick', 'start_date' => '2026-11-23', 'end_date' => '2026-11-26', 'total_days' => 4]);

        $this->service()->approve($leave, $this->hrd());

        $monday = Attendance::where('employee_id', $employee->id)->whereDate('attendance_date', '2026-11-23')->first();
        $this->assertSame('sick', $monday->status->value);
        $this->assertSame($leave->id, $monday->leave_request_id);

        $tuesday = Attendance::where('employee_id', $employee->id)->whereDate('attendance_date', '2026-11-24')->first();
        $this->assertSame('sick', $tuesday->status->value);
        $this->assertSame($this->shift->id, $tuesday->shift_id);

        $this->assertSame('present', Attendance::where('employee_id', $employee->id)->whereDate('attendance_date', '2026-11-25')->first()->status->value);
        $this->assertNull(Attendance::where('employee_id', $employee->id)->whereDate('attendance_date', '2026-11-26')->first()); // masa depan
    }

    public function test_approved_future_leave_blocks_check_in(): void
    {
        $employee = $this->makeEmployee();
        $leave = $this->leave($employee, ['start_date' => '2026-11-26', 'end_date' => '2026-11-26', 'total_days' => 1]);
        $this->service()->approve($leave, $this->hrd());

        Carbon::setTestNow('2026-11-26 08:00:00');
        $context = app(AttendanceService::class)->context($employee);

        $this->assertSame('leave', $context['state']);
    }

    public function test_revoking_an_approved_request_restores_attendance(): void
    {
        $employee = $this->makeEmployee();
        Attendance::create(['employee_id' => $employee->id, 'attendance_date' => '2026-11-24', 'status' => 'absent']);
        $leave = $this->leave($employee, ['type' => 'permission', 'start_date' => '2026-11-24', 'end_date' => '2026-11-25', 'total_days' => 2]);
        $hrd = $this->hrd();

        $this->service()->approve($leave, $hrd);
        $this->assertDatabaseCount('attendances', 2); // Selasa (diubah) dan Rabu (dibuat)

        $this->actingAs($hrd)->postJson(route('leaves.cancel', $leave))->assertOk();

        $this->assertSame('cancelled', $leave->fresh()->status->value);
        $tuesday = Attendance::whereDate('attendance_date', '2026-11-24')->first();
        $this->assertSame('absent', $tuesday->status->value);
        $this->assertNull($tuesday->leave_request_id);
        $this->assertNull(Attendance::whereDate('attendance_date', '2026-11-25')->first()); // hari ini dihapus
        $this->assertTrue($employee->user->notifications()->get()->contains(fn ($n) => ($n->data['title'] ?? null) === 'Pengajuan dibatalkan'));
    }

    public function test_decision_pages_render(): void
    {
        $manager = $this->makeEmployee(Role::Manager);
        $leave = $this->leave($this->makeEmployee(Role::Employee, $manager));

        $this->actingAs($manager->user)->get(route('leaves.show', $leave))
            ->assertOk()->assertSee('Setujui')->assertSee('Tolak');
        $this->actingAs($leave->employee->user)->get(route('leaves.show', $leave))
            ->assertOk()->assertDontSee('Setujui')->assertSee('Batalkan pengajuan');
    }
}
