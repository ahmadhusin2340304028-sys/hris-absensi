<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $override = []): array
    {
        return array_merge([
            'current_password' => 'password',
            'password' => 'sandibaru123',
            'password_confirmation' => 'sandibaru123',
        ], $override);
    }

    public function test_page_requires_login(): void
    {
        $this->get('/profil/kata-sandi')->assertRedirect('/login');
        $this->put('/profil/kata-sandi', $this->payload())->assertRedirect('/login');
    }

    public function test_user_can_change_own_password(): void
    {
        $user = User::factory()->create(['role' => Role::Employee]);

        $this->actingAs($user)->get('/profil/kata-sandi')->assertOk()->assertSee('Ubah kata sandi');
        $this->put('/profil/kata-sandi', $this->payload())
            ->assertRedirect(route('password.edit'))
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check('sandibaru123', $user->fresh()->password));
        $this->assertFalse(Hash::check('password', $user->fresh()->password));
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.password_changed', 'user_id' => $user->id]);
    }

    public function test_new_password_must_pass_the_rules(): void
    {
        $user = User::factory()->create(['role' => Role::Employee]);
        $this->actingAs($user);

        $this->put('/profil/kata-sandi', $this->payload(['current_password' => 'salah']))->assertSessionHasErrors('current_password');
        $this->put('/profil/kata-sandi', $this->payload(['password' => 'hurufsaja', 'password_confirmation' => 'hurufsaja']))->assertSessionHasErrors('password');
        $this->put('/profil/kata-sandi', $this->payload(['password' => 'a1b2', 'password_confirmation' => 'a1b2']))->assertSessionHasErrors('password');
        $this->put('/profil/kata-sandi', $this->payload(['password_confirmation' => 'beda12345']))->assertSessionHasErrors('password');
        $this->put('/profil/kata-sandi', $this->payload(['password' => 'password', 'password_confirmation' => 'password']))->assertSessionHasErrors('password');
        $this->put('/profil/kata-sandi', [])->assertSessionHasErrors(['current_password', 'password']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_error_messages_are_in_indonesian(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Employee]));

        $this->put('/profil/kata-sandi', $this->payload(['current_password' => 'salah']));
        $this->assertSame('Kata sandi saat ini salah.', session('errors')->first('current_password'));

        $this->put('/profil/kata-sandi', $this->payload(['password' => 'hurufsaja', 'password_confirmation' => 'hurufsaja']));
        $this->assertStringContainsString('angka', session('errors')->first('password'));
    }

    public function test_can_log_in_with_the_new_password(): void
    {
        $user = User::factory()->create(['role' => Role::Employee]);
        $this->actingAs($user)->put('/profil/kata-sandi', $this->payload());
        auth()->logout();

        $this->post('/login', ['email' => $user->email, 'password' => 'sandibaru123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }
}
