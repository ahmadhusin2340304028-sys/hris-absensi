<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

/**
 * Skenario menyeluruh dari sudut pandang pengguna: login, absen, ajukan cuti,
 * disetujui atasan, diblokir saat absen, tampil di laporan, lalu keluar.
 */
class FullFlowTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_an_employee_workday_from_login_to_report(): void
    {
        Storage::fake('local');
        Carbon::setTestNow('2026-11-25 08:05:00'); // Rabu
        $this->setUpWorkplace();

        $manager = $this->makeEmployee(Role::Manager);
        $employee = $this->makeEmployee(Role::Employee, $manager);
        $hrd = User::factory()->create(['role' => Role::Hrd]);
        $json = ['Accept' => 'application/json'];
        [$lat, $lng] = $this->atOffice();
        $position = ['latitude' => $lat, 'longitude' => $lng, 'accuracy' => 8];

        // 1. Login
        $this->post('/login', ['email' => $employee->user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($employee->user);
        $this->actingAs($employee->user);
        $this->get('/dashboard')->assertOk()->assertSee('Absen sekarang');

        // 2. Check-in dan check-out
        $this->get('/absensi')->assertOk()->assertSee('Check-in sekarang');
        $this->post('/absensi/check-in', $position + ['selfie' => $this->selfie()], $json)
            ->assertOk()->assertJson(['status' => 'present']);

        Carbon::setTestNow('2026-11-25 17:30:00');
        $this->get('/absensi')->assertOk()->assertSee('Check-out sekarang');
        $this->post('/absensi/check-out', $position + ['selfie' => $this->selfie()], $json)
            ->assertOk()->assertJsonPath('message', 'Check-out berhasil pukul 17:30. Durasi kerja 9 jam 25 menit.');
        $this->get('/absensi')->assertSee('Absensi hari ini sudah lengkap');

        // 3. Ajukan cuti Senin-Selasa depan
        $this->post('/cuti', ['type' => 'leave', 'start_date' => '2026-11-30', 'end_date' => '2026-12-01', 'reason' => 'Acara keluarga'])
            ->assertSessionHasNoErrors();
        $leave = LeaveRequest::firstOrFail();
        $this->assertSame(2, $leave->total_days);
        $this->assertSame(1, $manager->user->unreadNotifications()->count());
        $this->assertSame(1, $hrd->unreadNotifications()->count());

        // 4. Atasan menyetujui
        $this->actingAs($manager->user)->get('/persetujuan')
            ->assertOk()->assertViewHas('requests', fn ($page) => $page->total() === 1);
        $this->putJson(route('approvals.approve', $leave), ['note' => 'Silakan'])->assertOk();

        // 5. Pemohon menerima kabar dan tidak bisa absen pada hari cuti
        $this->actingAs($employee->user)->get('/cuti')
            ->assertViewHas('requests', fn ($page) => $page->first()->status->value === 'approved');
        $this->assertTrue($employee->user->notifications()->get()->contains(fn ($n) => ($n->data['title'] ?? null) === 'Pengajuan disetujui'));

        Carbon::setTestNow('2026-11-30 08:00:00');
        $this->post('/absensi/check-in', $position + ['selfie' => $this->selfie()], $json)
            ->assertStatus(422)->assertJsonPath('message', fn ($message) => str_contains($message, 'cuti'));

        // 6. HRD melihat laporan
        $this->actingAs($hrd);
        $this->get('/laporan?type=rekap&from=2026-11-01&to=2026-11-30')->assertOk()
            ->assertViewHas('rows', function ($rows) use ($employee) {
                $row = $rows->getCollection()->firstWhere(0, $employee->employee_number);

                // hadir 1 hari, pulang 17:30 = lembur 30 menit (batas lembur shift 30 menit)
                return $row !== null && $row[3] === 1 && $row[11] === 30;
            });
        $this->get('/laporan?type=lembur&from=2026-11-01&to=2026-11-30')
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 1);

        // 7. Jejak audit dan keluar
        foreach (['auth.login', 'leave.submitted', 'leave.approved'] as $action) {
            $this->assertDatabaseHas('activity_logs', ['action' => $action]);
        }
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
