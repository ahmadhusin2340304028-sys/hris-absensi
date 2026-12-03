<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

/**
 * Jaring pengaman hak akses: setiap route harus dijaga, dan setiap route baru yang tidak
 * dikelompokkan akan membuat tes ini gagal sehingga harus ditinjau dengan sengaja.
 */
class RouteAccessTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    /** Route yang hanya butuh login (hak aksesnya diatur policy atau milik sendiri). */
    private const AUTH_ONLY = [
        'dashboard', 'logout', 'password.edit', 'password.update', 'notifications.read-all', 'notifications.read',
        'employees.show', 'employees.photo',
        'leaves.index', 'leaves.create', 'leaves.preview', 'leaves.store', 'leaves.show', 'leaves.cancel', 'leaves.attachment',
        'attendance.index', 'attendance.check-in', 'attendance.check-out', 'attendance.history', 'attendance.photo',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-25 10:00:00');
        $this->setUpWorkplace();

        // Satu data untuk setiap jenis resource sehingga id 1 selalu ada (agar binding tidak 404).
        $target = $this->makeEmployee();
        Holiday::create(['holiday_date' => '2026-12-25', 'name' => 'Natal']);
        LeaveRequest::create([
            'employee_id' => $target->id, 'type' => 'leave', 'status' => 'pending', 'reason' => 'x',
            'start_date' => '2026-12-01', 'end_date' => '2026-12-01', 'total_days' => 1,
        ]);
        Attendance::create(['employee_id' => $target->id, 'attendance_date' => '2026-11-24', 'status' => 'present']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function userFor(Role $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function url(string $uri): string
    {
        $uri = str_replace('{format}', 'pdf', $uri);

        return '/'.ltrim(preg_replace('/\{[^}]+\}/', '1', $uri), '/');
    }

    /** @return array<int, LaravelRoute> */
    private function appRoutes(): array
    {
        return array_values(array_filter(
            Route::getRoutes()->getRoutes(),
            fn (LaravelRoute $route) => ! in_array($route->uri(), ['up', 'login'], true)
                && ! str_starts_with($route->uri(), 'storage')
                && ! str_starts_with($route->uri(), '_'),
        ));
    }

    /** @return array<int, string> */
    private function methods(LaravelRoute $route): array
    {
        return array_values(array_diff($route->methods(), ['HEAD']));
    }

    /** @return array<int, string>|null */
    private function allowedRoles(LaravelRoute $route): ?array
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'role:')) {
                return explode(',', substr($middleware, 5));
            }
        }

        return null;
    }

    public function test_guests_are_redirected_from_every_route(): void
    {
        $checked = 0;

        foreach ($this->appRoutes() as $route) {
            foreach ($this->methods($route) as $method) {
                $this->call($method, $this->url($route->uri()))
                    ->assertRedirect('/login');
                $checked++;
            }
        }

        $this->assertGreaterThan(40, $checked);
    }

    public function test_role_middleware_blocks_every_role_not_listed(): void
    {
        $users = collect(Role::cases())->mapWithKeys(fn (Role $role) => [$role->value => $this->userFor($role)]);
        $guarded = 0;

        foreach ($this->appRoutes() as $route) {
            $allowed = $this->allowedRoles($route);

            if ($allowed === null) {
                continue;
            }

            $guarded++;

            foreach ($users as $roleValue => $user) {
                foreach ($this->methods($route) as $method) {
                    $this->actingAs($user);
                    $status = $this->call($method, $this->url($route->uri()))->status();

                    if (in_array($roleValue, $allowed, true)) {
                        // Peran yang berhak tidak boleh ditolak oleh middleware (hasil lain seperti 200/302/404/422 wajar).
                        // Hanya GET yang dipanggil agar tidak mengubah data uji. Pengecualian: export (berat) dan
                        // edit penugasan (Manager lolos middleware tetapi dibatasi policy, dicek di test_page_access_matrix).
                        if ($method === 'GET' && ! in_array($route->getName(), ['reports.export', 'assignments.edit'], true)) {
                            $this->assertNotSame(403, $status, "{$roleValue} ditolak di {$method} {$route->uri()}");
                        }
                    } else {
                        $this->assertSame(403, $status, "{$roleValue} seharusnya 403 di {$method} {$route->uri()}");
                    }
                }
            }
        }

        $this->assertGreaterThan(20, $guarded);
    }

    public function test_routes_without_role_middleware_are_a_known_list(): void
    {
        $unexpected = [];

        foreach ($this->appRoutes() as $route) {
            if ($this->allowedRoles($route) !== null) {
                continue;
            }

            $name = $route->getName();

            // Pengalihan "/" ke dashboard tidak bernama.
            if ($name === null && $route->uri() === '/') {
                continue;
            }

            if (! in_array($name, self::AUTH_ONLY, true)) {
                $unexpected[] = ($name ?? '(tanpa nama)').' '.$route->uri();
            }
        }

        $this->assertSame([], $unexpected, 'Route baru tanpa middleware role harus ditambahkan ke daftar AUTH_ONLY dengan sengaja.');
    }

    public function test_page_access_matrix(): void
    {
        // [Karyawan, Manager, HRD, Admin]
        $matrix = [
            '/dashboard' => [200, 200, 200, 200],
            '/profil/kata-sandi' => [200, 200, 200, 200],
            '/dashboard/grafik' => [403, 200, 200, 200],
            '/departemen' => [403, 403, 200, 200],
            '/jabatan' => [403, 403, 200, 200],
            '/karyawan' => [403, 403, 200, 200],
            '/karyawan/create' => [403, 403, 200, 200],
            '/karyawan/1' => [403, 403, 200, 200],
            '/karyawan/1/edit' => [403, 403, 200, 200],
            '/karyawan/1/foto' => [403, 403, 404, 404],
            '/lokasi-absensi' => [403, 403, 200, 200],
            '/lokasi-absensi/create' => [403, 403, 200, 200],
            '/lokasi-absensi/1/edit' => [403, 403, 200, 200],
            '/shift' => [403, 403, 200, 200],
            '/jadwal-kerja' => [403, 403, 200, 200],
            '/hari-libur' => [403, 403, 200, 200],
            '/penugasan-shift' => [403, 200, 200, 200],
            '/penugasan-shift/create' => [403, 200, 200, 200],
            '/penugasan-shift/1/edit' => [403, 403, 200, 200],
            '/absensi' => [200, 200, 200, 200],
            '/absensi/riwayat' => [200, 200, 200, 200],
            '/absensi/rekap' => [403, 200, 200, 200],
            '/absensi/1/foto/masuk' => [403, 403, 404, 404],
            '/cuti' => [200, 200, 200, 200],
            '/cuti/ajukan' => [200, 200, 200, 200],
            '/cuti/1' => [403, 403, 200, 200],
            '/cuti/1/lampiran' => [403, 403, 404, 404],
            '/persetujuan' => [403, 200, 200, 200],
            '/laporan' => [403, 200, 200, 200],
        ];

        $roles = [Role::Employee, Role::Manager, Role::Hrd, Role::Admin];

        foreach ($roles as $index => $role) {
            $this->actingAs($this->userFor($role));

            foreach ($matrix as $url => $expected) {
                $this->assertSame($expected[$index], $this->get($url)->status(), "{$role->value} -> GET {$url}");
            }
        }
    }
}
