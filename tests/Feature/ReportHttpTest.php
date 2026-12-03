<?php

namespace Tests\Feature;

use App\Exports\AttendanceDetailExport;
use App\Exports\AttendanceSummaryExport;
use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class ReportHttpTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    private User $hrd;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-30 12:00:00');
        $this->setUpWorkplace();
        $this->hrd = User::factory()->create(['role' => Role::Hrd]);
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

    /** @return array<string, string> */
    private function range(array $extra = []): array
    {
        return ['from' => '2026-11-01', 'to' => '2026-11-30'] + $extra;
    }

    public function test_access(): void
    {
        $this->actingAs($this->makeEmployee()->user)->get('/laporan')->assertForbidden();
        $this->get('/laporan/ekspor/pdf')->assertForbidden();

        $this->actingAs($this->makeEmployee(Role::Manager)->user)->get('/laporan')->assertOk();
        $this->actingAs($this->hrd)->get('/laporan')->assertOk()->assertSee('Rekap kehadiran');
    }

    public function test_every_report_type_renders_with_its_headings(): void
    {
        $this->actingAs($this->hrd);

        $this->get('/laporan?type=rekap')->assertOk()->assertSee('Total lembur (menit)');
        $this->get('/laporan?type=keterlambatan')->assertOk()->assertSee('Terlambat (menit)');
        $this->get('/laporan?type=ketidakhadiran')->assertOk()->assertSee('Keterangan');
        $this->get('/laporan?type=lembur')->assertOk()->assertSee('Jam pulang');
    }

    public function test_validation(): void
    {
        $this->actingAs($this->hrd);

        $this->get('/laporan?type=ngawur')->assertSessionHasErrors('type');
        $this->get('/laporan?from=2026-11-30&to=2026-11-01')->assertSessionHasErrors('to');
        $this->get('/laporan?from=2024-01-01&to=2026-11-30')->assertSessionHasErrors('to');
        $this->get('/laporan?status=ngawur')->assertSessionHasErrors('status');
    }

    public function test_results_are_paginated_and_manager_is_scoped(): void
    {
        config(['reports.per_page' => 2]);
        $manager = $this->makeEmployee(Role::Manager);
        $members = collect([$this->makeEmployee(Role::Employee, $manager), $this->makeEmployee(Role::Employee, $manager)]);
        $outsider = $this->makeEmployee();
        foreach ([...$members, $outsider] as $employee) {
            foreach (['2026-11-02', '2026-11-03'] as $date) {
                $this->rec($employee, 'late', $date, ['late_minutes' => 10]);
            }
        }

        $this->actingAs($this->hrd)->get('/laporan?type=keterlambatan&from=2026-11-01&to=2026-11-30')
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 6 && $rows->count() === 2);

        $this->actingAs($manager->user)->get('/laporan?type=keterlambatan&from=2026-11-01&to=2026-11-30')
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 4);
        $this->get('/laporan?type=rekap&from=2026-11-01&to=2026-11-30')
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 2);
    }

    public function test_excel_exports_use_the_expected_data_and_are_audited(): void
    {
        $employee = $this->makeEmployee();
        $this->rec($employee, 'present', '2026-11-02', ['overtime_minutes' => 40]);
        $this->rec($employee, 'present', '2026-11-03', ['overtime_minutes' => 70]);
        Excel::fake();
        $this->actingAs($this->hrd);

        $this->get(route('reports.export', ['format' => 'xlsx', 'type' => 'lembur'] + $this->range()))->assertOk();
        Excel::assertDownloaded('laporan-lembur_2026-11-01_2026-11-30.xlsx', function (AttendanceDetailExport $export) {
            return $export->query()->count() === 2
                && $export->headings() === ['Tanggal', 'No. pegawai', 'Nama', 'Departemen', 'Shift', 'Jam masuk', 'Jam pulang', 'Lembur (menit)']
                && $export->map($export->query()->first())[7] === 70;
        });

        $this->get(route('reports.export', ['format' => 'xlsx', 'type' => 'rekap'] + $this->range()))->assertOk();
        Excel::assertDownloaded('laporan-rekap_2026-11-01_2026-11-30.xlsx', fn (AttendanceSummaryExport $export) => $export->collection()->count() === 1);

        $this->assertDatabaseHas('activity_logs', ['action' => 'report.exported', 'user_id' => $this->hrd->id]);
    }

    public function test_real_excel_and_pdf_downloads(): void
    {
        $employee = $this->makeEmployee();
        $this->rec($employee, 'late', '2026-11-02', ['late_minutes' => 12, 'check_in_at' => '2026-11-02 08:22:00']);
        $this->actingAs($this->hrd);

        $this->get(route('reports.export', ['format' => 'xlsx', 'type' => 'keterlambatan'] + $this->range()))
            ->assertOk()->assertDownload('laporan-keterlambatan_2026-11-01_2026-11-30.xlsx');

        $pdf = $this->get(route('reports.export', ['format' => 'pdf', 'type' => 'rekap'] + $this->range()));
        $pdf->assertOk()->assertDownload('laporan-rekap_2026-11-01_2026-11-30.pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $detail = $this->get(route('reports.export', ['format' => 'pdf', 'type' => 'keterlambatan'] + $this->range()));
        $this->assertStringStartsWith('%PDF', $detail->getContent());
    }

    public function test_pdf_refuses_oversized_reports(): void
    {
        config(['reports.pdf_max_rows' => 2]);
        $employee = $this->makeEmployee();
        foreach (['2026-11-02', '2026-11-03', '2026-11-04'] as $date) {
            $this->rec($employee, 'late', $date, ['late_minutes' => 5]);
        }

        $this->actingAs($this->hrd)
            ->from('/laporan')
            ->get(route('reports.export', ['format' => 'pdf', 'type' => 'keterlambatan'] + $this->range()))
            ->assertRedirect('/laporan')
            ->assertSessionHas('error');
    }

    public function test_unknown_export_format_is_not_found(): void
    {
        $this->actingAs($this->hrd)->get('/laporan/ekspor/docx')->assertNotFound();
    }
}
