<?php

return [
    // Content-Security-Policy: enforce (blokir pelanggaran), report-only (hanya catat di konsol browser), off.
    // Jika ada fitur yang terblokir setelah deploy, pindahkan sementara ke report-only lalu periksa konsol browser.
    'csp' => env('SECURITY_CSP', 'enforce'),

    // Host tambahan untuk aset (mis. CDN), pisahkan dengan koma. Contoh: https://cdn.example.com
    'asset_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('SECURITY_ASSET_HOSTS', ''))))),
];
