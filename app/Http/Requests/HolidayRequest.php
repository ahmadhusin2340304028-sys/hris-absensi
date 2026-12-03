<?php

namespace App\Http\Requests;

use App\Models\Holiday;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class HolidayRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Akses dibatasi oleh middleware role:admin,hrd pada route.
        return true;
    }

    public function rules(): array
    {
        $ignoreId = $this->route('holiday')?->id;

        return [
            'holiday_date' => ['required', 'date_format:Y-m-d', function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId) {
                $day = Carbon::parse($value);
                $exists = Holiday::query()
                    ->where('holiday_date', '>=', $day->toDateString())
                    ->where('holiday_date', '<', $day->copy()->addDay()->toDateString())
                    ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
                    ->exists();

                if ($exists) {
                    $fail('Tanggal ini sudah terdaftar sebagai hari libur.');
                }
            }],
            'name' => ['required', 'string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return ['holiday_date' => 'tanggal', 'name' => 'nama hari libur'];
    }
}
