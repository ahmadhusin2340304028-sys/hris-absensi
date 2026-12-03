<?php

namespace App\Http\Controllers;

use App\Enums\EmploymentStatus;
use App\Enums\Role;
use App\Http\Requests\EmployeeRequest;
use App\Models\AttendanceLocation;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Services\EmployeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeController extends Controller
{
    public function __construct(private readonly EmployeeService $employees)
    {
    }

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Employee::class);

        $search = trim($request->string('q')->toString());
        $like = '%'.addcslashes($search, '%_\\').'%';
        $status = EmploymentStatus::tryFrom($request->string('status')->toString());
        $account = $request->string('account')->toString();

        $employees = Employee::query()
            ->with(['user', 'department', 'position'])
            ->when($search !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('employee_number', 'like', $like)
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like))))
            ->when($request->filled('department_id'), fn ($query) => $query->where('department_id', $request->integer('department_id')))
            ->when($status, fn ($query) => $query->where('employment_status', $status->value))
            ->when(in_array($account, ['aktif', 'nonaktif'], true), fn ($query) => $query
                ->whereHas('user', fn ($u) => $u->where('is_active', $account === 'aktif')))
            ->orderBy('employee_number')
            ->paginate(10)
            ->withQueryString();

        return view('employees.index', [
            'employees' => $employees,
            'departments' => Department::orderBy('name')->pluck('name', 'id'),
            'statuses' => $this->statusOptions(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Employee::class);

        return view('employees.create', $this->formData(null));
    }

    public function store(EmployeeRequest $request): RedirectResponse
    {
        $employee = $this->employees->create($this->payload($request), $request->file('photo'));

        return redirect()->route('employees.show', $employee)
            ->with('success', "Karyawan {$employee->user->name} ditambahkan.");
    }

    public function show(Request $request, Employee $employee): View
    {
        Gate::authorize('view', $employee);

        $employee->load(['user', 'department', 'position', 'supervisor.user', 'subordinates.user', 'locations']);

        return view('employees.show', [
            'employee' => $employee,
            'viewer' => $request->user(),
            'canSeePersonal' => $request->user()->hasRole(Role::Admin, Role::Hrd) || $employee->user_id === $request->user()->id,
            'recent' => $employee->attendances()->latest('attendance_date')->limit(10)->get(),
        ]);
    }

    public function edit(Employee $employee): View
    {
        Gate::authorize('update', $employee);

        return view('employees.edit', $this->formData($employee->load(['user', 'locations'])));
    }

    public function update(EmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $this->employees->update(
            $employee,
            $this->payload($request),
            $request->file('photo'),
            $request->boolean('remove_photo'),
        );

        return redirect()->route('employees.show', $employee)
            ->with('success', "Data {$employee->user->name} diperbarui.");
    }

    public function destroy(Request $request, Employee $employee): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $employee);

        if ($reason = $this->employees->deletionBlocker($employee)) {
            return $request->expectsJson()
                ? response()->json(['message' => $reason], 409)
                : back()->with('error', $reason);
        }

        $name = $employee->user?->name ?? 'Karyawan';
        $this->employees->delete($employee);
        $message = "{$name} dihapus.";

        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);

            return response()->json(['message' => $message]);
        }

        return redirect()->route('employees.index')->with('success', $message);
    }

    /**
     * Foto profil disajikan lewat route terotorisasi (disimpan di disk privat).
     */
    public function photo(Employee $employee): StreamedResponse
    {
        Gate::authorize('view', $employee);

        $disk = Storage::disk(EmployeeService::DISK);
        abort_unless($employee->photo_path && $disk->exists($employee->photo_path), 404);

        return $disk->response($employee->photo_path, null, [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(EmployeeRequest $request): array
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');
        $data['location_ids'] ??= [];

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?Employee $employee): array
    {
        $roles = request()->user()->hasRole(Role::Admin)
            ? Role::cases()
            : [Role::Employee, Role::Manager];

        return [
            'employee' => $employee,
            'roleOptions' => collect($roles)->mapWithKeys(fn (Role $role) => [$role->value => $role->label()])->all(),
            'departments' => Department::orderBy('name')->pluck('name', 'id'),
            'positions' => Position::orderBy('name')->pluck('name', 'id'),
            'statuses' => $this->statusOptions(),
            'supervisors' => Employee::query()
                ->with('user')
                ->when($employee, fn ($query) => $query->whereKeyNot($employee->id))
                ->orderBy('employee_number')
                ->get()
                ->mapWithKeys(fn (Employee $e) => [$e->id => ($e->user?->name ?? '-').' ('.$e->employee_number.')']),
            'locations' => AttendanceLocation::query()->where('is_active', true)->orderBy('name')->get(),
            'selectedLocations' => $employee ? $employee->locations->pluck('id')->all() : [],
        ];
    }

    /** @return array<string, string> */
    private function statusOptions(): array
    {
        return collect(EmploymentStatus::cases())
            ->mapWithKeys(fn (EmploymentStatus $status) => [$status->value => $status->label()])
            ->all();
    }
}
