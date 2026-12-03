<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeShift;
use App\Models\Holiday;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\ShiftResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class ShiftAssignmentTest extends TestCase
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

    private function actingAsRole(Role $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    private function assign(array $attributes): EmployeeShift
    {
        return EmployeeShift::create($attributes + [
            'shift_id' => $this->shift->id,
            'work_schedule_id' => $this->schedule->id,
            'effective_from' => '2026-01-01',
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return array_merge([
            'shift_id' => $this->shift->id,
            'work_schedule_id' => $this->schedule->id,
            'effective_from' => '2026-12-01',
        ], $override);
    }

    private function resolved(Employee $employee, string $date): ?Shift
    {
        return (new ShiftResolver())->assignmentFor($employee, Carbon::parse($date))?->shift;
    }

    public function test_access(): void
    {
        $this->actingAsRole(Role::Employee);
        $this->get('/penugasan-shift')->assertForbidden();

        foreach ([Role::Manager, Role::Hrd, Role::Admin] as $role) {
            $this->actingAsRole($role);
            $this->get('/penugasan-shift')->assertOk();
            $this->get('/penugasan-shift/create')->assertOk();
        }
    }

    public function test_hrd_assigns_whole_department(): void
    {
        $hrd = $this->actingAsRole(Role::Hrd);
        $other = Department::create(['name' => 'Gudang', 'code' => 'WH']);
        $employee = $this->makeEmployee(department: $other);
        $this->assertNull($this->resolved($employee, '2026-12-10'));

        $this->post('/penugasan-shift', $this->payload(['target_type' => 'department', 'department_id' => $other->id]))
            ->assertRedirect(route('assignments.index'));

        $this->assertSame($this->shift->id, $this->resolved($employee, '2026-12-10')->id);
        $this->assertNull($this->resolved($employee, '2026-11-30'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'assignment.created', 'user_id' => $hrd->id]);
    }

    public function test_assigns_several_employees_at_once(): void
    {
        $this->actingAsRole(Role::Hrd);
        $a = $this->makeEmployee();
        $b = $this->makeEmployee();

        $this->post('/penugasan-shift', $this->payload(['target_type' => 'employee', 'employee_ids' => [$a->id, $b->id, $a->id]]))
            ->assertRedirect();

        $this->assertSame(2, EmployeeShift::whereNotNull('employee_id')->count());
    }

    public function test_validation(): void
    {
        $this->actingAsRole(Role::Hrd);

        $this->post('/penugasan-shift', [])->assertSessionHasErrors(['target_type', 'shift_id', 'work_schedule_id', 'effective_from']);
        $this->post('/penugasan-shift', $this->payload(['target_type' => 'employee']))->assertSessionHasErrors('employee_ids');
        $this->post('/penugasan-shift', $this->payload(['target_type' => 'department']))->assertSessionHasErrors('department_id');
        $this->post('/penugasan-shift', $this->payload(['target_type' => 'department', 'department_id' => $this->dept->id, 'effective_to' => '2026-11-01']))
            ->assertSessionHasErrors('effective_to');
    }

    public function test_same_start_date_for_same_target_is_rejected(): void
    {
        $existing = $this->assign(['department_id' => $this->dept->id]);
        $this->actingAsRole(Role::Hrd);

        $this->post('/penugasan-shift', $this->payload(['target_type' => 'department', 'department_id' => $this->dept->id, 'effective_from' => '2026-01-01']))
            ->assertSessionHasErrors('effective_from');
        $this->post('/penugasan-shift', $this->payload(['target_type' => 'department', 'department_id' => $this->dept->id, 'effective_from' => '2026-06-01']))
            ->assertSessionHasNoErrors();

        // Mengubah diri sendiri dengan tanggal yang sama boleh, bentrok dengan lainnya tidak.
        $this->put(route('assignments.update', $existing), $this->payload(['effective_from' => '2026-01-01']))->assertSessionHasNoErrors();
        $this->put(route('assignments.update', $existing), $this->payload(['effective_from' => '2026-06-01']))->assertSessionHasErrors('effective_from');
    }

    public function test_employee_assignment_overrides_department_only_while_effective(): void
    {
        $this->assign(['department_id' => $this->dept->id]);
        $employee = $this->makeEmployee();
        $afternoon = Shift::create(['name' => 'Siang', 'start_time' => '13:00', 'end_time' => '22:00']);
        $this->assign(['employee_id' => $employee->id, 'shift_id' => $afternoon->id, 'effective_from' => '2026-11-01', 'effective_to' => '2026-11-30']);

        $this->assertSame($afternoon->id, $this->resolved($employee, '2026-11-25')->id);
        $this->assertSame($this->shift->id, $this->resolved($employee, '2026-10-15')->id);
        $this->assertSame($this->shift->id, $this->resolved($employee, '2026-12-05')->id);
    }

    public function test_latest_start_date_wins_for_the_same_target(): void
    {
        $this->assign(['department_id' => $this->dept->id]);
        $newer = Shift::create(['name' => 'Baru', 'start_time' => '09:00', 'end_time' => '18:00']);
        $this->assign(['department_id' => $this->dept->id, 'shift_id' => $newer->id, 'effective_from' => '2026-06-01']);
        $employee = $this->makeEmployee();

        $this->assertSame($newer->id, $this->resolved($employee, '2026-11-25')->id);
        $this->assertSame($this->shift->id, $this->resolved($employee, '2026-03-01')->id);
    }

    public function test_inactive_shift_cannot_be_chosen_but_can_stay_on_existing_assignment(): void
    {
        $existing = $this->assign(['department_id' => $this->dept->id]);
        $inactive = Shift::create(['name' => 'Tutup', 'start_time' => '06:00', 'end_time' => '14:00', 'is_active' => false]);
        $this->actingAsRole(Role::Hrd);

        $this->post('/penugasan-shift', $this->payload(['target_type' => 'department', 'department_id' => $this->dept->id, 'shift_id' => $inactive->id]))
            ->assertSessionHasErrors('shift_id');

        $this->shift->update(['is_active' => false]);
        $this->put(route('assignments.update', $existing), $this->payload(['effective_from' => '2026-01-01']))->assertSessionHasNoErrors();
    }

    public function test_manager_is_limited_to_own_team(): void
    {
        $manager = $this->makeEmployee(Role::Manager);
        $member = $this->makeEmployee(Role::Employee, $manager);
        $outsider = $this->makeEmployee();
        $this->actingAs($manager->user);

        $this->post('/penugasan-shift', $this->payload(['target_type' => 'employee', 'employee_ids' => [$member->id]]))->assertSessionHasNoErrors();
        $this->post('/penugasan-shift', $this->payload(['target_type' => 'employee', 'employee_ids' => [$outsider->id], 'effective_from' => '2026-12-02']))
            ->assertSessionHasErrors('employee_ids.0');
        $this->post('/penugasan-shift', $this->payload(['target_type' => 'department', 'department_id' => $this->dept->id, 'effective_from' => '2026-12-03']))
            ->assertSessionHasErrors('target_type');

        $own = EmployeeShift::where('employee_id', $member->id)->firstOrFail();
        $foreign = $this->assign(['employee_id' => $outsider->id, 'effective_from' => '2026-05-01']);
        $this->assign(['department_id' => $this->dept->id, 'effective_from' => '2026-02-01']);

        $this->get('/penugasan-shift')->assertViewHas('assignments', fn ($p) => $p->total() === 1 && $p->first()->id === $own->id);
        $this->get(route('assignments.edit', $own))->assertOk();
        $this->get(route('assignments.edit', $foreign))->assertForbidden();
        $this->deleteJson(route('assignments.destroy', $foreign))->assertForbidden();
        $this->deleteJson(route('assignments.destroy', $own))->assertOk();
    }

    public function test_hrd_can_delete_and_filter_by_status(): void
    {
        $running = $this->assign(['department_id' => $this->dept->id, 'effective_from' => '2026-01-01']);
        $upcoming = $this->assign(['department_id' => $this->dept->id, 'effective_from' => '2027-01-01']);
        $ended = $this->assign(['department_id' => $this->dept->id, 'effective_from' => '2025-01-01', 'effective_to' => '2025-12-31']);
        $this->actingAsRole(Role::Hrd);

        $ids = fn (string $status) => $this->get("/penugasan-shift?status={$status}")->viewData('assignments')->pluck('id')->all();

        $this->assertContains($running->id, $ids('berjalan'));
        $this->assertNotContains($upcoming->id, $ids('berjalan'));
        $this->assertNotContains($ended->id, $ids('berjalan'));
        $this->assertSame([$upcoming->id], $ids('mendatang'));
        $this->assertSame([$ended->id], $ids('berakhir'));

        $this->deleteJson(route('assignments.destroy', $running))->assertOk();
        $this->assertDatabaseMissing('employee_shifts', ['id' => $running->id]);
    }

    public function test_bulk_resolution_of_who_must_work(): void
    {
        $weekend = WorkSchedule::create(['name' => 'Akhir pekan', 'work_days' => [6, 7]]);
        $this->assign(['department_id' => $this->dept->id]);
        $regular = $this->makeEmployee();
        $weekendWorker = $this->makeEmployee();
        $this->assign(['employee_id' => $weekendWorker->id, 'work_schedule_id' => $weekend->id]);
        $unassigned = $this->makeEmployee(department: Department::create(['name' => 'Tanpa Jadwal', 'code' => 'NOS']));
        $all = collect([$regular, $weekendWorker, $unassigned]);
        $resolver = new ShiftResolver();

        $this->assertSame([$regular->id], $resolver->workingEmployeeIds($all, Carbon::parse('2026-11-25')));
        $this->assertSame([$weekendWorker->id], $resolver->workingEmployeeIds($all, Carbon::parse('2026-11-28')));

        Holiday::create(['holiday_date' => '2026-11-25', 'name' => 'Libur Uji']);
        $this->assertSame([], (new ShiftResolver())->workingEmployeeIds($all, Carbon::parse('2026-11-25')));
    }
}
