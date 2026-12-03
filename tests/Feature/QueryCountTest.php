<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\EmployeeShift;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

/**
 * Pengaman performa: jumlah query halaman daftar tidak boleh bertambah seiring jumlah baris (N+1).
 */
class QueryCountTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-25 10:00:00');
        $this->setUpWorkplace();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function populate(int $employees): void
    {
        for ($i = 0; $i < $employees; $i++) {
            $employee = $this->makeEmployee();

            Attendance::create(['employee_id' => $employee->id, 'attendance_date' => '2026-11-24', 'status' => 'late', 'late_minutes' => 7, 'overtime_minutes' => 40, 'check_in_at' => '2026-11-24 08:17:00']);
            Attendance::create(['employee_id' => $employee->id, 'attendance_date' => '2026-11-23', 'status' => 'absent']);
            Attendance::create(['employee_id' => $employee->id, 'attendance_date' => '2026-11-25', 'status' => 'present', 'check_in_at' => '2026-11-25 08:01:00']);
            LeaveRequest::create(['employee_id' => $employee->id, 'type' => 'permission', 'status' => 'pending', 'reason' => 'x', 'start_date' => '2026-12-03', 'end_date' => '2026-12-03', 'total_days' => 1]);
            EmployeeShift::create(['employee_id' => $employee->id, 'shift_id' => $this->shift->id, 'work_schedule_id' => $this->schedule->id, 'effective_from' => '2026-06-01']);
        }
    }

    private function queryCount(string $url): int
    {
        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->get($url)->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_list_pages_do_not_run_queries_per_row(): void
    {
        $hrd = User::factory()->create(['role' => Role::Hrd]);
        $this->actingAs($hrd);

        $pages = [
            '/karyawan',
            '/departemen',
            '/persetujuan',
            '/penugasan-shift',
            '/absensi/rekap?mode=harian&date=2026-11-25',
            '/absensi/rekap?mode=ringkasan&from=2026-11-01&to=2026-11-30',
            '/laporan?type=rekap&from=2026-11-01&to=2026-11-30',
            '/laporan?type=keterlambatan&from=2026-11-01&to=2026-11-30',
            '/laporan?type=ketidakhadiran&from=2026-11-01&to=2026-11-30',
            '/laporan?type=lembur&from=2026-11-01&to=2026-11-30',
            '/dashboard',
        ];

        $this->populate(3);
        $small = [];
        foreach ($pages as $url) {
            $this->queryCount($url); // pemanasan (cache rute/konfigurasi)
            $small[$url] = $this->queryCount($url);
        }

        $this->populate(15);
        foreach ($pages as $url) {
            $large = $this->queryCount($url);

            $this->assertLessThanOrEqual($small[$url] + 2, $large, "{$url}: {$small[$url]} query (3 data) menjadi {$large} query (18 data)");
        }
    }
}
