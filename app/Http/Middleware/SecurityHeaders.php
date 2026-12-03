<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $mode = $this->mode();
        $nonce = null;

        if ($mode !== 'off') {
            // Nonce dipasang otomatis pada tag @vite dan dipakai skrip inline lewat Vite::cspNonce().
            $nonce = base64_encode(random_bytes(16));
            Vite::useCspNonce($nonce);
        }

        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'geolocation=(self), camera=(self), microphone=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($nonce !== null) {
            $headers->set($mode === 'report-only' ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy', $this->policy($nonce));
        }

        if ($request->isSecure() && app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Halaman setelah login tidak boleh tersimpan di cache browser (tombol Back setelah keluar).
        // Berkas yang disajikan aplikasi (foto, unduhan) mengatur cache-nya sendiri.
        if ($request->user() && ! $response instanceof BinaryFileResponse && ! $response instanceof StreamedResponse) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function mode(): string
    {
        // Saat `npm run dev` berjalan, skrip dimuat dari server Vite sehingga CSP dimatikan.
        if (app()->environment('local') && Vite::isRunningHot()) {
            return 'off';
        }

        $mode = (string) config('security.csp', 'enforce');

        return in_array($mode, ['enforce', 'report-only', 'off'], true) ? $mode : 'enforce';
    }

    private function policy(string $nonce): string
    {
        $hosts = implode(' ', (array) config('security.asset_hosts', []));

        return implode('; ', array_map('trim', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' {$hosts}",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com {$hosts}",
            "font-src 'self' data: https://fonts.gstatic.com {$hosts}",
            "img-src 'self' data: blob: https://tile.openstreetmap.org https://*.tile.openstreetmap.org {$hosts}",
            "connect-src 'self'",
            "media-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]));
    }
}
