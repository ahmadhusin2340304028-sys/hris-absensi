<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class MarkAbsenteesTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-25 01:00:00'); // Rabu
        $this->setUpWorkplace();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_marks_absent_and_leave_for_working_day(): void
    {
        $present = $this->makeEmployee();
        $missing = $this->makeEmployee();
        $sick = $this->makeEmployee();

        Attendance::create(['employee_id' => $present->id, 'attendance_date' => '2026-11-24', 'status' => 'present']);
        $leave = LeaveRequest::create([
            'employee_id' => $sick->id, 'type' => 'sick', 'status' => 'approved', 'reason' => 'x',
            'start_date' => '2026-11-23', 'end_date' => '2026-11-24', 'total_days' => 2,
        ]);

        $this->artisan('attendance:mark-absent', ['date' => '2026-11-24'])
            ->expectsOutputToContain('1 alpha, 1 cuti/izin/sakit')
            ->assertSuccessful();

        $this->assertDatabaseHas('attendances', ['employee_id' => $missing->id, 'status' => 'absent', 'shift_id' => $this->shift->id]);
        $this->assertDatabaseHas('attendances', ['employee_id' => $sick->id, 'status' => 'sick', 'leave_request_id' => $leave->id]);
        $this->assertDatabaseHas('attendances', ['employee_id' => $present->id, 'status' => 'present']);
        $this->assertDatabaseCount('attendances', 3);

        // Aman dijalankan ulang
        $this->artisan('attendance:mark-absent', ['date' => '2026-11-24'])->assertSuccessful();
        $this->assertDatabaseCount('attendances', 3);
    }

    public function test_defaults_to_yesterday(): void
    {
        $employee = $this->makeEmployee();

        $this->artisan('attendance:mark-absent')->assertSuccessful();

        $this->assertDatabaseHas('attendances', ['employee_id' => $employee->id, 'status' => 'absent']);
        $this->assertSame('2026-11-24', Attendance::first()->attendance_date->toDateString());
    }

    public function test_skips_weekend_and_holiday(): void
    {
        $this->makeEmployee();
        Holiday::create(['holiday_date' => '2026-11-24', 'name' => 'Libur Uji']);

        $this->artisan('attendance:mark-absent', ['date' => '2026-11-28'])->assertSuccessful(); // Sabtu
        $this->artisan('attendance:mark-absent', ['date' => '2026-11-24'])->assertSuccessful(); // libur

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_skips_employees_not_yet_joined_or_without_schedule(): void
    {
        $this->makeEmployee()->update(['join_date' => '2026-12-01']);
        $this->makeEmployee(department: Department::create(['name' => 'Tanpa Jadwal', 'code' => 'NOS']));

        $this->artisan('attendance:mark-absent', ['date' => '2026-11-24'])->assertSuccessful();

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_rejects_future_date(): void
    {
        $this->artisan('attendance:mark-absent', ['date' => '2026-12-31'])->assertFailed();
    }
}
