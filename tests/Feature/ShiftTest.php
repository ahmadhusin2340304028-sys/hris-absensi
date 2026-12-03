<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class ShiftTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpWorkplace();
    }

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
            'name' => 'Shift Siang', 'start_time' => '13:00', 'end_time' => '22:00',
            'late_tolerance_min' => 5, 'overtime_after_min' => 30, 'is_active' => 1,
        ], $override);
    }

    public function test_only_admin_and_hrd_can_manage_shifts(): void
    {
        foreach ([Role::Employee, Role::Manager] as $role) {
            $this->actingAsRole($role);
            $this->get('/shift')->assertForbidden();
            $this->postJson('/shift', $this->payload())->assertForbidden();
        }

        $this->actingAsRole(Role::Hrd);
        $this->get('/shift')->assertOk()->assertSee('Reguler');
    }

    public function test_store_detects_overnight_shift(): void
    {
        $hrd = $this->actingAsRole(Role::Hrd);

        $this->postJson('/shift', $this->payload())->assertCreated();
        $this->assertFalse(Shift::firstWhere('name', 'Shift Siang')->is_overnight);

        $this->postJson('/shift', $this->payload(['name' => 'Shift Malam', 'start_time' => '22:00', 'end_time' => '06:00', 'is_active' => 0]))->assertCreated();
        $night = Shift::firstWhere('name', 'Shift Malam');
        $this->assertTrue($night->is_overnight);
        $this->assertFalse($night->is_active);
        $this->assertDatabaseHas('activity_logs', ['action' => 'shift.created', 'user_id' => $hrd->id]);
    }

    public function test_validation(): void
    {
        $this->actingAsRole(Role::Hrd);

        $this->postJson('/shift', $this->payload(['end_time' => '13:00']))->assertStatus(422)->assertJsonValidationErrors('end_time');
        $this->postJson('/shift', $this->payload(['start_time' => '8:00']))->assertStatus(422)->assertJsonValidationErrors('start_time');
        $this->postJson('/shift', $this->payload(['late_tolerance_min' => 500, 'overtime_after_min' => -1]))
            ->assertStatus(422)->assertJsonValidationErrors(['late_tolerance_min', 'overtime_after_min']);
        $this->postJson('/shift', $this->payload(['name' => 'Reguler']))->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_update_allows_same_name_for_same_shift(): void
    {
        $this->actingAsRole(Role::Hrd);

        $this->putJson("/shift/{$this->shift->id}", $this->payload(['name' => 'Reguler', 'start_time' => '09:00', 'end_time' => '18:00']))->assertOk();

        $this->assertSame('09:00', substr($this->shift->fresh()->start_time, 0, 5));
    }

    public function test_used_shift_cannot_be_deleted_but_unused_can(): void
    {
        $this->actingAsRole(Role::Hrd);
        $this->deleteJson("/shift/{$this->shift->id}")->assertStatus(409);
        $this->assertNotSoftDeleted($this->shift);

        $withHistory = Shift::create(['name' => 'Berriwayat', 'start_time' => '07:00', 'end_time' => '15:00']);
        Attendance::create(['employee_id' => $this->makeEmployee()->id, 'shift_id' => $withHistory->id, 'attendance_date' => '2026-11-24', 'status' => 'present']);
        $this->deleteJson("/shift/{$withHistory->id}")->assertStatus(409);

        $unused = Shift::create(['name' => 'Kosong', 'start_time' => '07:00', 'end_time' => '15:00']);
        $this->deleteJson("/shift/{$unused->id}")->assertOk();
        $this->assertSoftDeleted($unused);
    }

    public function test_search_and_status_filter(): void
    {
        Shift::create(['name' => 'Shift Pagi', 'start_time' => '06:00', 'end_time' => '14:00']);
        Shift::create(['name' => 'Shift Lama', 'start_time' => '10:00', 'end_time' => '18:00', 'is_active' => false]);
        $this->actingAsRole(Role::Hrd);

        $this->get('/shift?q=pagi')->assertSee('Shift Pagi')->assertDontSee('Shift Lama');
        $this->get('/shift?status=nonaktif')->assertSee('Shift Lama')->assertDontSee('Shift Pagi');
    }
}
