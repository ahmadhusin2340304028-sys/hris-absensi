<?php

namespace Tests\Feature;

use App\Enums\ReportType;
use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AttendanceReportService;
use App\Services\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class AttendanceReportServiceTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    private Employee $andi;

    private Employee $budi;

    private Employee $citra;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 12:00:00');
        $this->setUpWorkplace();

        $this->andi = $this->makeEmployee();
        $this->andi->user->update(['name' => 'Andi Satu']);
        $this->budi = $this->makeEmployee();
        $this->budi->user->update(['name' => 'Budi Dua']);
        $this->citra = $this->makeEmployee(department: Department::create(['name' => 'Gudang', 'code' => 'WH']));
        $this->citra->user->update(['name' => 'Citra Tiga']);
        $this->admin = User::factory()->create(['role' => Role::Admin]);

        $this->rec($this->andi, 'present', '2026-11-02', ['work_minutes' => 480]);
        $this->rec($this->andi, 'late', '2026-11-03', ['late_minutes' => 15, 'work_minutes' => 470, 'check_in_at' => '2026-11-03 08:25:00']);
        $this->rec($this->andi, 'late', '2026-11-04', ['late_minutes' => 30, 'check_in_at' => '2026-11-04 08:40:00']);
        $this->rec($this->andi, 'present', '2026-11-05', ['work_minutes' => 560, 'overtime_minutes' => 45, 'check_in_at' => '2026-11-05 08:00:00', 'check_out_at' => '2026-11-05 17:45:00']);
        $this->rec($this->andi, 'absent', '2026-11-06');
        $this->rec($this->andi, 'late', '2026-10-30', ['late_minutes' => 99]); // di luar periode

        $leave = LeaveRequest::create([
            'employee_id' => $this->budi->id, 'type' => 'sick', 'status' => 'approved', 'reason' => 'Demam tinggi',
            'start_date' => '2026-11-02', 'end_date' => '2026-11-02', 'total_days' => 1,
        ]);
        $this->rec($this->budi, 'sick', '2026-11-02', ['leave_request_id' => $leave->id]);
        $this->rec($this->budi, 'leave', '2026-11-03');
        $this->rec($this->budi, 'permission', '2026-11-04');
        $this->rec($this->budi, 'present', '2026-11-05', ['work_minutes' => 500, 'overtime_minutes' => 60, 'check_in_at' => '2026-11-05 08:00:00', 'check_out_at' => '2026-11-05 17:50:00']);

        $this->rec($this->citra, 'present', '2026-11-02');
        $this->rec($this->citra, 'late', '2026-11-30', ['late_minutes' => 5, 'check_in_at' => '2026-11-30 08:16:00']);
        $this->rec($this->citra, 'present', '2026-12-01'); // sehari setelah periode
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rec(Employee $employee, string $status, string $date, array $extra = []): Attendance
    {
        return Attendance::create(array_merge([
            'employee_id' => $employee->id, 'attendance_date' => $date, 'status' => $status,
        ], $extra));
    }

    private function filters(array $override = []): ReportFilters
    {
        return new ReportFilters(
            Carbon::parse($override['from'] ?? '2026-11-01'),
            Carbon::parse($override['to'] ?? '2026-11-30'),
            $override['department_id'] ?? null,
            $override['employee_id'] ?? null,
            $override['search'] ?? '',
            $override['status'] ?? null,
        );
    }

    private function service(): AttendanceReportService
    {
        return app(AttendanceReportService::class);
    }

    private function summaryOf(Employee $employee, array $filters = [], ?User $user = null): array
    {
        return $this->service()->summaryRows($user ?? $this->admin, $this->filters($filters))
            ->firstWhere(0, $employee->employee_number);
    }

    public function test_summary_counts_per_employee_within_the_period(): void
    {
        $this->assertSame(
            [$this->andi->employee_number, 'Andi Satu', 'Umum', 4, 2, 0, 0, 0, 1, 45, 1510, 45],
            $this->summaryOf($this->andi),
        );
        $this->assertSame(
            [$this->budi->employee_number, 'Budi Dua', 'Umum', 1, 0, 1, 1, 1, 0, 0, 500, 60],
            $this->summaryOf($this->budi),
        );
        // 30 November termasuk, 1 Desember tidak
        $this->assertSame([$this->citra->employee_number, 'Citra Tiga', 'Gudang', 2, 1, 0, 0, 0, 0, 5, 0, 0], $this->summaryOf($this->citra));
    }

    public function test_summary_filters(): void
    {
        $service = $this->service();

        $this->assertCount(3, $service->summaryRows($this->admin, $this->filters()));
        $this->assertCount(1, $service->summaryRows($this->admin, $this->filters(['department_id' => $this->citra->department_id])));
        $this->assertCount(1, $service->summaryRows($this->admin, $this->filters(['employee_id' => $this->budi->id])));
        $this->assertSame(['Budi Dua'], $service->summaryRows($this->admin, $this->filters(['search' => 'dua']))->pluck(1)->all());
        $this->assertSame([$this->andi->employee_number], $service->summaryRows($this->admin, $this->filters(['search' => $this->andi->employee_number]))->pluck(0)->all());
    }

    public function test_manager_only_reports_on_own_team(): void
    {
        $manager = $this->makeEmployee(Role::Manager);
        $this->andi->update(['supervisor_id' => $manager->id]);

        $rows = $this->service()->summaryRows($manager->user, $this->filters());

        $this->assertSame(['Andi Satu'], $rows->pluck(1)->all());
        $this->assertSame(0, $this->service()->detailQuery($manager->user, ReportType::Overtime, $this->filters())
            ->where('employee_id', $this->budi->id)->count());
    }

    public function test_history_of_deleted_employees_is_kept(): void
    {
        $this->citra->user->delete();
        $this->citra->delete();

        $rows = $this->service()->summaryRows($this->admin, $this->filters());
        $this->assertContains('Citra Tiga', $rows->pluck(1)->all());

        $late = $this->service()->detailQuery($this->admin, ReportType::Lateness, $this->filters())->get();
        $this->assertSame('Citra Tiga', $this->service()->detailRow(ReportType::Lateness, $late->firstWhere('employee_id', $this->citra->id))[2]);
    }

    public function test_lateness_report(): void
    {
        $query = $this->service()->detailQuery($this->admin, ReportType::Lateness, $this->filters());
        $rows = $query->get()->map(fn ($a) => $this->service()->detailRow(ReportType::Lateness, $a));

        $this->assertCount(3, $rows);
        // urut tanggal terbaru lebih dulu
        $this->assertSame(['2026-11-30', '2026-11-04', '2026-11-03'], $rows->pluck(0)->all());
        $this->assertSame(['2026-11-30', $this->citra->employee_number, 'Citra Tiga', 'Gudang', '-', '08:16', 5], $rows->first());
        $this->assertSame(
            [['Jumlah keterlambatan', 3], ['Total terlambat (menit)', 50], ['Rata-rata (menit)', 17]],
            $this->service()->detailTotals(ReportType::Lateness, $query),
        );
    }

    public function test_absence_report_with_status_filter_and_notes(): void
    {
        $all = $this->service()->detailQuery($this->admin, ReportType::Absence, $this->filters())->get();
        $this->assertCount(4, $all);

        $sick = $this->service()->detailQuery($this->admin, ReportType::Absence, $this->filters(['status' => 'sick']))->get();
        $this->assertCount(1, $sick);
        $this->assertSame(['2026-11-02', $this->budi->employee_number, 'Budi Dua', 'Umum', 'Sakit', 'Demam tinggi'], $this->service()->detailRow(ReportType::Absence, $sick->first()));

        $absent = $this->service()->detailQuery($this->admin, ReportType::Absence, $this->filters(['status' => 'absent']))->get();
        $this->assertSame('Tanpa keterangan', $this->service()->detailRow(ReportType::Absence, $absent->first())[5]);

        $this->assertSame(
            [['Alpha', 1], ['Cuti', 1], ['Izin', 1], ['Sakit', 1]],
            $this->service()->detailTotals(ReportType::Absence, $this->service()->detailQuery($this->admin, ReportType::Absence, $this->filters())),
        );
    }

    public function test_overtime_report(): void
    {
        $query = $this->service()->detailQuery($this->admin, ReportType::Overtime, $this->filters());
        $rows = $query->get()->map(fn ($a) => $this->service()->detailRow(ReportType::Overtime, $a));

        // tanggal sama: lembur terbesar lebih dulu
        $this->assertSame([60, 45], $rows->pluck(7)->all());
        $this->assertSame(['2026-11-05', $this->budi->employee_number, 'Budi Dua', 'Umum', '-', '08:00', '17:50', 60], $rows->first());
        $this->assertSame(
            [['Jumlah lembur', 2], ['Total lembur (menit)', 105], ['Karyawan berlembur', 2]],
            $this->service()->detailTotals(ReportType::Overtime, $query),
        );
    }

    public function test_summary_totals(): void
    {
        $rows = $this->service()->summaryRows($this->admin, $this->filters());

        $this->assertSame(
            [['Karyawan', 3], ['Total hadir (hari)', 7], ['Total terlambat (kali)', 3], ['Total alpha (hari)', 1], ['Total lembur (menit)', 105]],
            $this->service()->summaryTotals($rows),
        );
    }
}
