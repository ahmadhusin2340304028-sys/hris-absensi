<?php

namespace App\Http\Controllers;

use App\Http\Requests\LocationRequest;
use App\Models\AttendanceLocation;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LocationController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $state = $request->string('status')->toString();

        $locations = AttendanceLocation::query()
            ->withCount('employees')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('address', 'like', $like));
            })
            ->when(in_array($state, ['aktif', 'nonaktif'], true), fn ($query) => $query->where('is_active', $state === 'aktif'))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('locations.index', compact('locations'));
    }

    public function create(): View
    {
        return view('locations.create');
    }

    public function store(LocationRequest $request): RedirectResponse
    {
        $location = AttendanceLocation::create($this->payload($request));
        ActivityLogger::log('location.created', $location, ['name' => $location->name]);

        return redirect()->route('locations.index')->with('success', "Lokasi {$location->name} ditambahkan.");
    }

    public function edit(AttendanceLocation $location): View
    {
        return view('locations.edit', compact('location'));
    }

    public function update(LocationRequest $request, AttendanceLocation $location): RedirectResponse
    {
        $location->update($this->payload($request));
        ActivityLogger::log('location.updated', $location, ['name' => $location->name]);

        return redirect()->route('locations.index')->with('success', "Lokasi {$location->name} diperbarui.");
    }

    public function destroy(Request $request, AttendanceLocation $location): JsonResponse|RedirectResponse
    {
        if ($location->employees()->exists()) {
            $message = 'Lokasi masih ditugaskan ke karyawan. Lepaskan dari data karyawan atau nonaktifkan lokasi ini.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : back()->with('error', $message);
        }

        $location->delete();
        ActivityLogger::log('location.deleted', $location, ['name' => $location->name]);
        $message = "Lokasi {$location->name} dihapus.";

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : redirect()->route('locations.index')->with('success', $message);
    }

    /** @return array<string, mixed> */
    private function payload(LocationRequest $request): array
    {
        return array_merge($request->validated(), ['is_active' => $request->boolean('is_active')]);
    }
}
