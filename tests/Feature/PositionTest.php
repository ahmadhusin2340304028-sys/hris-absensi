<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PositionTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsRole(Role $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    public function test_only_admin_and_hrd_can_open_the_page(): void
    {
        foreach ([Role::Employee, Role::Manager] as $role) {
            $this->actingAsRole($role);
            $this->get('/jabatan')->assertForbidden();
        }

        $this->actingAsRole(Role::Hrd);
        $this->get('/jabatan')->assertOk();
    }

    public function test_search_filters_the_list(): void
    {
        Position::create(['name' => 'Akuntan']);
        Position::create(['name' => 'Satpam']);
        $this->actingAsRole(Role::Hrd);

        $this->get('/jabatan?q=akun')->assertSee('Akuntan')->assertDontSee('Satpam');
    }

    public function test_crud_and_validation(): void
    {
        $hrd = $this->actingAsRole(Role::Hrd);

        $this->postJson('/jabatan', ['name' => ''])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson('/jabatan', ['name' => 'Akuntan'])->assertCreated();
        $this->postJson('/jabatan', ['name' => 'Akuntan'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->assertDatabaseHas('activity_logs', ['action' => 'position.created', 'user_id' => $hrd->id]);

        $position = Position::firstWhere('name', 'Akuntan');
        $this->putJson("/jabatan/{$position->id}", ['name' => 'Akuntan Senior'])->assertOk();
        $this->assertDatabaseHas('positions', ['id' => $position->id, 'name' => 'Akuntan Senior']);

        $this->deleteJson("/jabatan/{$position->id}")->assertOk();
        $this->assertSoftDeleted($position);
    }

    public function test_position_in_use_cannot_be_deleted(): void
    {
        $position = Position::create(['name' => 'Terpakai']);
        $department = Department::create(['name' => 'Umum', 'code' => 'GEN']);
        $user = User::factory()->create(['role' => Role::Employee]);
        Employee::create([
            'user_id' => $user->id,
            'department_id' => $department->id,
            'position_id' => $position->id,
            'employee_number' => 'E-1',
            'join_date' => '2026-01-01',
        ]);
        $this->actingAsRole(Role::Hrd);

        $this->deleteJson("/jabatan/{$position->id}")->assertStatus(409);

        $this->assertNotSoftDeleted($position);
    }
}
