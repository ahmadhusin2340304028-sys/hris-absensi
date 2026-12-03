<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Controllers\Concerns\RespondsWithMessage;
use App\Http\Requests\ShiftAssignmentRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeShift;
use App\Models\Shift;
use App\Models\WorkSchedule;
use App\Services\DashboardService;
use App\Services\ShiftAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ShiftAssignmentController extends Controller
{
    use RespondsWithMessage;

    public function __construct(
        private readonly ShiftAssignmentService $assignments,
        private readonly DashboardService $dashboard,
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $search = trim($request->string('q')->toString());
        $like = '%'.addcslashes($search, '%_\\').'%';
        $status = $request->string('status')->toString();
        $today = today();
        $tomorrow = $today->copy()->addDay()->toDateString();

        $assignments = EmployeeShift::query()
            ->with(['shift', 'workSchedule', 'department', 'employee.user', 'employee.department'])
            ->when($user->hasRole(Role::Manager), fn ($q) => $q->whereIn(
                'employee_id',
                $this->dashboard->scopedEmployees($user)->select('employees.id'),
            ))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('department', fn ($d) => $d->where('name', 'like', $like))
                ->orWhereHas('employee.user', fn ($u) => $u->where('name', 'like', $like))))
            ->when($request->filled('department_id'), fn ($q) => $q->where(fn ($w) => $w
                ->where('department_id', $request->integer('department_id'))
                ->orWhereHas('employee', fn ($e) => $e->where('department_id', $request->integer('department_id')))))
            ->when($status === 'berjalan', fn ($q) => $q->where('effective_from', '<', $tomorrow)
                ->where(fn ($w) => $w->whereNull('effective_to')->orWhere('effective_to', '>=', $today->toDateString())))
            ->when($status === 'mendatang', fn ($q) => $q->where('effective_from', '>=', $tomorrow))
            ->when($status === 'berakhir', fn ($q) => $q->where('effective_to', '<', $today->toDateString()))
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('assignments.index', [
            'assignments' => $assignments,
            'departments' => Department::orderBy('name')->pluck('name', 'id'),
            'today' => $today,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', EmployeeShift::class);

        return view('assignments.create', $this->formData(null));
    }

    public function store(ShiftAssignmentRequest $request): RedirectResponse
    {
        $created = $this->assignments->create($request->validated());

        return redirect()->route('assignments.index')->with('success', "{$created->count()} penugasan shift ditambahkan.");
    }

    public function edit(EmployeeShift $assignment): View
    {
        Gate::authorize('update', $assignment);

        return view('assignments.edit', $this->formData($assignment->load(['employee.user', 'department'])));
    }

    public function update(ShiftAssignmentRequest $request, EmployeeShift $assignment): RedirectResponse
    {
        $this->assignments->update($assignment, $request->validated());

        return redirect()->route('assignments.index')->with('success', 'Penugasan shift diperbarui.');
    }

    public function destroy(Request $request, EmployeeShift $assignment): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $assignment);

        $this->assignments->delete($assignment);

        return $this->done($request, 'assignments.index', 'Penugasan shift dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?EmployeeShift $assignment): array
    {
        $user = request()->user();
        $isManager = $user->hasRole(Role::Manager);

        return [
            'assignment' => $assignment,
            'canAssignDepartment' => ! $isManager,
            'departments' => Department::orderBy('name')->pluck('name', 'id'),
            'shifts' => Shift::query()
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $assignment?->shift_id ?? 0))
                ->orderBy('start_time')->get(),
            'schedules' => WorkSchedule::orderBy('name')->get(),
            'employeeGroups' => $this->dashboard->scopedEmployees($user)
                ->with(['user:id,name', 'department:id,name'])
                ->orderBy('employee_number')
                ->get()
                ->groupBy(fn (Employee $e) => $e->department?->name ?? 'Tanpa departemen'),
        ];
    }
}
