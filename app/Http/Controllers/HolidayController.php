<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithMessage;
use App\Http\Requests\HolidayRequest;
use App\Models\Holiday;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class HolidayController extends Controller
{
    use RespondsWithMessage;

    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $year = $request->integer('year') ?: (int) today()->year;

        $holidays = Holiday::query()
            ->where('holiday_date', '>=', "{$year}-01-01")
            ->where('holiday_date', '<', ($year + 1).'-01-01')
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('holiday_date')
            ->paginate(15)
            ->withQueryString();

        $years = Holiday::query()->pluck('holiday_date')
            ->map(fn ($date) => Carbon::parse($date)->year)
            ->push((int) today()->year, $year)
            ->unique()->sortDesc()->values();

        return view('holidays.index', compact('holidays', 'year', 'years'));
    }

    public function store(HolidayRequest $request): JsonResponse|RedirectResponse
    {
        $holiday = Holiday::create($request->validated());
        ActivityLogger::log('holiday.created', $holiday, ['name' => $holiday->name]);

        return $this->done($request, 'holidays.index', "Hari libur {$holiday->name} ditambahkan.", 201);
    }

    public function update(HolidayRequest $request, Holiday $holiday): JsonResponse|RedirectResponse
    {
        $holiday->update($request->validated());
        ActivityLogger::log('holiday.updated', $holiday, ['name' => $holiday->name]);

        return $this->done($request, 'holidays.index', "Hari libur {$holiday->name} diperbarui.");
    }

    public function destroy(Request $request, Holiday $holiday): JsonResponse|RedirectResponse
    {
        $holiday->delete();
        ActivityLogger::log('holiday.deleted', $holiday, ['name' => $holiday->name]);

        return $this->done($request, 'holidays.index', "Hari libur {$holiday->name} dihapus.");
    }
}
