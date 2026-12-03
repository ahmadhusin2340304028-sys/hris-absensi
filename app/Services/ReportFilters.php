<?php

namespace App\Services;

use Illuminate\Support\Carbon;

final class ReportFilters
{
    public function __construct(
        public readonly Carbon $from,
        public readonly Carbon $to,
        public readonly ?int $departmentId = null,
        public readonly ?int $employeeId = null,
        public readonly string $search = '',
        public readonly ?string $status = null,
    ) {
    }

    /**
     * Parameter query untuk membangun ulang tautan (mis. tombol ekspor).
     *
     * @return array<string, string|int>
     */
    public function toQuery(): array
    {
        return array_filter([
            'from' => $this->from->toDateString(),
            'to' => $this->to->toDateString(),
            'department_id' => $this->departmentId,
            'employee_id' => $this->employeeId,
            'q' => $this->search !== '' ? $this->search : null,
            'status' => $this->status,
        ], fn ($value) => $value !== null);
    }

    public function periodLabel(): string
    {
        return $this->from->translatedFormat('d M Y').' - '.$this->to->translatedFormat('d M Y');
    }

    public function slug(): string
    {
        return $this->from->toDateString().'_'.$this->to->toDateString();
    }
}
