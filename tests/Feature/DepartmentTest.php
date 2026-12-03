<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(Role $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function actingHrd(): User
    {
        $user = $this->makeUser(Role::Hrd);
        $this->actingAs($user);

        return $user;
    }

    public function test_only_admin_and_hrd_can_open_the_page(): void
    {
        foreach ([Role::Employee, Role::Manager] as $role) {
            $this->actingAs($this->makeUser($role))->get('/departemen')->assertForbidden();
        }

        foreach ([Role::Hrd, Role::Admin] as $role) {
            $this->actingAs($this->makeUser($role))->get('/departemen')->assertOk();
        }
    }

    public function test_search_filters_the_list(): void
    {
        Department::create(['name' => 'Keuangan', 'code' => 'FIN']);
        Department::create(['name' => 'Pemasaran', 'code' => 'MKT']);
        $this->actingHrd();

        $this->get('/departemen?q=keu')->assertSee('Keuangan')->assertDontSee('Pemasaran');
        $this->get('/departemen?q=MKT')->assertSee('Pemasaran')->assertDontSee('Keuangan');
    }

    public function test_filter_by_employee_presence(): void
    {
        $filled = Department::create(['name' => 'Berisi', 'code' => 'FUL']);
        Department::create(['name' => 'Kosong', 'code' => 'EMP']);
        $this->createEmployeeIn($filled);
        $this->actingHrd();

        $this->get('/departemen?filter=berisi')->assertSee('Berisi')->assertDontSee('Kosong');
        $this->get('/departemen?filter=kosong')->assertSee('Kosong')->assertDontSee('Berisi');
    }

    public function test_list_is_paginated(): void
    {
        foreach (range(1, 12) as $i) {
            Department::create(['name' => "Dept $i", 'code' => "D$i"]);
        }
        $this->actingHrd();

        $this->get('/departemen')->assertOk()->assertSee('page=2', false);
    }

    public function test_store_creates_department_and_logs_activity(): void
    {
        $hrd = $this->actingHrd();

        $this->postJson('/departemen', ['name' => 'Keuangan', 'code' => 'fin'])->assertCreated();

        $this->assertDatabaseHas('departments', ['name' => 'Keuangan', 'code' => 'FIN']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'department.created', 'user_id' => $hrd->id]);
    }

    public function test_store_validates_input(): void
    {
        $this->actingHrd();

        $this->postJson('/departemen', ['name' => '', 'code' => 'a b'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'code']);
    }

    public function test_name_and_code_must_be_unique(): void
    {
        Department::create(['name' => 'Keuangan', 'code' => 'FIN']);
        $this->actingHrd();

        $this->postJson('/departemen', ['name' => 'Keuangan', 'code' => 'FIN'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'code']);
    }

    public function test_update_changes_department(): void
    {
        $department = Department::create(['name' => 'Lama', 'code' => 'OLD']);
        $this->actingHrd();

        $this->putJson("/departemen/{$department->id}", ['name' => 'Baru', 'code' => 'OLD'])->assertOk();

        $this->assertDatabaseHas('departments', ['id' => $department->id, 'name' => 'Baru']);
    }

    public function test_empty_department_can_be_deleted(): void
    {
        $department = Department::create(['name' => 'Sementara', 'code' => 'TMP']);
        $this->actingHrd();

        $this->deleteJson("/departemen/{$department->id}")->assertOk();

        $this->assertSoftDeleted($department);
    }

    public function test_department_with_employees_cannot_be_deleted(): void
    {
        $department = Department::create(['name' => 'Terisi', 'code' => 'USE']);
        $this->createEmployeeIn($department);
        $this->actingHrd();

        $this->deleteJson("/departemen/{$department->id}")->assertStatus(409);

        $this->assertNotSoftDeleted($department);
    }

    private function createEmployeeIn(Department $department): Employee
    {
        $position = Position::firstOrCreate(['name' => 'Staf']);
        $user = $this->makeUser(Role::Employee);

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $department->id,
            'position_id' => $position->id,
            'employee_number' => 'E-'.$user->id,
            'join_date' => '2026-01-01',
        ]);
    }
}
