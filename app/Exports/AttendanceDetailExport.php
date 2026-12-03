<?php

namespace App\Exports;

use App\Enums\ReportType;
use App\Services\AttendanceReportService;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Ekspor rincian lewat query sehingga data diambil per potongan (hemat memori).
 */
class AttendanceDetailExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles, WithTitle
{
    public function __construct(
        private readonly ReportType $type,
        private readonly Builder $query,
        private readonly AttendanceReportService $reports,
    ) {
    }

    public function query(): Builder
    {
        return $this->query;
    }

    /** @return array<int, string> */
    public function headings(): array
    {
        return $this->type->headings();
    }

    /**
     * @param  \App\Models\Attendance  $row
     * @return array<int, string|int>
     */
    public function map($row): array
    {
        return $this->reports->detailRow($this->type, $row);
    }

    public function title(): string
    {
        return $this->type->label();
    }

    /** @return array<int, array<string, mixed>> */
    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
