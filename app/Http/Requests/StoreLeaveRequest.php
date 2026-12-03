<?php

namespace App\Http\Requests;

use App\Enums\LeaveType;
use App\Services\LeaveService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class StoreLeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->employee !== null;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(LeaveType::class)],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:500'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.config('leave.attachment_max_kb')],
        ];
    }

    public function attributes(): array
    {
        return [
            'type' => 'jenis pengajuan',
            'start_date' => 'tanggal mulai',
            'end_date' => 'tanggal selesai',
            'reason' => 'alasan',
            'attachment' => 'dokumen pendukung',
        ];
    }

    public function messages(): array
    {
        return [
            'attachment.mimes' => 'Dokumen pendukung harus berupa PDF, JPG, atau PNG.',
            'attachment.max' => 'Ukuran dokumen pendukung maksimal 2 MB.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $problems = app(LeaveService::class)->problems(
                $this->user()->employee,
                LeaveType::from($this->input('type')),
                Carbon::parse($this->input('start_date'))->startOfDay(),
                Carbon::parse($this->input('end_date'))->startOfDay(),
                $this->hasFile('attachment'),
            );

            foreach ($problems as $field => $message) {
                $validator->errors()->add($field, $message);
            }
        });
    }
}
