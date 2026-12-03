<?php

namespace App\Http\Controllers;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Exceptions\LeaveException;
use App\Http\Requests\LeaveDecisionRequest;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Services\DashboardService;
use App\Services\LeaveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    public function __construct(
        private readonly LeaveService $leaves,
        private readonly DashboardService $dashboard,
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $status = $request->string('status')->toString();
        $status = in_array($status, ['all', ...array_column(LeaveStatus::cases(), 'value')], true) ? $status : 'pending';
        $type = LeaveType::tryFrom($request->string('type')->toString());
        $search = trim($request->string('q')->toString());

        $requests = LeaveRequest::query()
            ->with(['employee.user', 'employee.department'])
            ->whereIn('employee_id', $this->dashboard->scopedEmployees($user)->select('employees.id'))
            ->whereDoesntHave('employee', fn ($q) => $q->where('user_id', $user->id)) // tidak menyetujui pengajuan sendiri
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($type, fn ($q) => $q->where('type', $type->value))
            ->when($request->filled('department_id'), fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('department_id', $request->integer('department_id'))))
            ->when($search !== '', fn ($q) => $q->whereHas('employee.user', fn ($u) => $u->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->when($status === 'pending', fn ($q) => $q->orderBy('created_at')->orderBy('id'), fn ($q) => $q->orderByDesc('id'))
            ->paginate(10)
            ->withQueryString();

        return view('approvals.index', [
            'requests' => $requests,
            'status' => $status,
            'departments' => Department::orderBy('name')->pluck('name', 'id'),
            'types' => collect(LeaveType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all(),
            'statuses' => collect(LeaveStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all(),
        ]);
    }

    public function approve(LeaveDecisionRequest $request, LeaveRequest $leave): JsonResponse|RedirectResponse
    {
        Gate::authorize('decide', $leave);

        return $this->decide($request, fn () => $this->leaves->approve($leave, $request->user(), $request->input('note')), 'Pengajuan disetujui.');
    }

    public function reject(LeaveDecisionRequest $request, LeaveRequest $leave): JsonResponse|RedirectResponse
    {
        Gate::authorize('decide', $leave);

        return $this->decide($request, fn () => $this->leaves->reject($leave, $request->user(), $request->input('note')), 'Pengajuan ditolak.');
    }

    private function decide(Request $request, callable $action, string $message): JsonResponse|RedirectResponse
    {
        try {
            $action();
        } catch (LeaveException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 409)
                : back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);

            return response()->json(['message' => $message]);
        }

        return back()->with('success', $message);
    }
}
