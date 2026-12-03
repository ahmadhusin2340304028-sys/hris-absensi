<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithMessage;
use App\Http\Requests\WorkScheduleRequest;
use App\Models\WorkSchedule;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WorkScheduleController extends Controller
{
    use RespondsWithMessage;

    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());

        $schedules = WorkSchedule::query()
            ->withCount('assignments')
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('schedules.index', compact('schedules'));
    }

    public function store(WorkScheduleRequest $request): JsonResponse|RedirectResponse
    {
        $schedule = WorkSchedule::create($request->payload());
        ActivityLogger::log('schedule.created', $schedule, ['name' => $schedule->name]);

        return $this->done($request, 'schedules.index', "Jadwal {$schedule->name} ditambahkan.", 201);
    }

    public function update(WorkScheduleRequest $request, WorkSchedule $schedule): JsonResponse|RedirectResponse
    {
        $schedule->update($request->payload());
        ActivityLogger::log('schedule.updated', $schedule, ['name' => $schedule->name]);

        return $this->done($request, 'schedules.index', "Jadwal {$schedule->name} diperbarui.");
    }

    public function destroy(Request $request, WorkSchedule $schedule): JsonResponse|RedirectResponse
    {
        if ($schedule->assignments()->exists()) {
            return $this->blocked($request, 'Jadwal masih dipakai pada penugasan shift. Ganti jadwal pada penugasan tersebut terlebih dulu.');
        }

        $schedule->delete();
        ActivityLogger::log('schedule.deleted', $schedule, ['name' => $schedule->name]);

        return $this->done($request, 'schedules.index', "Jadwal {$schedule->name} dihapus.");
    }
}
