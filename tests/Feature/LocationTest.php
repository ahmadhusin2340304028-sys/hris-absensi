<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AttendanceLocation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocationTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsRole(Role $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Kantor Pusat',
            'address' => 'Jl. Contoh 1',
            'latitude' => -6.1753924,
            'longitude' => 106.8271528,
            'radius_m' => 100,
            'is_active' => 1,
        ], $override);
    }

    public function test_only_admin_and_hrd_can_manage_locations(): void
    {
        foreach ([Role::Employee, Role::Manager] as $role) {
            $this->actingAsRole($role);
            $this->get('/lokasi-absensi')->assertForbidden();
            $this->post('/lokasi-absensi', $this->payload())->assertForbidden();
        }

        $this->actingAsRole(Role::Hrd);
        $this->get('/lokasi-absensi')->assertOk();
        $this->get('/lokasi-absensi/create')->assertOk()->assertSee('locationMap', false);
    }

    public function test_search_and_status_filter(): void
    {
        AttendanceLocation::create(['name' => 'Kantor Pusat', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100]);
        AttendanceLocation::create(['name' => 'Gudang Timur', 'latitude' => -6.3, 'longitude' => 106.9, 'radius_m' => 100, 'is_active' => false]);
        $this->actingAsRole(Role::Hrd);

        $this->get('/lokasi-absensi?q=gudang')->assertSee('Gudang Timur')->assertDontSee('Kantor Pusat');
        $this->get('/lokasi-absensi?status=aktif')->assertSee('Kantor Pusat')->assertDontSee('Gudang Timur');
    }

    public function test_store_validation_and_success(): void
    {
        $hrd = $this->actingAsRole(Role::Hrd);

        $this->post('/lokasi-absensi', $this->payload(['name' => '', 'latitude' => 95, 'radius_m' => 5]))
            ->assertSessionHasErrors(['name', 'latitude', 'radius_m']);
        $this->post('/lokasi-absensi', $this->payload(['latitude' => null, 'longitude' => null]))
            ->assertSessionHasErrors(['latitude', 'longitude']);

        $this->post('/lokasi-absensi', $this->payload(['is_active' => 0]))->assertRedirect(route('locations.index'));

        $location = AttendanceLocation::firstOrFail();
        $this->assertFalse($location->is_active);
        $this->assertSame(100, $location->radius_m);
        $this->assertDatabaseHas('activity_logs', ['action' => 'location.created', 'user_id' => $hrd->id]);
    }

    public function test_update_location(): void
    {
        $location = AttendanceLocation::create(['name' => 'Lama', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100]);
        $this->actingAsRole(Role::Hrd);

        $this->get("/lokasi-absensi/{$location->id}/edit")->assertOk()->assertSee('Lama');
        $this->put("/lokasi-absensi/{$location->id}", $this->payload(['name' => 'Baru', 'radius_m' => 250]))
            ->assertRedirect(route('locations.index'));

        $this->assertDatabaseHas('attendance_locations', ['id' => $location->id, 'name' => 'Baru', 'radius_m' => 250]);
    }

    public function test_delete_is_blocked_while_assigned_to_employees(): void
    {
        $location = AttendanceLocation::create(['name' => 'Dipakai', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100]);
        $free = AttendanceLocation::create(['name' => 'Bebas', 'latitude' => -6.3, 'longitude' => 106.8, 'radius_m' => 100]);

        $user = User::factory()->create(['role' => Role::Employee]);
        $employee = Employee::create([
            'user_id' => $user->id,
            'department_id' => Department::create(['name' => 'Umum', 'code' => 'GEN'])->id,
            'position_id' => Position::create(['name' => 'Staf'])->id,
            'employee_number' => 'E-1',
            'join_date' => '2026-01-01',
        ]);
        $employee->locations()->attach($location->id);
        $this->actingAsRole(Role::Hrd);

        $this->deleteJson("/lokasi-absensi/{$location->id}")->assertStatus(409);
        $this->assertNotSoftDeleted($location);

        $this->deleteJson("/lokasi-absensi/{$free->id}")->assertOk();
        $this->assertSoftDeleted($free);
    }
}
