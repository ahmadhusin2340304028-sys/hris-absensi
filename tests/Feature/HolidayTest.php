<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Holiday;
use App\Models\User;
use App\Services\ShiftResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HolidayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-25 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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
            $this->get('/hari-libur')->assertForbidden();
        }

        $this->actingAsRole(Role::Admin);
        $this->get('/hari-libur')->assertOk();
    }

    public function test_crud_and_resolver_integration(): void
    {
        $this->actingAsRole(Role::Hrd);

        $this->postJson('/hari-libur', ['holiday_date' => '2026-12-25', 'name' => 'Hari Raya Natal'])->assertCreated();
        $holiday = Holiday::firstOrFail();
        $this->assertTrue((new ShiftResolver())->isHoliday(Carbon::parse('2026-12-25')));
        $this->assertFalse((new ShiftResolver())->isHoliday(Carbon::parse('2026-12-24')));

        $this->putJson("/hari-libur/{$holiday->id}", ['holiday_date' => '2026-12-25', 'name' => 'Natal'])->assertOk();
        $this->assertSame('Natal', $holiday->fresh()->name);

        $this->deleteJson("/hari-libur/{$holiday->id}")->assertOk();
        $this->assertDatabaseCount('holidays', 0);
    }

    public function test_validation_and_duplicate_date(): void
    {
        Holiday::create(['holiday_date' => '2026-08-17', 'name' => 'HUT RI']);
        $other = Holiday::create(['holiday_date' => '2026-12-25', 'name' => 'Natal']);
        $this->actingAsRole(Role::Hrd);

        $this->postJson('/hari-libur', ['holiday_date' => '2026-08-17', 'name' => 'Ganda'])
            ->assertStatus(422)->assertJsonValidationErrors('holiday_date');
        $this->postJson('/hari-libur', ['holiday_date' => 'bukan-tanggal', 'name' => 'X'])
            ->assertStatus(422)->assertJsonValidationErrors('holiday_date');
        $this->postJson('/hari-libur', ['holiday_date' => '2026-09-01', 'name' => ''])
            ->assertStatus(422)->assertJsonValidationErrors('name');

        $this->putJson("/hari-libur/{$other->id}", ['holiday_date' => '2026-08-17', 'name' => 'Natal'])
            ->assertStatus(422)->assertJsonValidationErrors('holiday_date');
    }

    public function test_year_filter_and_search(): void
    {
        Holiday::create(['holiday_date' => '2026-08-17', 'name' => 'HUT RI']);
        Holiday::create(['holiday_date' => '2026-12-25', 'name' => 'Natal']);
        Holiday::create(['holiday_date' => '2027-01-01', 'name' => 'Tahun Baru']);
        $this->actingAsRole(Role::Hrd);

        $this->get('/hari-libur')->assertViewHas('holidays', fn ($p) => $p->total() === 2);
        $this->get('/hari-libur?year=2027')->assertSee('Tahun Baru')->assertDontSee('HUT RI');
        $this->get('/hari-libur?q=natal')->assertSee('Natal')->assertDontSee('HUT RI');
    }
}
