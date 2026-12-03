<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Akses dibatasi oleh middleware role:admin,hrd pada route.
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_m' => ['required', 'integer', 'between:20,5000'],
            'is_active' => ['boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama lokasi',
            'address' => 'alamat',
            'latitude' => 'latitude',
            'longitude' => 'longitude',
            'radius_m' => 'radius',
        ];
    }

    public function messages(): array
    {
        return [
            'latitude.required' => 'Titik lokasi belum dipilih. Klik peta untuk menentukan titik.',
            'longitude.required' => 'Titik lokasi belum dipilih. Klik peta untuk menentukan titik.',
            'radius_m.between' => 'Radius harus antara 20 dan 5000 meter.',
        ];
    }
}
