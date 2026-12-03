<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePasswordRequest;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PasswordController extends Controller
{
    public function edit(): View
    {
        return view('profile.password');
    }

    public function update(UpdatePasswordRequest $request): RedirectResponse
    {
        $request->user()->update(['password' => $request->validated('password')]);

        // Menutup sesi di perangkat lain (dibantu middleware AuthenticateSession).
        Auth::logoutOtherDevices($request->validated('password'));

        ActivityLogger::log('auth.password_changed');

        return redirect()->route('password.edit')
            ->with('success', 'Kata sandi diperbarui. Sesi di perangkat lain ditutup.');
    }
}
