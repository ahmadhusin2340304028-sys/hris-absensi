<?php

namespace App\Http\Requests;

use App\Enums\ReportType;
use App\Services\ReportFilters;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Akses dibatasi oleh middleware role:admin,hrd,manager pada route.
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::enum(ReportType::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'department_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['absent', 'leave', 'permission', 'sick'])],
        ];
    }

    public function attributes(): array
    {
        return [
            'from' => 'tanggal awal',
            'to' => 'tanggal akhir',
            'department_id' => 'departemen',
            'employee_id' => 'karyawan',
            'q' => 'kata kunci',
        ];
    }

    public function messages(): array
    {
        return ['to.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.'];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $max = (int) config('reports.max_range_days');
            $filters = $this->filters();

            if ((int) $filters->from->diffInDays($filters->to) + 1 > $max) {
                $validator->errors()->add('to', "Rentang laporan paling lama {$max} hari.");
            }
        });
    }

    public function type(): ReportType
    {
        return ReportType::tryFrom((string) $this->query('type')) ?? ReportType::Summary;
    }

    public function filters(): ReportFilters
    {
        $from = $this->filled('from') ? Carbon::parse($this->input('from'))->startOfDay() : today()->startOfMonth();
        $to = $this->filled('to') ? Carbon::parse($this->input('to'))->startOfDay() : today();

        if ($to->lt($from)) {
            $to = $from->copy();
        }

        return new ReportFilters(
            $from,
            $to,
            $this->filled('department_id') ? $this->integer('department_id') : null,
            $this->filled('employee_id') ? $this->integer('employee_id') : null,
            trim($this->string('q')->toString()),
            $this->filled('status') ? $this->string('status')->toString() : null,
        );
    }
}
