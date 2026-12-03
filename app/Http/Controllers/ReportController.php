<?php

namespace App\Http\Controllers;

use App\Enums\ReportType;
use App\Exports\AttendanceDetailExport;
use App\Exports\AttendanceSummaryExport;
use App\Http\Requests\ReportRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Services\ActivityLogger;
use App\Services\AttendanceReportService;
use App\Services\DashboardService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(
        private readonly AttendanceReportService $reports,
        private readonly DashboardService $dashboard,
    ) {
    }

    public function index(ReportRequest $request): View
    {
        $user = $request->user();
        $type = $request->type();
        $filters = $request->filters();
        $perPage = (int) config('reports.per_page');

        if ($type->isDetail()) {
            $query = $this->reports->detailQuery($user, $type, $filters);
            $totals = $this->reports->detailTotals($type, $query);
            $rows = $query->paginate($perPage)->withQueryString()
                ->through(fn ($attendance) => $this->reports->detailRow($type, $attendance));
        } else {
            $all = $this->reports->summaryRows($user, $filters);
            $totals = $this->reports->summaryTotals($all);
            $page = max(1, $request->integer('page', 1));
            $rows = new LengthAwarePaginator($all->forPage($page, $perPage)->values(), $all->count(), $perPage, $page, [
                'path' => $request->url(),
                'query' => $request->query(),
            ]);
        }

        return view('reports.index', [
            'type' => $type,
            'filters' => $filters,
            'rows' => $rows,
            'totals' => $totals,
            'exportQuery' => ['type' => $type->value] + $filters->toQuery(),
            'departments' => Department::orderBy('name')->pluck('name', 'id'),
            'employees' => $this->dashboard->scopedEmployees($user)->with('user:id,name')->orderBy('employee_number')->limit(500)->get()
                ->mapWithKeys(fn (Employee $e) => [$e->id => ($e->user?->name ?? '-').' ('.$e->employee_number.')']),
            'absenceStatuses' => ['absent' => 'Alpha', 'leave' => 'Cuti', 'permission' => 'Izin', 'sick' => 'Sakit'],
        ]);
    }

    public function export(ReportRequest $request, string $format): Response
    {
        $user = $request->user();
        $type = $request->type();
        $filters = $request->filters();
        $filename = "laporan-{$type->value}_{$filters->slug()}.{$format}";

        if ($format === 'xlsx') {
            $this->logExport($type, $format);

            return Excel::download(
                $type->isDetail()
                    ? new AttendanceDetailExport($type, $this->reports->detailQuery($user, $type, $filters), $this->reports)
                    : new AttendanceSummaryExport($this->reports->summaryRows($user, $filters)),
                $filename,
            );
        }

        return $this->pdf($request, $type, $filters, $filename);
    }

    private function logExport(ReportType $type, string $format): void
    {
        ActivityLogger::log('report.exported', null, ['name' => "{$type->title()} (".strtoupper($format).')']);
    }

    private function pdf(ReportRequest $request, ReportType $type, \App\Services\ReportFilters $filters, string $filename): Response|RedirectResponse
    {
        $user = $request->user();
        $max = (int) config('reports.pdf_max_rows');

        if ($type->isDetail()) {
            $query = $this->reports->detailQuery($user, $type, $filters);
            $totals = $this->reports->detailTotals($type, $query);
            $records = (clone $query)->limit($max + 1)->get();
            $rows = $records->map(fn ($attendance) => $this->reports->detailRow($type, $attendance))->values();
        } else {
            $rows = $this->reports->summaryRows($user, $filters);
            $totals = $this->reports->summaryTotals($rows);
        }

        if ($rows->count() > $max) {
            return back()->with('error', "Data lebih dari {$max} baris terlalu besar untuk PDF. Persempit filter atau ekspor ke Excel.");
        }

        $this->logExport($type, 'pdf');
        File::ensureDirectoryExists(storage_path('fonts'));

        return Pdf::loadView('reports.pdf', [
            'type' => $type,
            'filters' => $filters,
            'rows' => $rows,
            'totals' => $totals,
            'departmentName' => $filters->departmentId ? Department::withTrashed()->whereKey($filters->departmentId)->value('name') : null,
            'employeeName' => $filters->employeeId ? Employee::withTrashed()->with(['user' => fn ($q) => $q->withTrashed()])->find($filters->employeeId)?->user?->name : null,
            'generatedBy' => $user->name,
        ])->setPaper('a4', count($type->headings()) > 7 ? 'landscape' : 'portrait')->download($filename);
    }
}
