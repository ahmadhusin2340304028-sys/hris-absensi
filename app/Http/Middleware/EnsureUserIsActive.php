<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menutup sesi pengguna yang dinonaktifkan setelah login.
 * (Login sendiri sudah menolak akun nonaktif; ini menutup sesi yang masih terbuka.)
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            Auth::guard()->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                abort(403, 'Akun Anda dinonaktifkan.');
            }

            return redirect()->route('login')->withErrors(['email' => 'Akun Anda dinonaktifkan. Hubungi HRD.']);
        }

        return $next($request);
    }
}
