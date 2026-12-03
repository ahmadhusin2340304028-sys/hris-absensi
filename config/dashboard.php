<?php

return [
    // Lama cache grafik dashboard (detik). 0 untuk mematikan. Angka ringkasan hari ini tidak di-cache.
    'chart_cache_seconds' => (int) env('DASHBOARD_CHART_CACHE', 60),
];
