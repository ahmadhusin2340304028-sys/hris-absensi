<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Exceptions\AttendanceException;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeShift;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Shift;
use App\Services\AttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class AttendanceServiceTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpWorkplace();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function service(): AttendanceService
    {
        return app(AttendanceService::class);
    }

    private function checkIn(Employee $employee, string $at, ?array $position = null, ?float $accuracy = 5.0, bool $selfie = true): Attendance
    {
        Carbon::setTestNow($at);
        [$lat, $lng] = $position ?? $this->atOffice();

        return $this->service()->checkIn($employee, $lat, $lng, $accuracy, $selfie ? $this->selfie() : null);
    }

    private function checkOut(Employee $employee, string $at, ?array $position = null): Attendance
    {
        Carbon::setTestNow($at);
        [$lat, $lng] = $position ?? $this->atOffice();

        return $this->service()->checkOut($employee, $lat, $lng, 5.0, $this->selfie());
    }

    private function assertRejected(callable $action, string $messagePart): void
    {
        try {
            $action();
            $this->fail('AttendanceException diharapkan.');
        } catch (AttendanceException $e) {
            $this->assertStringContainsString($messagePart, $e->getMessage());
        }
    }

    public function test_on_time_check_in(): void
    {
        $employee = $this->makeEmployee();

        $record = $this->checkIn($employee, '2026-11-25 08:05:00');

        $this->assertSame(AttendanceStatus::Present, $record->status);
        $this->assertSame(0, $record->late_minutes);
        $this->assertSame($this->office->id, $record->location_id);
        $this->assertSame($this->shift->id, $record->shift_id);
        $this->assertSame(0, $record->check_in_distance_m);
        $this->assertSame('2026-11-25', $record->attendance_date->toDateString());
        Storage::disk('local')->assertExists($record->check_in_photo);
    }

    public function test_late_is_decided_after_tolerance_and_counted_from_shift_start(): void
    {
        $this->assertSame(AttendanceStatus::Present, $this->checkIn($this->makeEmployee(), '2026-11-25 08:10:59')->status);

        $late = $this->checkIn($this->makeEmployee(), '2026-11-25 08:11:00');
        $this->assertSame(AttendanceStatus::Late, $late->status);
        $this->assertSame(11, $late->late_minutes);

        $this->assertSame(60, $this->checkIn($this->makeEmployee(), '2026-11-25 09:00:00')->late_minutes);
    }

    public function test_outside_radius_is_rejected_and_nothing_is_stored(): void
    {
        $employee = $this->makeEmployee();

        $this->assertRejected(fn () => $this->checkIn($employee, '2026-11-25 08:00:00', $this->farAway()), 'dari Kantor');

        $this->assertDatabaseCount('attendances', 0);
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_low_gps_accuracy_is_rejected(): void
    {
        $this->assertRejected(fn () => $this->checkIn($this->makeEmployee(), '2026-11-25 08:00:00', null, 250.0), 'Akurasi GPS');
    }

    public function test_selfie_is_required(): void
    {
        $this->assertRejected(fn () => $this->checkIn($this->makeEmployee(), '2026-11-25 08:00:00', null, 5.0, false), 'selfie');
    }

    public function test_cannot_check_in_twice(): void
    {
        $employee = $this->makeEmployee();
        $this->checkIn($employee, '2026-11-25 08:00:00');

        $this->assertRejected(fn () => $this->checkIn($employee, '2026-11-25 08:30:00'), 'sudah tercatat');
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_check_in_window(): void
    {
        $this->assertRejected(fn () => $this->checkIn($this->makeEmployee(), '2026-11-25 05:59:00'), 'dibuka pukul 06:00');
        $this->assertSame(AttendanceStatus::Present, $this->checkIn($this->makeEmployee(), '2026-11-25 06:00:00')->status);
        $this->assertRejected(fn () => $this->checkIn($this->makeEmployee(), '2026-11-25 17:01:00'), 'sudah berakhir');
    }

    public function test_weekend_and_holiday_are_rejected(): void
    {
        $this->assertRejected(fn () => $this->checkIn($this->makeEmployee(), '2026-11-28 08:00:00'), 'bukan hari kerja');

        Holiday::create(['holiday_date' => '2026-11-25', 'name' => 'Libur Uji']);
        $this->assertRejected(fn () => $this->checkIn($this->makeEmployee(), '2026-11-25 08:00:00'), 'hari libur');
    }

    public function test_approved_leave_blocks_check_in(): void
    {
        $employee = $this->makeEmployee();
        LeaveRequest::create([
            'employee_id' => $employee->id, 'type' => 'leave', 'status' => 'approved', 'reason' => 'x',
            'start_date' => '2026-11-24', 'end_date' => '2026-11-26', 'total_days' => 3,
        ]);

        $this->assertRejected(fn () => $this->checkIn($employee, '2026-11-25 08:00:00'), 'cuti');
    }

    public function test_pending_leave_does_not_block_check_in(): void
    {
        $employee = $this->makeEmployee();
        LeaveRequest::create([
            'employee_id' => $employee->id, 'type' => 'leave', 'status' => 'pending', 'reason' => 'x',
            'start_date' => '2026-11-25', 'end_date' => '2026-11-25', 'total_days' => 1,
        ]);

        $this->assertSame(AttendanceStatus::Present, $this->checkIn($employee, '2026-11-25 08:00:00')->status);
    }

    public function test_employee_without_schedule_or_location_is_rejected(): void
    {
        $other = Department::create(['name' => 'Tanpa Jadwal', 'code' => 'NOS']);
        $this->assertRejected(fn () => $this->checkIn($this->makeEmployee(department: $other), '2026-11-25 08:00:00'), 'Belum ada jadwal');

        $this->assertRejected(fn () => $this->checkIn($this->makeEmployee(withLocation: false), '2026-11-25 08:00:00'), 'belum ditugaskan');
    }

    public function test_employee_specific_assignment_overrides_department(): void
    {
        $employee = $this->makeEmployee();
        $afternoon = Shift::create(['name' => 'Siang', 'start_time' => '13:00', 'end_time' => '22:00', 'late_tolerance_min' => 5]);
        EmployeeShift::create([
            'employee_id' => $employee->id, 'shift_id' => $afternoon->id,
            'work_schedule_id' => $this->schedule->id, 'effective_from' => '2026-11-01',
        ]);

        $record = $this->checkIn($employee, '2026-11-25 13:03:00');

        $this->assertSame($afternoon->id, $record->shift_id);
        $this->assertSame(AttendanceStatus::Present, $record->status);
    }

    public function test_check_out_calculates_work_early_leave_and_overtime(): void
    {
        $normal = $this->makeEmployee();
        $this->checkIn($normal, '2026-11-25 08:00:00');
        $out = $this->checkOut($normal, '2026-11-25 17:05:00');
        $this->assertSame(545, $out->work_minutes);
        $this->assertSame(0, $out->early_leave_minutes);
        $this->assertSame(0, $out->overtime_minutes);
        Storage::disk('local')->assertExists($out->check_out_photo);

        $overtime = $this->makeEmployee();
        $this->checkIn($overtime, '2026-11-25 08:00:00');
        $this->assertSame(45, $this->checkOut($overtime, '2026-11-25 17:45:00')->overtime_minutes);

        $early = $this->makeEmployee();
        $this->checkIn($early, '2026-11-25 08:00:00');
        $leftEarly = $this->checkOut($early, '2026-11-25 16:30:00');
        $this->assertSame(30, $leftEarly->early_leave_minutes);
        $this->assertSame(0, $leftEarly->overtime_minutes);
    }

    public function test_check_out_rules(): void
    {
        $employee = $this->makeEmployee();

        $this->assertRejected(fn () => $this->checkOut($employee, '2026-11-25 17:00:00'), 'belum check-in');

        $this->checkIn($employee, '2026-11-25 08:00:00');
        $this->assertRejected(fn () => $this->checkOut($employee, '2026-11-25 17:00:00', $this->farAway()), 'dari Kantor');
        $this->assertNull(Attendance::first()->check_out_at);

        $this->checkOut($employee, '2026-11-25 17:00:00');
        $this->assertRejected(fn () => $this->checkOut($employee, '2026-11-25 17:30:00'), 'sudah check-out');
    }

    public function test_context_states(): void
    {
        $employee = $this->makeEmployee();
        Carbon::setTestNow('2026-11-25 08:00:00');
        $this->assertSame('ready_in', $this->service()->context($employee)['state']);

        $this->checkIn($employee, '2026-11-25 08:00:00');
        $this->assertSame('ready_out', $this->service()->context($employee)['state']);

        $this->checkOut($employee, '2026-11-25 17:00:00');
        $this->assertSame('done', $this->service()->context($employee)['state']);
    }

    public function test_overnight_shift_check_out_belongs_to_the_start_date(): void
    {
        $employee = $this->makeEmployee();
        $night = Shift::create([
            'name' => 'Malam', 'start_time' => '22:00', 'end_time' => '06:00',
            'late_tolerance_min' => 10, 'overtime_after_min' => 30, 'is_overnight' => true,
        ]);
        EmployeeShift::create([
            'employee_id' => $employee->id, 'shift_id' => $night->id,
            'work_schedule_id' => $this->schedule->id, 'effective_from' => '2026-11-01',
        ]);

        $in = $this->checkIn($employee, '2026-11-25 21:50:00');
        $this->assertSame('2026-11-25', $in->attendance_date->toDateString());
        $this->assertSame(0, $in->late_minutes);

        Carbon::setTestNow('2026-11-26 05:00:00');
        $context = $this->service()->context($employee);
        $this->assertSame('ready_out', $context['state']);
        $this->assertSame('2026-11-25', $context['date']->toDateString());

        $out = $this->checkOut($employee, '2026-11-26 06:10:00');
        $this->assertSame($in->id, $out->id);
        $this->assertSame(500, $out->work_minutes);
        $this->assertSame(0, $out->overtime_minutes);
    }
}
