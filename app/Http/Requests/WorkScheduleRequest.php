<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WorkScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Akses dibatasi oleh middleware role:admin,hrd pada route.
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('work_schedules', 'name')->ignore($this->route('schedule')?->id)->whereNull('deleted_at')],
            'work_days' => ['required', 'array', 'min:1'],
            'work_days.*' => ['integer', 'between:1,7', 'distinct'],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nama jadwal', 'work_days' => 'hari kerja'];
    }

    public function messages(): array
    {
        return ['work_days.required' => 'Pilih minimal satu hari kerja.', 'work_days.min' => 'Pilih minimal satu hari kerja.'];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->validated();
        $days = array_map('intval', $data['work_days']);
        sort($days);
        $data['work_days'] = array_values($days);

        return $data;
    }
}
