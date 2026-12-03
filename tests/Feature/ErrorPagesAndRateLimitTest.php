<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class ErrorPagesAndRateLimitTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    public function test_error_pages_are_friendly_and_in_indonesian(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Employee]));

        $this->get('/karyawan')->assertForbidden()
            ->assertSee('Akses ditolak')
            ->assertSee('Anda tidak memiliki akses ke halaman ini.')
            ->assertSee('Kembali ke beranda');

        $this->get('/halaman-yang-tidak-ada')->assertNotFound()->assertSee('Halaman tidak ditemukan');

        $this->actingAs(User::factory()->create(['role' => Role::Hrd]))->get('/karyawan/999999')->assertNotFound();
    }

    public function test_attendance_endpoint_is_rate_limited_per_user(): void
    {
        $this->setUpWorkplace();
        $employee = $this->makeEmployee();
        $this->actingAs($employee->user);

        for ($i = 1; $i <= 30; $i++) {
            $this->postJson('/absensi/check-in', [])->assertStatus(422);
        }

        $this->postJson('/absensi/check-in', [])->assertStatus(429);

        // Pengguna lain tidak ikut terkunci.
        $this->actingAs($this->makeEmployee()->user)->postJson('/absensi/check-in', [])->assertStatus(422);
    }

    public function test_login_is_rate_limited_per_ip_and_shows_a_friendly_page(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->post('/login', ['email' => "orang{$i}@example.com", 'password' => 'salah'])->assertRedirect();
        }

        $this->post('/login', ['email' => 'orang21@example.com', 'password' => 'salah'])
            ->assertStatus(429)
            ->assertSee('Terlalu banyak permintaan');
    }
}
