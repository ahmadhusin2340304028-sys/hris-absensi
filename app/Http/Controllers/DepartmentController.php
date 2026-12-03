<?php

namespace App\Http\Controllers;

use App\Http\Requests\DepartmentRequest;
use App\Models\Department;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $filter = $request->string('filter')->toString();

        $departments = Department::query()
            ->withCount('employees')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like));
            })
            ->when($filter === 'berisi', fn ($query) => $query->has('employees'))
            ->when($filter === 'kosong', fn ($query) => $query->doesntHave('employees'))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('departments.index', compact('departments'));
    }

    public function store(DepartmentRequest $request): JsonResponse|RedirectResponse
    {
        $department = Department::create($request->validated());
        ActivityLogger::log('department.created', $department, ['name' => $department->name]);

        return $this->done($request, "Departemen {$department->name} ditambahkan.", 201);
    }

    public function update(DepartmentRequest $request, Department $department): JsonResponse|RedirectResponse
    {
        $department->update($request->validated());
        ActivityLogger::log('department.updated', $department, ['name' => $department->name]);

        return $this->done($request, "Departemen {$department->name} diperbarui.");
    }

    public function destroy(Request $request, Department $department): JsonResponse|RedirectResponse
    {
        if ($department->employees()->exists()) {
            $message = 'Departemen masih memiliki karyawan. Pindahkan karyawannya terlebih dulu.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 409)
                : back()->with('error', $message);
        }

        $department->delete();
        ActivityLogger::log('department.deleted', $department, ['name' => $department->name]);

        return $this->done($request, "Departemen {$department->name} dihapus.");
    }

    private function done(Request $request, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], $status)
            : redirect()->route('departments.index')->with('success', $message);
    }
}
