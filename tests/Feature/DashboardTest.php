<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeShift;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\WorkSchedule;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Rabu, 25 November 2026
        Carbon::setTestNow('2026-11-25 10:00:00');
        $this->setUpWorkplace();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function attend(Employee $employee, string $status, string $date = '2026-11-25'): Attendance
    {
        return Attendance::create([
            'employee_id' => $employee->id,
            'attendance_date' => $date,
            'status' => $status,
        ]);
    }

    private function service(): DashboardService
    {
        return app(DashboardService::class);
    }

    public function test_overview_counts_for_admin(): void
    {
        $admin = $this->makeEmployee(Role::Admin);
        [$e1, $e2, $e3, $e4] = [$this->makeEmployee(), $this->makeEmployee(), $this->makeEmployee(), $this->makeEmployee()];

        $this->attend($e1, 'present');
        $this->attend($e2, 'present');
        $this->attend($e3, 'late');
        $this->attend($e4, 'sick');

        $overview = $this->service()->overview($admin->user);

        $this->assertTrue($overview['working']);
        $this->assertSame(5, $overview['total']);
        $this->assertSame(5, $overview['expected']);
        $this->assertSame(3, $overview['attended']);
        $this->assertSame(1, $overview['late']);
        $this->assertSame(1, $overview['excused']);
        $this->assertSame(1, $overview['not_yet']);
        $this->assertSame(60, $overview['rate']);
    }

    public function test_overview_on_weekend_has_no_pending_attendance(): void
    {
        Carbon::setTestNow('2026-11-29 10:00:00'); // Minggu
        $admin = $this->makeEmployee(Role::Admin);
        $this->makeEmployee();

        $overview = $this->service()->overview($admin->user);

        $this->assertFalse($overview['working']);
        $this->assertSame('Bukan hari kerja.', $overview['day_note']);
        $this->assertSame(0, $overview['not_yet']);
        $this->assertSame(0, $overview['rate']);
    }

    public function test_overview_on_holiday(): void
    {
        Holiday::create(['holiday_date' => '2026-11-25', 'name' => 'Libur Uji']);
        $admin = $this->makeEmployee(Role::Admin);

        $overview = $this->service()->overview($admin->user);

        $this->assertFalse($overview['working']);
        $this->assertStringContainsString('Libur Uji', $overview['day_note']);
    }

    public function test_only_employees_scheduled_today_are_expected(): void
    {
        $admin = $this->makeEmployee(Role::Admin);
        $regular = $this->makeEmployee();
        $weekendWorker = $this->makeEmployee();
        $weekend = WorkSchedule::create(['name' => 'Akhir pekan', 'work_days' => [6, 7]]);
        EmployeeShift::create([
            'employee_id' => $weekendWorker->id, 'shift_id' => $this->shift->id,
            'work_schedule_id' => $weekend->id, 'effective_from' => '2026-01-01',
        ]);
        $this->attend($regular, 'present');

        $overview = $this->service()->overview($admin->user);

        $this->assertSame(3, $overview['total']);
        $this->assertSame(2, $overview['expected']);   // admin dan regular; pekerja akhir pekan libur hari ini
        $this->assertSame(1, $overview['not_yet']);    // admin belum absen
        $this->assertSame([$admin->id], $this->service()->notYetCheckedIn($admin->user)->pluck('id')->all());
    }

    public function test_manager_only_sees_own_team(): void
    {
        $manager = $this->makeEmployee(Role::Manager);
        $member = $this->makeEmployee(Role::Employee, $manager);
        $outsider = $this->makeEmployee();

        $this->attend($member, 'present');
        $this->attend($outsider, 'present');

        $overview = $this->service()->overview($manager->user);

        $this->assertSame(1, $overview['total']);
        $this->assertSame(1, $overview['attended']);
    }

    public function test_employees_not_yet_started_or_already_ended_are_excluded(): void
    {
        $admin = $this->makeEmployee(Role::Admin);
        $this->makeEmployee()->update(['join_date' => '2026-12-01']);
        $this->makeEmployee()->update(['end_date' => '2026-11-20']);
        $this->makeEmployee();

        $overview = $this->service()->overview($admin->user);

        $this->assertSame(2, $overview['total']);
        $this->assertSame(2, $overview['expected']);
    }

    public function test_not_yet_list_contains_only_employees_without_attendance(): void
    {
        $admin = $this->makeEmployee(Role::Admin);
        $present = $this->makeEmployee();
        $missing = $this->makeEmployee();
        $this->attend($present, 'present');
        $this->attend($admin, 'present');

        $list = $this->service()->notYetCheckedIn($admin->user);

        $this->assertSame([$missing->id], $list->pluck('id')->all());
    }

    public function test_daily_chart_only_includes_working_days(): void
    {
        $admin = $this->makeEmployee(Role::Admin);
        [$e1, $e2] = [$this->makeEmployee(), $this->makeEmployee()];

        $this->attend($e1, 'present', '2026-11-24');
        $this->attend($e2, 'late', '2026-11-24');
        $this->attend($e1, 'sick', '2026-11-25');
        $this->attend($e2, 'present', '2026-11-22'); // Minggu, tidak ditampilkan

        $chart = $this->service()->chart($admin->user, 'daily');
        $series = fn (string $key) => collect($chart['datasets'])->firstWhere('key', $key)['data'];

        $this->assertCount(10, $chart['labels']);
        $this->assertSame(1, $series('present')[8]);
        $this->assertSame(1, $series('late')[8]);
        $this->assertSame(1, $series('excused')[9]);
        $this->assertSame(3, $chart['total']);
    }

    public function test_monthly_chart_aggregates_per_month(): void
    {
        $admin = $this->makeEmployee(Role::Admin);
        $employee = $this->makeEmployee();

        $this->attend($employee, 'present', '2026-10-15');
        $this->attend($employee, 'present', '2026-11-10');
        $this->attend($employee, 'absent', '2026-11-11');

        $chart = $this->service()->chart($admin->user, 'monthly');
        $series = fn (string $key) => collect($chart['datasets'])->firstWhere('key', $key)['data'];

        $this->assertCount(6, $chart['labels']);
        $this->assertSame(1, $series('present')[4]);
        $this->assertSame(1, $series('present')[5]);
        $this->assertSame(1, $series('absent')[5]);
    }

    public function test_personal_summary(): void
    {
        $employee = $this->makeEmployee();
        $this->attend($employee, 'present', '2026-11-02');
        $this->attend($employee, 'late', '2026-11-03');
        $this->attend($employee, 'present', '2026-11-25');
        $this->attend($employee, 'present', '2026-10-30'); // bulan lain

        $base = ['employee_id' => $employee->id, 'type' => 'leave', 'reason' => 'x'];
        LeaveRequest::create($base + ['start_date' => '2026-03-02', 'end_date' => '2026-03-04', 'total_days' => 3, 'status' => 'approved']);
        LeaveRequest::create($base + ['start_date' => '2026-05-04', 'end_date' => '2026-05-05', 'total_days' => 2, 'status' => 'pending']);
        LeaveRequest::create($base + ['start_date' => '2025-12-01', 'end_date' => '2025-12-02', 'total_days' => 2, 'status' => 'approved']);

        $summary = $this->service()->personal($employee->user);

        $this->assertSame(3, $summary['month_attended']);
        $this->assertSame(1, $summary['month_late']);
        $this->assertSame(9, $summary['leave_remaining']);
        $this->assertTrue($summary['working_today']);
        $this->assertNotNull($summary['today_attendance']);
        $this->assertCount(4, $summary['recent']);
    }

    public function test_personal_summary_explains_missing_schedule(): void
    {
        $employee = $this->makeEmployee();
        EmployeeShift::query()->delete();

        $summary = $this->service()->personal($employee->user);

        $this->assertFalse($summary['working_today']);
        $this->assertSame('Belum ada jadwal kerja untuk Anda.', $summary['day_note']);
    }

    public function test_employee_sees_personal_dashboard(): void
    {
        $employee = $this->makeEmployee();

        $this->actingAs($employee->user)->get('/dashboard')
            ->assertOk()
            ->assertSee('Sisa cuti')
            ->assertDontSee('Rekapitulasi kehadiran');
    }

    public function test_hrd_sees_overview_dashboard(): void
    {
        $hrd = $this->makeEmployee(Role::Hrd);

        $this->actingAs($hrd->user)->get('/dashboard')
            ->assertOk()
            ->assertSee('Total karyawan')
            ->assertSee('Rekapitulasi kehadiran');
    }

    public function test_chart_endpoint_permissions_and_validation(): void
    {
        $employee = $this->makeEmployee();
        $this->actingAs($employee->user)->getJson('/dashboard/grafik')->assertForbidden();

        $manager = $this->makeEmployee(Role::Manager);
        $this->actingAs($manager->user)->getJson('/dashboard/grafik?range=monthly')
            ->assertOk()
            ->assertJsonStructure(['range', 'labels', 'datasets' => [['key', 'label', 'data']], 'total']);

        $this->getJson('/dashboard/grafik?range=tahunan')->assertStatus(422);
    }

    public function test_activity_feed_is_for_admin_and_hrd_only(): void
    {
        $hrd = $this->makeEmployee(Role::Hrd);
        $manager = $this->makeEmployee(Role::Manager);
        ActivityLog::create([
            'user_id' => $hrd->user->id,
            'action' => 'department.created',
            'properties' => ['name' => 'Keuangan'],
        ]);

        $this->actingAs($hrd->user)->get('/dashboard')
            ->assertSee('Aktivitas terbaru')
            ->assertSee('menambahkan departemen Keuangan');

        $this->actingAs($manager->user)->get('/dashboard')->assertDontSee('Aktivitas terbaru');
    }

    public function test_login_is_recorded_in_activity_log(): void
    {
        $employee = $this->makeEmployee();

        $this->post('/login', ['email' => $employee->user->email, 'password' => 'password']);

        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.login', 'user_id' => $employee->user->id]);
    }
}
