<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function read(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        return $this->isInternal($request, $url) ? redirect($url) : back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }

    /**
     * Hanya izinkan tujuan di aplikasi ini, untuk mencegah open redirect.
     */
    private function isInternal(Request $request, ?string $url): bool
    {
        if (! $url) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);

        if ($host === null) {
            return str_starts_with($url, '/') && ! str_starts_with($url, '//');
        }

        return $host === $request->getHost();
    }
}
