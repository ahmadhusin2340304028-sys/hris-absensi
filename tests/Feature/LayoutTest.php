<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\GeneralNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class LayoutTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(Role $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_sidebar_menu_follows_role(): void
    {
        $employee = $this->makeUser(Role::Employee);
        $this->actingAs($employee)->get('/dashboard')
            ->assertOk()
            ->assertSee('Absen hari ini')
            ->assertSee('Cuti dan izin')
            ->assertDontSee('Data master')
            ->assertDontSee('Persetujuan')
            ->assertDontSee('Laporan kehadiran');

        $manager = $this->makeUser(Role::Manager);
        $this->actingAs($manager)->get('/dashboard')
            ->assertSee('Persetujuan')
            ->assertSee('Penugasan shift')
            ->assertSee('Laporan kehadiran')
            ->assertDontSee('Data master');

        $hrd = $this->makeUser(Role::Hrd);
        $this->actingAs($hrd)->get('/dashboard')
            ->assertSee('Data master')
            ->assertSee('Departemen')
            ->assertSee('Laporan kehadiran');

        $admin = $this->makeUser(Role::Admin);
        $this->actingAs($admin)->get('/dashboard')
            ->assertSee('Data master')
            ->assertSee('Lokasi absensi');
    }

    public function test_every_menu_item_points_to_an_existing_route(): void
    {
        foreach (config('menu') as $group) {
            foreach ($group['items'] as $item) {
                $this->assertTrue(Route::has($item['route']), "Menu \"{$item['label']}\" menunjuk route yang tidak ada: {$item['route']}");
            }
        }
    }

    public function test_notification_is_listed_and_can_be_opened(): void
    {
        $user = $this->makeUser(Role::Employee);
        $user->notify(new GeneralNotice('Judul Uji', 'Pesan uji', '/dashboard'));

        $this->actingAs($user)->get('/dashboard')->assertSee('Judul Uji');

        $notification = $user->notifications()->first();
        $this->post(route('notifications.read', $notification->id))->assertRedirect('/dashboard');

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_external_notification_url_is_not_followed(): void
    {
        $user = $this->makeUser(Role::Employee);
        $user->notify(new GeneralNotice('Luar', 'Tautan luar', 'https://evil.example/x'));
        $notification = $user->notifications()->first();

        $response = $this->actingAs($user)->post(route('notifications.read', $notification->id));

        $response->assertRedirect();
        $this->assertStringNotContainsString('evil.example', (string) $response->headers->get('Location'));
    }

    public function test_mark_all_notifications_as_read(): void
    {
        $user = $this->makeUser(Role::Employee);
        $user->notify(new GeneralNotice('A', 'a'));
        $user->notify(new GeneralNotice('B', 'b'));

        $this->actingAs($user)->post(route('notifications.read-all'))->assertRedirect();

        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_cannot_read_another_users_notification(): void
    {
        $owner = $this->makeUser(Role::Employee);
        $owner->notify(new GeneralNotice('Rahasia', 'x'));
        $notification = $owner->notifications()->first();

        $other = $this->makeUser(Role::Employee);

        $this->actingAs($other)->post(route('notifications.read', $notification->id))->assertNotFound();
    }
}
