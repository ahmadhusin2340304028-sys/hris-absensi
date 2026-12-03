<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Exceptions\AttendanceException;
use App\Http\Requests\AttendanceActionRequest;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Services\AttendanceRecapService;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendance,
        private readonly AttendanceRecapService $recap,
    ) {
    }

    public function index(Request $request): View
    {
        $employee = $request->user()->employee;

        if (! $employee) {
            return view('attendance.index', ['employee' => null]);
        }

        return view('attendance.index', [
            'employee' => $employee,
            'ctx' => $this->attendance->context($employee),
            'locations' => $employee->locations()->where('is_active', true)->get()
                ->map(fn ($l) => ['name' => $l->name, 'lat' => $l->latitude, 'lng' => $l->longitude, 'radius' => $l->radius_m])
                ->values(),
        ]);
    }

    public function checkIn(AttendanceActionRequest $request): JsonResponse
    {
        return $this->perform($request, function (Employee $employee) use ($request) {
            $record = $this->attendance->checkIn(
                $employee,
                (float) $request->input('latitude'),
                (float) $request->input('longitude'),
                $request->filled('accuracy') ? (float) $request->input('accuracy') : null,
                $request->file('selfie'),
            );

            $time = $record->check_in_at->format('H:i');

            return [
                'message' => $record->status === AttendanceStatus::Late
                    ? "Check-in tercatat pukul {$time}. Anda terlambat {$record->late_minutes} menit."
                    : "Check-in berhasil pukul {$time}.",
                'record' => $record,
            ];
        });
    }

    public function checkOut(AttendanceActionRequest $request): JsonResponse
    {
        return $this->perform($request, function (Employee $employee) use ($request) {
            $record = $this->attendance->checkOut(
                $employee,
                (float) $request->input('latitude'),
                (float) $request->input('longitude'),
                $request->filled('accuracy') ? (float) $request->input('accuracy') : null,
                $request->file('selfie'),
            );

            $hours = intdiv($record->work_minutes, 60);
            $minutes = $record->work_minutes % 60;

            return [
                'message' => "Check-out berhasil pukul {$record->check_out_at->format('H:i')}. Durasi kerja {$hours} jam {$minutes} menit.",
                'record' => $record,
            ];
        });
    }

    public function history(Request $request): View
    {
        $employee = $request->user()->employee;
        $month = $this->parseMonth($request->string('month')->toString());
        $from = $month->copy()->startOfMonth();
        $to = $from->copy()->addMonth();
        $status = AttendanceStatus::tryFrom($request->string('status')->toString());

        $base = Attendance::query()
            ->where('employee_id', $employee?->id ?? 0)
            ->where('attendance_date', '>=', $from->toDateString())
            ->where('attendance_date', '<', $to->toDateString());

        $summary = (clone $base)->toBase()
            ->selectRaw('status, count(*) as total, sum(late_minutes) as late_minutes, sum(work_minutes) as work_minutes')
            ->groupBy('status')->get()->keyBy('status');

        $records = (clone $base)
            ->with('shift')
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->orderByDesc('attendance_date')
            ->paginate(15)
            ->withQueryString();

        return view('attendance.history', [
            'employee' => $employee,
            'records' => $records,
            'month' => $month,
            'summary' => $summary,
            'statuses' => collect(AttendanceStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all(),
        ]);
    }

    public function recap(Request $request): View
    {
        $user = $request->user();
        $mode = $request->string('mode')->toString() === 'ringkasan' ? 'ringkasan' : 'harian';
        $filters = [
            'q' => $request->string('q')->toString(),
            'department_id' => $request->filled('department_id') ? $request->integer('department_id') : null,
            'status' => $request->string('status')->toString() ?: null,
        ];

        $data = [
            'mode' => $mode,
            'departments' => Department::orderBy('name')->pluck('name', 'id'),
            'statuses' => collect(AttendanceStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all(),
        ];

        if ($mode === 'harian') {
            $date = $this->parseDate($request->string('date')->toString(), today());
            $data += ['date' => $date, 'rows' => $this->recap->daily($user, $date, $filters)];
        } else {
            $from = $this->parseDate($request->string('from')->toString(), today()->startOfMonth());
            $to = $this->parseDate($request->string('to')->toString(), today());

            if ($to->lt($from)) {
                [$from, $to] = [$to, $from];
            }
            if ($from->diffInDays($to) > 366) {
                $from = $to->copy()->subDays(366);
            }

            $data += ['from' => $from, 'to' => $to, 'rows' => $this->recap->summary($user, $from, $to, $filters)];
        }

        return view('attendance.recap', $data);
    }

    /**
     * Foto selfie disimpan di disk privat dan hanya disajikan kepada yang berhak.
     */
    public function photo(Attendance $attendance, string $type): StreamedResponse
    {
        abort_unless(in_array($type, ['masuk', 'pulang'], true), 404);
        Gate::authorize('view', $attendance);

        $path = $type === 'masuk' ? $attendance->check_in_photo : $attendance->check_out_photo;
        $disk = Storage::disk(AttendanceService::DISK);
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function perform(AttendanceActionRequest $request, callable $action): JsonResponse
    {
        try {
            $result = $action($request->user()->employee);
        } catch (AttendanceException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Terjadi kesalahan saat menyimpan absensi. Coba lagi.'], 500);
        }

        $record = $result['record'];

        return response()->json([
            'message' => $result['message'],
            'status' => $record->status->value,
            'label' => $record->status->label(),
        ]);
    }

    private function parseMonth(string $value): Carbon
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)
            ? Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay()
            : today()->startOfMonth();
    }

    private function parseDate(string $value, Carbon $default): Carbon
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false
            ? Carbon::parse($value)->startOfDay()
            : $default;
    }
}
