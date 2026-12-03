<?php

return [
    // Rentang satu pengajuan (hari kalender).
    'max_range_days' => 90,

    // Izin dan sakit boleh diajukan mundur sekian hari. Cuti hanya untuk hari ini dan seterusnya.
    'max_backdate_days' => 7,

    // Sakit selama sekian hari kerja atau lebih wajib melampirkan surat keterangan.
    'sick_attachment_min_days' => 2,

    'attachment_max_kb' => 2048,
];
