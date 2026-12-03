<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class AttendanceHttpTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    private const JSON = ['Accept' => 'application/json'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow('2026-11-25 08:05:00'); // Rabu
        $this->setUpWorkplace();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function actionData(array $override = []): array
    {
        [$lat, $lng] = $this->atOffice();

        return array_merge(['latitude' => $lat, 'longitude' => $lng, 'accuracy' => 8, 'selfie' => $this->selfie()], $override);
    }

    private function record(Employee $employee, string $status, string $date = '2026-11-25', array $extra = []): Attendance
    {
        return Attendance::create(array_merge([
            'employee_id' => $employee->id, 'attendance_date' => $date, 'status' => $status, 'shift_id' => $this->shift->id,
        ], $extra));
    }

    public function test_attendance_page_states(): void
    {
        $employee = $this->makeEmployee();

        $this->actingAs($employee->user)->get('/absensi')
            ->assertOk()->assertSee('attendanceApp', false)->assertSee('Check-in sekarang');

        Carbon::setTestNow('2026-11-25 18:00:00');
        $this->get('/absensi')->assertOk()->assertSee('sudah berakhir')->assertDontSee('attendanceApp', false);

        $withoutProfile = User::factory()->create(['role' => Role::Employee]);
        $this->actingAs($withoutProfile)->get('/absensi')->assertOk()->assertSee('belum dibuat');
    }

    public function test_check_in_and_check_out_via_json(): void
    {
        $employee = $this->makeEmployee();
        $this->actingAs($employee->user);

        $this->post('/absensi/check-in', $this->actionData(), self::JSON)
            ->assertOk()
            ->assertJson(['status' => 'present', 'message' => 'Check-in berhasil pukul 08:05.']);

        Carbon::setTestNow('2026-11-25 17:30:00');
        $this->post('/absensi/check-out', $this->actionData(), self::JSON)
            ->assertOk()
            ->assertJsonPath('message', 'Check-out berhasil pukul 17:30. Durasi kerja 9 jam 25 menit.');
    }

    public function test_late_message_mentions_minutes(): void
    {
        Carbon::setTestNow('2026-11-25 08:20:00');

        $this->actingAs($this->makeEmployee()->user)
            ->post('/absensi/check-in', $this->actionData(), self::JSON)
            ->assertOk()
            ->assertJson(['status' => 'late', 'message' => 'Check-in tercatat pukul 08:20. Anda terlambat 20 menit.']);
    }

    public function test_rule_violation_returns_422_with_message(): void
    {
        [$lat, $lng] = $this->farAway();

        $this->actingAs($this->makeEmployee()->user)
            ->post('/absensi/check-in', $this->actionData(['latitude' => $lat, 'longitude' => $lng]), self::JSON)
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'dari Kantor'));
    }

    public function test_input_validation_and_authorization(): void
    {
        $employee = $this->makeEmployee();
        $this->actingAs($employee->user);

        $this->post('/absensi/check-in', $this->actionData(['latitude' => null]), self::JSON)
            ->assertStatus(422)->assertJsonValidationErrors('latitude');
        $this->post('/absensi/check-in', $this->actionData(['latitude' => 120]), self::JSON)
            ->assertStatus(422)->assertJsonValidationErrors('latitude');

        $withoutProfile = User::factory()->create(['role' => Role::Employee]);
        $this->actingAs($withoutProfile)->post('/absensi/check-in', $this->actionData(), self::JSON)->assertForbidden();

        auth()->logout();
        $this->post('/absensi/check-in', $this->actionData(), self::JSON)->assertUnauthorized();
    }

    public function test_history_shows_only_own_records_with_filters(): void
    {
        $employee = $this->makeEmployee();
        $other = $this->makeEmployee();
        $this->record($employee, 'present', '2026-11-24');
        $this->record($employee, 'late', '2026-11-25', ['late_minutes' => 15]);
        $this->record($employee, 'present', '2026-10-30');
        $this->record($other, 'present', '2026-11-25');

        $this->actingAs($employee->user);

        $this->get('/absensi/riwayat?month=2026-11')->assertOk()
            ->assertViewHas('records', fn ($records) => $records->total() === 2);
        $this->get('/absensi/riwayat?month=2026-11&status=late')
            ->assertViewHas('records', fn ($records) => $records->total() === 1);
        $this->get('/absensi/riwayat?month=2026-10')
            ->assertViewHas('records', fn ($records) => $records->total() === 1);
        $this->get('/absensi/riwayat?month=ngawur')->assertOk()
            ->assertViewHas('month', fn ($month) => $month->format('Y-m') === '2026-11');
    }

    public function test_selfie_is_served_only_to_authorized_users(): void
    {
        $manager = $this->makeEmployee(Role::Manager);
        $member = $this->makeEmployee(Role::Employee, $manager);
        $stranger = $this->makeEmployee();
        Storage::disk('local')->put('attendance-selfies/a.png', base64_decode(self::PNG));
        $record = $this->record($member, 'present', '2026-11-25', ['check_in_at' => '2026-11-25 08:00:00', 'check_in_photo' => 'attendance-selfies/a.png']);
        $url = route('attendance.photo', [$record, 'masuk']);

        $this->actingAs($member->user)->get($url)->assertOk();
        $this->actingAs($manager->user)->get($url)->assertOk();
        $this->actingAs(User::factory()->create(['role' => Role::Hrd]))->get($url)->assertOk();
        $this->actingAs($stranger->user)->get($url)->assertForbidden();

        $this->actingAs($member->user)->get(route('attendance.photo', [$record, 'pulang']))->assertNotFound();
        $this->get(route('attendance.photo', [$record, 'lain']))->assertNotFound();
    }

    public function test_recap_access_and_scope(): void
    {
        $manager = $this->makeEmployee(Role::Manager);
        $member = $this->makeEmployee(Role::Employee, $manager);
        $outsider = $this->makeEmployee();

        $this->actingAs($outsider->user)->get('/absensi/rekap')->assertForbidden();

        $this->actingAs($manager->user)->get('/absensi/rekap')->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $member->id);

        $this->actingAs(User::factory()->create(['role' => Role::Hrd]))->get('/absensi/rekap')
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 3);
    }

    public function test_daily_recap_statuses_and_filters(): void
    {
        $present = $this->makeEmployee();
        $missing = $this->makeEmployee();
        $this->record($present, 'present', '2026-11-25', ['check_in_at' => '2026-11-25 08:00:00']);

        $this->actingAs(User::factory()->create(['role' => Role::Hrd]));

        $this->get('/absensi/rekap?mode=harian&date=2026-11-25')->assertOk()->assertSee('Belum absen');
        $this->get('/absensi/rekap?mode=harian&date=2026-11-25&status=none')
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $missing->id);
        $this->get('/absensi/rekap?mode=harian&date=2026-11-25&status=present')
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $present->id);
        $this->get('/absensi/rekap?mode=harian&date=2026-11-24')->assertSee('Tanpa catatan');
        $this->get('/absensi/rekap?mode=harian&date=2026-11-28')->assertSee('Libur');
    }

    public function test_summary_recap_counts_per_employee(): void
    {
        $employee = $this->makeEmployee();
        $this->record($employee, 'present', '2026-11-23', ['work_minutes' => 480]);
        $this->record($employee, 'late', '2026-11-24', ['late_minutes' => 15, 'work_minutes' => 470]);
        $this->record($employee, 'sick', '2026-11-25');
        $this->record($employee, 'absent', '2026-10-01');

        $this->actingAs(User::factory()->create(['role' => Role::Admin]));

        $this->get('/absensi/rekap?mode=ringkasan&from=2026-11-01&to=2026-11-30')->assertOk()
            ->assertViewHas('rows', function ($rows) {
                $stats = $rows->first()->stats;

                return $stats['present'] === 1 && $stats['late'] === 1 && $stats['sick'] === 1
                    && $stats['absent'] === 0 && $stats['late_minutes'] === 15 && $stats['work_minutes'] === 950;
            });

        // from/to tertukar dirapikan otomatis
        $this->get('/absensi/rekap?mode=ringkasan&from=2026-11-30&to=2026-11-01')
            ->assertViewHas('from', fn ($from) => $from->toDateString() === '2026-11-01');
    }
}
