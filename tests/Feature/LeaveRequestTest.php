<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeShift;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\ShiftResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class LeaveRequestTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2026-11-25 10:00:00'); // Rabu
        $this->setUpWorkplace();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function data(array $override = []): array
    {
        return array_merge([
            'type' => 'leave',
            'start_date' => '2026-11-30',
            'end_date' => '2026-12-02',
            'reason' => 'Keperluan keluarga',
        ], $override);
    }

    private function leave(Employee $employee, array $attributes = []): LeaveRequest
    {
        return LeaveRequest::create($attributes + [
            'employee_id' => $employee->id, 'type' => 'leave', 'status' => 'pending', 'reason' => 'x',
            'start_date' => '2026-11-30', 'end_date' => '2026-12-02', 'total_days' => 3,
        ]);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('surat.pdf', "%PDF-1.4\n%test\n");
    }

    public function test_working_days_follow_schedule_holiday_and_overrides(): void
    {
        $employee = $this->makeEmployee();
        $resolver = new ShiftResolver();
        $from = Carbon::parse('2026-11-23'); // Senin
        $to = Carbon::parse('2026-11-29');   // Minggu

        $this->assertCount(5, $resolver->workingDates($employee, $from, $to));

        Holiday::create(['holiday_date' => '2026-11-25', 'name' => 'Libur Uji']);
        $this->assertNotContains('2026-11-25', (new ShiftResolver())->workingDates($employee, $from, $to));

        $weekend = WorkSchedule::create(['name' => 'Akhir pekan', 'work_days' => [6, 7]]);
        EmployeeShift::create([
            'employee_id' => $employee->id, 'shift_id' => $this->shift->id,
            'work_schedule_id' => $weekend->id, 'effective_from' => '2026-11-26',
        ]);
        // Sebelum 26 Nov mengikuti departemen, mulai 26 Nov mengikuti jadwal akhir pekan.
        $this->assertSame(['2026-11-23', '2026-11-24', '2026-11-28', '2026-11-29'], (new ShiftResolver())->workingDates($employee, $from, $to));
        $this->assertSame([], (new ShiftResolver())->workingDates($this->makeEmployee(department: \App\Models\Department::create(['name' => 'Tanpa Jadwal', 'code' => 'NOS'])), $from, $to));
    }

    public function test_submit_computes_days_on_server_and_notifies_approvers(): void
    {
        $manager = $this->makeEmployee(Role::Manager);
        $employee = $this->makeEmployee(Role::Employee, $manager);
        $other = $this->makeEmployee();
        $hrd = User::factory()->create(['role' => Role::Hrd]);

        $this->actingAs($employee->user)
            ->post('/cuti', $this->data(['start_date' => '2026-11-27', 'end_date' => '2026-11-30', 'total_days' => 99]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $leave = LeaveRequest::firstOrFail();
        $this->assertSame(2, $leave->total_days);
        $this->assertSame('pending', $leave->status->value);
        $this->assertSame($employee->id, $leave->employee_id);

        $this->assertSame(1, $manager->user->notifications()->count());
        $this->assertSame(1, $hrd->notifications()->count());
        $this->assertSame(0, $employee->user->notifications()->count());
        $this->assertSame(0, $other->user->notifications()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'leave.submitted', 'user_id' => $employee->user->id]);
    }

    public function test_holidays_do_not_reduce_leave(): void
    {
        Holiday::create(['holiday_date' => '2026-12-01', 'name' => 'Libur Uji']);

        $this->actingAs($this->makeEmployee()->user)->post('/cuti', $this->data())->assertSessionHasNoErrors();

        $this->assertSame(2, LeaveRequest::firstOrFail()->total_days);
    }

    public function test_date_rules(): void
    {
        $this->actingAs($this->makeEmployee()->user);

        // Cuti tidak boleh mundur
        $this->post('/cuti', $this->data(['start_date' => '2026-11-24', 'end_date' => '2026-11-24']))->assertSessionHasErrors('start_date');
        // Sakit mundur 8 hari ditolak, 7 hari diterima
        $this->post('/cuti', $this->data(['type' => 'sick', 'start_date' => '2026-11-17', 'end_date' => '2026-11-17']))->assertSessionHasErrors('start_date');
        $this->post('/cuti', $this->data(['type' => 'sick', 'start_date' => '2026-11-18', 'end_date' => '2026-11-18']))->assertSessionHasNoErrors();
        // Urutan tanggal, rentang, dan pergantian tahun
        $this->post('/cuti', $this->data(['start_date' => '2026-12-02', 'end_date' => '2026-12-01']))->assertSessionHasErrors('end_date');
        $this->post('/cuti', $this->data(['start_date' => '2026-12-01', 'end_date' => '2027-03-30']))->assertSessionHasErrors('end_date');
        $this->post('/cuti', $this->data(['start_date' => '2026-12-30', 'end_date' => '2027-01-04']))->assertSessionHasErrors('end_date');
        // Hanya akhir pekan
        $this->post('/cuti', $this->data(['start_date' => '2026-11-28', 'end_date' => '2026-11-29']))->assertSessionHasErrors('start_date');
        // Field wajib
        $this->post('/cuti', [])->assertSessionHasErrors(['type', 'start_date', 'end_date', 'reason']);
    }

    public function test_quota_counts_pending_requests(): void
    {
        $employee = $this->makeEmployee();
        $this->actingAs($employee->user);

        // 13 hari kerja melebihi kuota 12
        $this->post('/cuti', $this->data(['start_date' => '2026-11-30', 'end_date' => '2026-12-16']))->assertSessionHasErrors('end_date');

        $this->leave($employee, ['start_date' => '2026-06-01', 'end_date' => '2026-06-12', 'total_days' => 10]);
        $this->post('/cuti', $this->data(['start_date' => '2026-12-01', 'end_date' => '2026-12-03']))->assertSessionHasErrors('end_date');
        $this->post('/cuti', $this->data(['start_date' => '2026-12-01', 'end_date' => '2026-12-02']))->assertSessionHasNoErrors();
    }

    public function test_overlap_with_active_requests_is_rejected(): void
    {
        $employee = $this->makeEmployee();
        $this->leave($employee);
        $this->actingAs($employee->user);

        $this->post('/cuti', $this->data(['start_date' => '2026-12-01', 'end_date' => '2026-12-03']))->assertSessionHasErrors('start_date');
        $this->assertStringContainsString('Bertabrakan', session('errors')->first('start_date'));

        LeaveRequest::query()->update(['status' => 'rejected']);
        $this->post('/cuti', $this->data(['start_date' => '2026-12-01', 'end_date' => '2026-12-03']))->assertSessionHasNoErrors();
    }

    public function test_cannot_request_over_days_already_attended(): void
    {
        $employee = $this->makeEmployee();
        Attendance::create(['employee_id' => $employee->id, 'attendance_date' => '2026-11-25', 'status' => 'present']);

        $this->actingAs($employee->user)
            ->post('/cuti', $this->data(['type' => 'permission', 'start_date' => '2026-11-25', 'end_date' => '2026-11-25']))
            ->assertSessionHasErrors('start_date');
    }

    public function test_sick_leave_needs_a_document_from_two_working_days(): void
    {
        $this->actingAs($this->makeEmployee()->user);
        $sick = $this->data(['type' => 'sick', 'start_date' => '2026-11-26', 'end_date' => '2026-11-27']);

        $this->post('/cuti', $sick)->assertSessionHasErrors('attachment');
        $this->post('/cuti', $sick + ['attachment' => UploadedFile::fake()->createWithContent('catatan.txt', 'halo')])->assertSessionHasErrors('attachment');
        $this->post('/cuti', $sick + ['attachment' => $this->pdf()])->assertSessionHasNoErrors();

        $leave = LeaveRequest::firstOrFail();
        Storage::disk('local')->assertExists($leave->attachment_path);

        // Sakit satu hari tanpa dokumen boleh
        $this->post('/cuti', $this->data(['type' => 'sick', 'start_date' => '2026-12-04', 'end_date' => '2026-12-04']))->assertSessionHasNoErrors();
    }

    public function test_user_without_profile_cannot_submit(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Employee]))->post('/cuti', $this->data())->assertForbidden();
    }

    public function test_preview_endpoint(): void
    {
        $this->actingAs($this->makeEmployee()->user);

        $this->getJson('/cuti/hitung?type=leave&start_date=2026-11-30&end_date=2026-12-02')
            ->assertOk()->assertJson(['days' => 3, 'remaining' => 12, 'problem' => null]);
        $this->getJson('/cuti/hitung?type=leave&start_date=2026-11-24&end_date=2026-11-24')
            ->assertOk()->assertJsonPath('problem', fn ($problem) => is_string($problem));
        $this->getJson('/cuti/hitung?type=ngawur&start_date=2026-11-30&end_date=2026-12-02')->assertStatus(422);
    }

    public function test_index_lists_only_own_requests_with_filters(): void
    {
        $employee = $this->makeEmployee();
        $this->leave($employee);
        $this->leave($employee, ['type' => 'sick', 'status' => 'approved', 'start_date' => '2026-03-02', 'end_date' => '2026-03-02', 'total_days' => 1]);
        $this->leave($this->makeEmployee());
        $this->actingAs($employee->user);

        $this->get('/cuti')->assertOk()->assertViewHas('requests', fn ($p) => $p->total() === 2);
        $this->get('/cuti?type=sick')->assertViewHas('requests', fn ($p) => $p->total() === 1);
        $this->get('/cuti?status=pending')->assertViewHas('requests', fn ($p) => $p->total() === 1);
        $this->get('/cuti?year=2025')->assertViewHas('requests', fn ($p) => $p->total() === 0);
    }

    public function test_show_and_attachment_access(): void
    {
        $manager = $this->makeEmployee(Role::Manager);
        $employee = $this->makeEmployee(Role::Employee, $manager);
        $stranger = $this->makeEmployee();
        Storage::disk('local')->put('leave-attachments/a.pdf', "%PDF-1.4\n");
        $leave = $this->leave($employee, ['attachment_path' => 'leave-attachments/a.pdf']);
        $without = $this->leave($employee, ['start_date' => '2026-12-10', 'end_date' => '2026-12-10', 'total_days' => 1]);

        $this->actingAs($employee->user)->get(route('leaves.show', $leave))->assertOk();
        $this->get(route('leaves.attachment', $leave))->assertOk();
        $this->get(route('leaves.attachment', $without))->assertNotFound();

        $this->actingAs($manager->user)->get(route('leaves.show', $leave))->assertOk();
        $this->actingAs(User::factory()->create(['role' => Role::Hrd]))->get(route('leaves.attachment', $leave))->assertOk();

        $this->actingAs($stranger->user)->get(route('leaves.show', $leave))->assertForbidden();
        $this->get(route('leaves.attachment', $leave))->assertForbidden();
    }

    public function test_owner_can_cancel_only_pending_requests(): void
    {
        $employee = $this->makeEmployee();
        $pending = $this->leave($employee);
        $approved = $this->leave($employee, ['status' => 'approved', 'start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'total_days' => 1]);
        $this->actingAs($employee->user);

        $this->postJson(route('leaves.cancel', $approved))->assertForbidden();
        $this->postJson(route('leaves.cancel', $pending))->assertOk();
        $this->assertSame('cancelled', $pending->fresh()->status->value);
        $this->postJson(route('leaves.cancel', $pending))->assertForbidden();

        $this->actingAs($this->makeEmployee()->user)->postJson(route('leaves.cancel', $approved))->assertForbidden();
    }
}
