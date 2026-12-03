<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AttendanceActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->employee !== null;
    }

    public function rules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'selfie' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('attendance.selfie_max_kb')],
        ];
    }

    public function messages(): array
    {
        return [
            'latitude.required' => 'Lokasi GPS belum terdeteksi. Izinkan akses lokasi lalu coba lagi.',
            'longitude.required' => 'Lokasi GPS belum terdeteksi. Izinkan akses lokasi lalu coba lagi.',
            'selfie.image' => 'Foto selfie harus berupa gambar.',
            'selfie.max' => 'Ukuran foto selfie maksimal 2 MB.',
        ];
    }
}
