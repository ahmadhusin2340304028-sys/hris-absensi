<?php

namespace App\Http\Controllers;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Exceptions\LeaveException;
use App\Http\Requests\StoreLeaveRequest;
use App\Models\LeaveRequest;
use App\Services\LeaveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeaveRequestController extends Controller
{
    public function __construct(private readonly LeaveService $leaves)
    {
    }

    public function index(Request $request): View
    {
        $employee = $request->user()->employee;
        $year = min(2100, max(2000, $request->integer('year') ?: (int) today()->year));
        $type = LeaveType::tryFrom($request->string('type')->toString());
        $status = LeaveStatus::tryFrom($request->string('status')->toString());

        $base = LeaveRequest::query()
            ->where('employee_id', $employee?->id ?? 0)
            ->where('start_date', '>=', "{$year}-01-01")
            ->where('start_date', '<', ($year + 1).'-01-01');

        return view('leaves.index', [
            'employee' => $employee,
            'year' => $year,
            'years' => range((int) today()->year + 1, (int) today()->year - 3),
            'requests' => (clone $base)->with('approver')
                ->when($type, fn ($q) => $q->where('type', $type->value))
                ->when($status, fn ($q) => $q->where('status', $status->value))
                ->orderByDesc('start_date')->orderByDesc('id')
                ->paginate(10)->withQueryString(),
            'usage' => $employee ? $this->leaves->usage($employee, $year) : null,
            'pendingCount' => (clone $base)->where('status', LeaveStatus::Pending->value)->count(),
            'approvedDays' => (clone $base)->toBase()->where('status', LeaveStatus::Approved->value)
                ->selectRaw('type, sum(total_days) as days')->groupBy('type')->pluck('days', 'type'),
            'types' => collect(LeaveType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all(),
            'statuses' => collect(LeaveStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all(),
        ]);
    }

    public function create(Request $request): View
    {
        $employee = $request->user()->employee;

        return view('leaves.create', [
            'employee' => $employee,
            'usage' => $employee ? $this->leaves->usage($employee, (int) today()->year) : null,
            'types' => collect(LeaveType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all(),
        ]);
    }

    /**
     * Hitung hari kerja dan periksa aturan saat form diisi (tanpa menyimpan).
     */
    public function preview(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 403, 'Profil karyawan belum dibuat.');

        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', array_column(LeaveType::cases(), 'value'))],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $from = Carbon::parse($data['start_date'])->startOfDay();
        $to = Carbon::parse($data['end_date'])->startOfDay();
        $type = LeaveType::from($data['type']);
        $problems = $this->leaves->problems($employee, $type, $from, $to, hasAttachment: true);

        return response()->json([
            'days' => $this->leaves->workingDays($employee, $from, $to),
            'problem' => collect($problems)->first(),
            'remaining' => $this->leaves->usage($employee, (int) $from->year)['remaining'],
        ]);
    }

    public function store(StoreLeaveRequest $request): RedirectResponse
    {
        $leave = $this->leaves->submit(
            $request->user()->employee,
            LeaveType::from($request->input('type')),
            Carbon::parse($request->input('start_date'))->startOfDay(),
            Carbon::parse($request->input('end_date'))->startOfDay(),
            $request->input('reason'),
            $request->file('attachment'),
        );

        return redirect()->route('leaves.show', $leave)
            ->with('success', "Pengajuan {$leave->type->label()} {$leave->total_days} hari kerja dikirim dan menunggu persetujuan.");
    }

    public function show(Request $request, LeaveRequest $leave): View
    {
        Gate::authorize('view', $leave);

        $leave->load(['employee.user', 'employee.department', 'employee.supervisor.user', 'approver']);
        $user = $request->user();

        return view('leaves.show', [
            'leave' => $leave,
            'canDecide' => $leave->status === LeaveStatus::Pending && $user->can('decide', $leave),
            'canCancel' => $user->can('cancel', $leave),
        ]);
    }

    public function cancel(Request $request, LeaveRequest $leave): JsonResponse|RedirectResponse
    {
        Gate::authorize('cancel', $leave);

        try {
            $this->leaves->cancel($leave, $request->user());
        } catch (LeaveException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 409)
                : back()->with('error', $e->getMessage());
        }

        $message = 'Pengajuan dibatalkan.';

        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);

            return response()->json(['message' => $message]);
        }

        return redirect()->route('leaves.show', $leave)->with('success', $message);
    }

    public function attachment(LeaveRequest $leave): StreamedResponse
    {
        Gate::authorize('view', $leave);

        $disk = Storage::disk(LeaveService::DISK);
        abort_unless($leave->attachment_path && $disk->exists($leave->attachment_path), 404);

        return $disk->response($leave->attachment_path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
