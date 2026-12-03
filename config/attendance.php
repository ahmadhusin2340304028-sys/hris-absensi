<?php

return [
    // Akurasi GPS terburuk (meter) yang masih diterima server.
    'max_accuracy_m' => 100,

    // Absen masuk dibuka sekian menit sebelum jam masuk shift.
    'check_in_window_before_min' => 120,

    // Untuk shift lintas hari: batas check-out setelah jam pulang (menit).
    'check_out_grace_min' => 180,

    // Selfie wajib saat check-in dan check-out.
    'selfie_required' => true,
    'selfie_max_kb' => 2048,

    // Foto selfie dihapus setelah sekian hari (data absensinya tetap). 0 = simpan selamanya.
    'selfie_retention_days' => (int) env('SELFIE_RETENTION_DAYS', 365),
];
