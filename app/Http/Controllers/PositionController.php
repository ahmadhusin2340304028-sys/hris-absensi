<?php

namespace App\Http\Controllers;

use App\Http\Requests\PositionRequest;
use App\Models\Position;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PositionController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());

        $positions = Position::query()
            ->withCount('employees')
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('positions.index', compact('positions'));
    }

    public function store(PositionRequest $request): JsonResponse|RedirectResponse
    {
        $position = Position::create($request->validated());
        ActivityLogger::log('position.created', $position, ['name' => $position->name]);

        return $this->done($request, "Jabatan {$position->name} ditambahkan.", 201);
    }

    public function update(PositionRequest $request, Position $position): JsonResponse|RedirectResponse
    {
        $position->update($request->validated());
        ActivityLogger::log('position.updated', $position, ['name' => $position->name]);

        return $this->done($request, "Jabatan {$position->name} diperbarui.");
    }

    public function destroy(Request $request, Position $position): JsonResponse|RedirectResponse
    {
        if ($position->employees()->exists()) {
            $message = 'Jabatan masih dipakai karyawan. Pindahkan karyawannya terlebih dulu.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : back()->with('error', $message);
        }

        $position->delete();
        ActivityLogger::log('position.deleted', $position, ['name' => $position->name]);

        return $this->done($request, "Jabatan {$position->name} dihapus.");
    }

    private function done(Request $request, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], $status)
            : redirect()->route('positions.index')->with('success', $message);
    }
}
