<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    private const SCRIPT = '<script>alert(1)</script>';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2026-11-25 08:05:00');
        $this->setUpWorkplace();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_user_input_is_escaped_in_pages(): void
    {
        $hrd = User::factory()->create(['role' => Role::Hrd]);
        $employee = $this->makeEmployee();
        $employee->user->update(['name' => self::SCRIPT]);
        $employee->update(['address' => self::SCRIPT]);
        Department::create(['name' => self::SCRIPT, 'code' => 'XSS']);
        $leave = LeaveRequest::create([
            'employee_id' => $employee->id, 'type' => 'leave', 'status' => 'pending', 'reason' => self::SCRIPT,
            'start_date' => '2026-12-01', 'end_date' => '2026-12-01', 'total_days' => 1,
        ]);
        Attendance::create(['employee_id' => $employee->id, 'attendance_date' => '2026-11-24', 'status' => 'late', 'late_minutes' => 5]);

        $this->actingAs($hrd);

        foreach ([
            '/karyawan', route('employees.show', $employee), route('employees.edit', $employee), '/departemen',
            route('leaves.show', $leave), '/persetujuan', '/absensi/rekap', '/laporan?type=keterlambatan&from=2026-11-01&to=2026-11-30',
            '/laporan?type=rekap&from=2026-11-01&to=2026-11-30', '/dashboard',
        ] as $url) {
            $response = $this->get($url)->assertOk();
            $this->assertStringNotContainsString(self::SCRIPT, $response->getContent(), "Tidak di-escape di {$url}");
        }
    }

    public function test_search_input_cannot_widen_or_break_queries(): void
    {
        $hrd = User::factory()->create(['role' => Role::Hrd]);
        $this->makeEmployee();
        $this->makeEmployee();
        $this->actingAs($hrd);

        foreach (['%', '_', "' OR 1=1 --", '\\', '"; DROP TABLE employees; --'] as $term) {
            $this->get('/karyawan?'.http_build_query(['q' => $term]))
                ->assertOk()
                ->assertViewHas('employees', fn ($page) => $page->total() === 0);
        }

        $this->get('/karyawan?department_id=1%20OR%201=1')->assertOk();
        $this->assertSame(2, Employee::count());
    }

    public function test_mass_assignment_cannot_escalate_a_leave_request(): void
    {
        $employee = $this->makeEmployee();
        $other = $this->makeEmployee();

        $this->actingAs($employee->user)->post('/cuti', [
            'type' => 'leave', 'start_date' => '2026-11-30', 'end_date' => '2026-12-01', 'reason' => 'Uji',
            'employee_id' => $other->id, 'status' => 'approved', 'total_days' => 99, 'approved_by' => $other->user->id,
        ])->assertSessionHasNoErrors();

        $leave = LeaveRequest::firstOrFail();
        $this->assertSame($employee->id, $leave->employee_id);
        $this->assertSame('pending', $leave->status->value);
        $this->assertSame(2, $leave->total_days);
        $this->assertNull($leave->approved_by);
    }

    public function test_attendance_always_belongs_to_the_authenticated_employee(): void
    {
        $employee = $this->makeEmployee();
        $other = $this->makeEmployee();
        [$lat, $lng] = $this->atOffice();

        $this->actingAs($employee->user)->post('/absensi/check-in', [
            'latitude' => $lat, 'longitude' => $lng, 'accuracy' => 5, 'selfie' => $this->selfie(),
            'employee_id' => $other->id, 'status' => 'present', 'late_minutes' => 0,
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame([$employee->id], Attendance::pluck('employee_id')->all());
    }

    public function test_a_role_cannot_be_self_assigned_through_any_form(): void
    {
        $employee = $this->makeEmployee();

        // Karyawan tidak punya akses ke pengelolaan karyawan sama sekali.
        $this->actingAs($employee->user)
            ->put(route('employees.update', $employee), ['role' => 'admin'])
            ->assertForbidden();
        $this->assertSame(Role::Employee, $employee->user->fresh()->role);
    }

    public function test_login_and_logout_cycle(): void
    {
        $employee = $this->makeEmployee();

        $this->post('/login', ['email' => $employee->user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($employee->user);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_deactivated_user_loses_the_open_session(): void
    {
        $employee = $this->makeEmployee();
        $this->actingAs($employee->user)->get('/dashboard')->assertOk();

        $employee->user->update(['is_active' => false]);

        $this->get('/dashboard')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_deactivated_user_gets_403_for_json_requests(): void
    {
        $employee = $this->makeEmployee();
        $this->actingAs($employee->user);
        $employee->user->update(['is_active' => false]);

        $this->getJson('/cuti/hitung?type=leave&start_date=2026-11-30&end_date=2026-12-01')->assertForbidden();
        $this->assertGuest();
    }

    public function test_private_uploads_are_not_served_from_the_public_disk(): void
    {
        $employee = $this->makeEmployee();
        $this->actingAs($employee->user)->post('/absensi/check-in', [
            'latitude' => $this->atOffice()[0], 'longitude' => $this->atOffice()[1], 'accuracy' => 5, 'selfie' => $this->selfie(),
        ], ['Accept' => 'application/json'])->assertOk();

        Storage::fake('public');
        $path = Attendance::firstOrFail()->check_in_photo;

        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_demo_accounts_are_hidden_outside_local_environment(): void
    {
        app()->detectEnvironment(fn () => 'production');
        $this->get('/login')->assertOk()->assertDontSee('Akun uji');

        app()->detectEnvironment(fn () => 'local');
        $this->get('/login')->assertOk()->assertSee('Akun uji');
    }
}
