<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboard)
    {
    }

    public function index(Request $request): View
    {
        $user = $request->user()->load('employee.department', 'employee.position');

        if ($user->hasRole(Role::Employee)) {
            return view('dashboard.personal', ['user' => $user] + $this->dashboard->personal($user));
        }

        return view('dashboard.overview', [
            'user' => $user,
            'overview' => $this->dashboard->overview($user),
            'notYet' => $this->dashboard->notYetCheckedIn($user),
            'activities' => $this->dashboard->recentActivities($user),
        ]);
    }

    public function chart(Request $request): JsonResponse
    {
        $validated = $request->validate(['range' => ['nullable', 'in:daily,monthly']]);

        return response()->json($this->dashboard->chart($request->user(), $validated['range'] ?? 'daily'));
    }
}
