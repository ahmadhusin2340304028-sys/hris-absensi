<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Akses dibatasi oleh middleware role:admin,hrd pada route.
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('shifts', 'name')->ignore($this->route('shift')?->id)->whereNull('deleted_at')],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'late_tolerance_min' => ['required', 'integer', 'between:0,120'],
            'overtime_after_min' => ['required', 'integer', 'between:0,240'],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama shift',
            'start_time' => 'jam masuk',
            'end_time' => 'jam pulang',
            'late_tolerance_min' => 'toleransi keterlambatan',
            'overtime_after_min' => 'batas lembur',
        ];
    }

    public function messages(): array
    {
        return [
            'start_time.date_format' => 'Jam masuk harus berformat JJ:MM.',
            'end_time.date_format' => 'Jam pulang harus berformat JJ:MM.',
            'end_time.different' => 'Jam pulang tidak boleh sama dengan jam masuk.',
        ];
    }

    /**
     * Data siap simpan. Shift lintas hari jika jam pulang tidak lebih besar dari jam masuk.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $data = $this->validated();
        $data['is_active'] = $this->boolean('is_active');
        $data['is_overnight'] = $data['end_time'] <= $data['start_time'];

        return $data;
    }
}
