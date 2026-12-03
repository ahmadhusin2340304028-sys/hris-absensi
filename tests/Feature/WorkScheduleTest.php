<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class WorkScheduleTest extends TestCase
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

    public function test_access(): void
    {
        foreach ([Role::Employee, Role::Manager] as $role) {
            $this->actingAsRole($role);
            $this->get('/jadwal-kerja')->assertForbidden();
        }

        $this->actingAsRole(Role::Hrd);
        $this->get('/jadwal-kerja')->assertOk()->assertSee('Senin-Jumat');
    }

    public function test_store_sorts_days_and_validates(): void
    {
        $this->actingAsRole(Role::Hrd);

        $this->postJson('/jadwal-kerja', ['name' => 'Selang-seling', 'work_days' => [5, 1, 3]])->assertCreated();
        $this->assertSame([1, 3, 5], WorkSchedule::firstWhere('name', 'Selang-seling')->work_days);

        $this->postJson('/jadwal-kerja', ['name' => 'Kosong'])->assertStatus(422)->assertJsonValidationErrors('work_days');
        $this->postJson('/jadwal-kerja', ['name' => 'Salah', 'work_days' => [1, 8]])->assertStatus(422);
        $this->postJson('/jadwal-kerja', ['name' => 'Ganda', 'work_days' => [1, 1]])->assertStatus(422);
        $this->postJson('/jadwal-kerja', ['name' => 'Senin-Jumat', 'work_days' => [1]])->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_update_and_delete_rules(): void
    {
        $this->actingAsRole(Role::Hrd);

        $this->putJson("/jadwal-kerja/{$this->schedule->id}", ['name' => 'Senin-Sabtu', 'work_days' => [1, 2, 3, 4, 5, 6]])->assertOk();
        $this->assertSame([1, 2, 3, 4, 5, 6], $this->schedule->fresh()->work_days);

        $this->deleteJson("/jadwal-kerja/{$this->schedule->id}")->assertStatus(409);

        $unused = WorkSchedule::create(['name' => 'Cadangan', 'work_days' => [1]]);
        $this->deleteJson("/jadwal-kerja/{$unused->id}")->assertOk();
        $this->assertSoftDeleted($unused);
    }

    public function test_days_label(): void
    {
        $label = fn (array $days) => (new WorkSchedule(['work_days' => $days]))->daysLabel();

        $this->assertSame('Sen–Jum', $label([1, 2, 3, 4, 5]));
        $this->assertSame('Sen, Rab, Jum', $label([5, 1, 3]));
        $this->assertSame('Sen, Sel', $label([1, 2]));
        $this->assertSame('Sab, Min', $label([6, 7]));
        $this->assertSame('Sen–Min', $label([1, 2, 3, 4, 5, 6, 7]));
        $this->assertSame('Sen–Rab, Jum', $label([1, 2, 3, 5]));
        $this->assertSame('-', $label([]));
    }
}
