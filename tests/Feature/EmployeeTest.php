<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AttendanceLocation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Services\EmployeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EmployeeTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private function makeEmployee(Role $role = Role::Employee, ?Employee $supervisor = null): Employee
    {
        $department = Department::firstOrCreate(['code' => 'GEN'], ['name' => 'Umum']);
        $position = Position::firstOrCreate(['name' => 'Staf']);
        $user = User::factory()->create(['role' => $role]);

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $department->id,
            'position_id' => $position->id,
            'supervisor_id' => $supervisor?->id,
            'employee_number' => 'T-'.$user->id,
            'join_date' => '2026-01-01',
        ]);
    }

    private function actingAsRole(Role $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    /** @return array<string, mixed> */
    private function newPayload(array $override = []): array
    {
        $department = Department::firstOrCreate(['code' => 'GEN'], ['name' => 'Umum']);
        $position = Position::firstOrCreate(['name' => 'Staf']);

        return array_merge([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'rahasia123',
            'role' => 'employee',
            'is_active' => 1,
            'department_id' => $department->id,
            'position_id' => $position->id,
            'employment_status' => 'permanent',
            'join_date' => '2026-01-05',
            'leave_quota' => 12,
        ], $override);
    }

    /** @return array<string, mixed> */
    private function formFor(Employee $employee, array $override = []): array
    {
        return array_merge([
            'name' => $employee->user->name,
            'email' => $employee->user->email,
            'role' => $employee->user->role->value,
            'is_active' => 1,
            'department_id' => $employee->department_id,
            'position_id' => $employee->position_id,
            'employment_status' => 'permanent',
            'join_date' => '2026-01-01',
            'leave_quota' => 12,
        ], $override);
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('foto.png', base64_decode(self::PNG));
    }

    public function test_only_admin_and_hrd_can_manage_employees(): void
    {
        foreach ([Role::Employee, Role::Manager] as $role) {
            $this->actingAsRole($role);
            $this->get('/karyawan')->assertForbidden();
            $this->get('/karyawan/create')->assertForbidden();
        }

        $this->actingAsRole(Role::Hrd);
        $this->get('/karyawan')->assertOk();
        $this->get('/karyawan/create')->assertOk();
    }

    public function test_index_search_and_filters(): void
    {
        $alpha = $this->makeEmployee();
        $alpha->user->update(['name' => 'Alpha Wijaya']);
        $beta = $this->makeEmployee();
        $beta->user->update(['name' => 'Beta Santoso']);
        $other = Department::create(['name' => 'Gudang', 'code' => 'WH']);
        $beta->update(['department_id' => $other->id, 'employment_status' => 'contract']);
        $this->actingAsRole(Role::Hrd);

        $this->get('/karyawan?q=alpha')->assertSee('Alpha Wijaya')->assertDontSee('Beta Santoso');
        $this->get('/karyawan?department_id='.$other->id)->assertSee('Beta Santoso')->assertDontSee('Alpha Wijaya');
        $this->get('/karyawan?status=contract')->assertSee('Beta Santoso')->assertDontSee('Alpha Wijaya');

        $alpha->user->update(['is_active' => false]);
        $this->get('/karyawan?account=nonaktif')->assertSee('Alpha Wijaya')->assertDontSee('Beta Santoso');
    }

    public function test_store_creates_account_and_employee(): void
    {
        $location = AttendanceLocation::create(['name' => 'Kantor', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100]);
        $hrd = $this->actingAsRole(Role::Hrd);

        $this->post(route('employees.store'), $this->newPayload(['location_ids' => [$location->id]]))
            ->assertRedirect();

        $employee = Employee::whereHas('user', fn ($q) => $q->where('email', 'budi@example.com'))->firstOrFail();

        $this->assertSame('EMP-0001', $employee->employee_number);
        $this->assertTrue(Hash::check('rahasia123', $employee->user->password));
        $this->assertSame(Role::Employee, $employee->user->role);
        $this->assertNotNull($employee->user->email_verified_at);
        $this->assertSame([$location->id], $employee->locations()->pluck('attendance_locations.id')->all());
        $this->assertDatabaseHas('activity_logs', ['action' => 'employee.created', 'user_id' => $hrd->id]);
    }

    public function test_store_validation(): void
    {
        $this->actingAsRole(Role::Hrd);

        $this->post(route('employees.store'), [])
            ->assertSessionHasErrors(['name', 'email', 'password', 'role', 'department_id', 'position_id', 'employment_status', 'join_date', 'leave_quota']);

        $existing = $this->makeEmployee();
        $this->post(route('employees.store'), $this->newPayload([
            'email' => $existing->user->email,
            'id_number' => '123',
            'end_date' => '2025-12-31',
            'phone' => 'abc',
        ]))->assertSessionHasErrors(['email', 'id_number', 'end_date', 'phone']);
    }

    public function test_role_assignment_is_limited_by_actor(): void
    {
        $this->actingAsRole(Role::Hrd);
        $this->post(route('employees.store'), $this->newPayload(['role' => 'admin']))->assertSessionHasErrors('role');
        $this->post(route('employees.store'), $this->newPayload(['role' => 'hrd']))->assertSessionHasErrors('role');

        $this->actingAsRole(Role::Admin);
        $this->post(route('employees.store'), $this->newPayload(['role' => 'hrd']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'budi@example.com', 'role' => 'hrd']);
    }

    public function test_update_changes_user_and_employee_and_keeps_password_when_blank(): void
    {
        $employee = $this->makeEmployee();
        $oldHash = $employee->user->password;
        $this->actingAsRole(Role::Hrd);

        $this->put(route('employees.update', $employee), $this->formFor($employee, [
            'name' => 'Nama Baru',
            'phone' => '081234567890',
            'leave_quota' => 14,
            'is_active' => 0,
        ]))->assertRedirect(route('employees.show', $employee));

        $employee->refresh()->load('user');
        $this->assertSame('Nama Baru', $employee->user->name);
        $this->assertFalse($employee->user->is_active);
        $this->assertSame('081234567890', $employee->phone);
        $this->assertSame(14, $employee->leave_quota);
        $this->assertSame($oldHash, $employee->user->password);

        $this->put(route('employees.update', $employee), $this->formFor($employee, ['password' => 'sandibaru123']));
        $this->assertTrue(Hash::check('sandibaru123', $employee->user->fresh()->password));
    }

    public function test_hrd_cannot_edit_admin_or_hrd_accounts_but_can_edit_managers(): void
    {
        $admin = $this->makeEmployee(Role::Admin);
        $hr = $this->makeEmployee(Role::Hrd);
        $manager = $this->makeEmployee(Role::Manager);
        $this->actingAsRole(Role::Hrd);

        $this->get(route('employees.edit', $admin))->assertForbidden();
        $this->get(route('employees.edit', $hr))->assertForbidden();
        $this->put(route('employees.update', $admin), $this->formFor($admin))->assertForbidden();
        $this->get(route('employees.edit', $manager))->assertOk();
    }

    public function test_user_cannot_change_own_role_or_deactivate_self(): void
    {
        $adminEmployee = $this->makeEmployee(Role::Admin);
        $this->actingAs($adminEmployee->user);

        $this->put(route('employees.update', $adminEmployee), $this->formFor($adminEmployee, ['role' => 'employee']))
            ->assertSessionHasErrors('role');
        $this->put(route('employees.update', $adminEmployee), $this->formFor($adminEmployee, ['is_active' => 0]))
            ->assertSessionHasErrors('is_active');
    }

    public function test_supervisor_loop_is_rejected(): void
    {
        $boss = $this->makeEmployee();
        $member = $this->makeEmployee(Role::Employee, $boss);
        $this->actingAsRole(Role::Hrd);

        $this->put(route('employees.update', $boss), $this->formFor($boss, ['supervisor_id' => $member->id]))
            ->assertSessionHasErrors('supervisor_id');
        $this->put(route('employees.update', $boss), $this->formFor($boss, ['supervisor_id' => $boss->id]))
            ->assertSessionHasErrors('supervisor_id');
    }

    public function test_photo_upload_replace_and_remove(): void
    {
        Storage::fake('local');
        $this->actingAsRole(Role::Hrd);

        $this->post(route('employees.store'), $this->newPayload(['photo' => $this->png()]))->assertSessionHasNoErrors();
        $employee = Employee::firstOrFail();
        $first = $employee->photo_path;
        $this->assertNotNull($first);
        Storage::disk('local')->assertExists($first);

        $this->put(route('employees.update', $employee), $this->formFor($employee, ['photo' => $this->png()]));
        $second = $employee->fresh()->photo_path;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);

        $this->put(route('employees.update', $employee), $this->formFor($employee, ['remove_photo' => 1]));
        $this->assertNull($employee->fresh()->photo_path);
        Storage::disk('local')->assertMissing($second);
    }

    public function test_non_image_photo_is_rejected(): void
    {
        Storage::fake('local');
        $this->actingAsRole(Role::Hrd);

        $this->post(route('employees.store'), $this->newPayload([
            'photo' => UploadedFile::fake()->createWithContent('x.png', '<?php echo 1;'),
        ]))->assertSessionHasErrors('photo');
    }

    public function test_photo_is_served_only_to_authorized_users(): void
    {
        Storage::fake('local');
        $owner = $this->makeEmployee();
        Storage::disk('local')->put('employee-photos/a.png', base64_decode(self::PNG));
        $owner->update(['photo_path' => 'employee-photos/a.png']);
        $stranger = $this->makeEmployee();

        $this->actingAs($owner->user)->get(route('employees.photo', $owner))->assertOk();
        $this->actingAs($stranger->user)->get(route('employees.photo', $owner))->assertForbidden();
        $this->actingAsRole(Role::Hrd);
        $this->get(route('employees.photo', $owner))->assertOk();
    }

    public function test_show_access_and_personal_data_visibility(): void
    {
        $manager = $this->makeEmployee(Role::Manager);
        $member = $this->makeEmployee(Role::Employee, $manager);
        $outsider = $this->makeEmployee();

        $this->actingAs($member->user)->get(route('employees.show', $member))->assertOk()->assertSee('NIK');
        $this->actingAs($member->user)->get(route('employees.show', $outsider))->assertForbidden();

        $this->actingAs($manager->user)->get(route('employees.show', $member))->assertOk()->assertDontSee('NIK');
        $this->actingAs($manager->user)->get(route('employees.show', $outsider))->assertForbidden();

        $this->actingAsRole(Role::Hrd);
        $this->get(route('employees.show', $outsider))->assertOk()->assertSee('NIK');
    }

    public function test_destroy_soft_deletes_employee_and_disables_login(): void
    {
        $employee = $this->makeEmployee();
        $email = $employee->user->email;
        $this->actingAsRole(Role::Hrd);

        $this->deleteJson(route('employees.destroy', $employee))->assertOk();

        $this->assertSoftDeleted($employee);
        $deletedUser = User::withTrashed()->find($employee->user_id);
        $this->assertNotNull($deletedUser->deleted_at);
        $this->assertFalse($deletedUser->is_active);

        auth()->logout();
        $this->post('/login', ['email' => $email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_cannot_delete_self(): void
    {
        $adminEmployee = $this->makeEmployee(Role::Admin);

        $this->actingAs($adminEmployee->user)->deleteJson(route('employees.destroy', $adminEmployee))->assertForbidden();
    }

    public function test_cannot_delete_employee_who_still_supervises_others(): void
    {
        $boss = $this->makeEmployee();
        $this->makeEmployee(Role::Employee, $boss);
        $this->actingAsRole(Role::Hrd);

        $this->deleteJson(route('employees.destroy', $boss))->assertStatus(409);

        $this->assertNotSoftDeleted($boss);
    }

    public function test_next_employee_number_continues_the_sequence(): void
    {
        $employee = $this->makeEmployee();
        $employee->update(['employee_number' => 'EMP-0007']);
        $this->makeEmployee()->update(['employee_number' => 'EMP-0003']);

        $this->assertSame('EMP-0008', app(EmployeeService::class)->nextNumber());
    }
}
