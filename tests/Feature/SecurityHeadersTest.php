<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\AttendanceFixtures;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use AttendanceFixtures;
    use RefreshDatabase;

    public function test_standard_headers_and_a_strict_csp_with_matching_nonce(): void
    {
        $response = $this->get('/login')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $this->assertStringContainsString('geolocation=(self)', $response->headers->get('Permissions-Policy'));
        $this->assertStringContainsString('camera=(self)', $response->headers->get('Permissions-Policy'));

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("script-src 'self' 'nonce-", $csp);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);

        preg_match("/'nonce-([^']+)'/", $csp, $match);
        $this->assertNotEmpty($match[1] ?? null);
        // Skrip inline di halaman login (jam) membawa nonce yang sama.
        $this->assertStringContainsString('nonce="'.$match[1].'"', $response->getContent());
    }

    public function test_nonce_changes_on_every_request(): void
    {
        $nonce = fn () => preg_match("/'nonce-([^']+)'/", $this->get('/login')->headers->get('Content-Security-Policy'), $m) ? $m[1] : null;

        $this->assertNotSame($nonce(), $nonce());
    }

    public function test_csp_can_be_switched_to_report_only_or_off(): void
    {
        config(['security.csp' => 'report-only']);
        $reportOnly = $this->get('/login');
        $this->assertNull($reportOnly->headers->get('Content-Security-Policy'));
        $this->assertNotNull($reportOnly->headers->get('Content-Security-Policy-Report-Only'));

        config(['security.csp' => 'off']);
        $off = $this->get('/login');
        $this->assertNull($off->headers->get('Content-Security-Policy'));
        $this->assertNull($off->headers->get('Content-Security-Policy-Report-Only'));
        $off->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_extra_asset_hosts_are_added_to_the_policy(): void
    {
        config(['security.asset_hosts' => ['https://cdn.example.com']]);

        $csp = $this->get('/login')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('https://cdn.example.com', $csp);
    }

    public function test_pages_for_signed_in_users_are_not_cacheable(): void
    {
        $guest = $this->get('/login');
        $this->assertStringNotContainsString('no-store', (string) $guest->headers->get('Cache-Control'));

        $user = User::factory()->create(['role' => Role::Hrd]);
        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->assertStringContainsString('no-store', (string) $this->get('/dashboard')->headers->get('Cache-Control'));
    }

    public function test_served_files_keep_their_own_cache_policy(): void
    {
        Storage::fake('local');
        $this->setUpWorkplace();
        $employee = $this->makeEmployee();
        Storage::disk('local')->put('employee-photos/a.jpg', 'x');
        $employee->update(['photo_path' => 'employee-photos/a.jpg']);

        $cache = (string) $this->actingAs($employee->user)->get(route('employees.photo', $employee))
            ->assertOk()->headers->get('Cache-Control');

        $this->assertStringContainsString('max-age=3600', $cache);
        $this->assertStringNotContainsString('no-store', $cache);
    }

    public function test_hsts_only_over_https_in_production(): void
    {
        app()->detectEnvironment(fn () => 'production');
        $this->assertNull($this->get('/login')->headers->get('Strict-Transport-Security'));

        $secure = $this->withServerVariables(['HTTPS' => 'on'])->get('https://localhost/login');
        $this->assertStringContainsString('max-age=31536000', (string) $secure->headers->get('Strict-Transport-Security'));

        app()->detectEnvironment(fn () => 'testing');
        $this->assertNull($this->withServerVariables(['HTTPS' => 'on'])->get('https://localhost/login')->headers->get('Strict-Transport-Security'));
    }
}
