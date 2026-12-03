<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithMessage;
use App\Http\Requests\ShiftRequest;
use App\Models\Shift;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShiftController extends Controller
{
    use RespondsWithMessage;

    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $state = $request->string('status')->toString();

        $shifts = Shift::query()
            ->withCount(['assignments', 'attendances'])
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->when(in_array($state, ['aktif', 'nonaktif'], true), fn ($query) => $query->where('is_active', $state === 'aktif'))
            ->orderBy('start_time')
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('shifts.index', compact('shifts'));
    }

    public function store(ShiftRequest $request): JsonResponse|RedirectResponse
    {
        $shift = Shift::create($request->payload());
        ActivityLogger::log('shift.created', $shift, ['name' => $shift->name]);

        return $this->done($request, 'shifts.index', "Shift {$shift->name} ditambahkan.", 201);
    }

    public function update(ShiftRequest $request, Shift $shift): JsonResponse|RedirectResponse
    {
        $shift->update($request->payload());
        ActivityLogger::log('shift.updated', $shift, ['name' => $shift->name]);

        return $this->done($request, 'shifts.index', "Shift {$shift->name} diperbarui.");
    }

    public function destroy(Request $request, Shift $shift): JsonResponse|RedirectResponse
    {
        if ($shift->assignments()->exists() || $shift->attendances()->exists()) {
            return $this->blocked($request, 'Shift sudah dipakai pada penugasan atau riwayat absensi. Nonaktifkan saja agar tidak bisa dipilih lagi.');
        }

        $shift->delete();
        ActivityLogger::log('shift.deleted', $shift, ['name' => $shift->name]);

        return $this->done($request, 'shifts.index', "Shift {$shift->name} dihapus.");
    }
}
