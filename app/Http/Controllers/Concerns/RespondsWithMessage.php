<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait RespondsWithMessage
{
    /**
     * Balasan sukses: JSON untuk AJAX (modal/tabel), redirect + flash untuk form biasa.
     */
    protected function done(Request $request, string $route, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], $status)
            : redirect()->route($route)->with('success', $message);
    }

    /**
     * Penghapusan/perubahan ditolak karena aturan bisnis (409).
     */
    protected function blocked(Request $request, string $message): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], 409)
            : back()->with('error', $message);
    }
}
