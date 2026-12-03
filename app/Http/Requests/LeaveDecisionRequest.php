<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LeaveDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Kewenangan dicek lewat LeaveRequestPolicy::decide di controller.
        return true;
    }

    public function rules(): array
    {
        return [
            'note' => [$this->routeIs('approvals.reject') ? 'required' : 'nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['note' => 'catatan'];
    }

    public function messages(): array
    {
        return ['note.required' => 'Alasan penolakan wajib diisi agar pemohon mengetahuinya.'];
    }
}
