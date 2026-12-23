<?php

return [
    'demo' => (bool) env('CCM_DEMO', false),
    'demo_password' => env('CCM_DEMO_PASSWORD'),
    'engine' => env('CCM_ENGINE') ?: base_path('engine/target/release/ccm-engine'.(PHP_OS_FAMILY === 'Windows' ? '.exe' : '')),
    'backup_dir' => storage_path('app/cadangan'),
    'backup_copy' => env('CCM_BACKUP_COPY'),
    'backup_keep' => 60,

    'units' => ['edu' => 'Edu Creative', 'nasi' => 'Nasimura', 'booth' => 'Boothcin', 'sewa' => 'Sewa Tempat', 'umum' => 'Umum'],
    'unit_icons' => ['edu' => 'toy', 'nasi' => 'bowl', 'booth' => 'cup', 'sewa' => 'door', 'umum' => 'wallet'],
    'roles' => ['pemilik' => 'Pemilik', 'admin' => 'Admin', 'kasir' => 'Kasir'],
    // Potongan harga terbesar yang boleh diberikan tiap peran, dalam persen.
    'max_discount' => ['pemilik' => 90, 'admin' => 25, 'kasir' => 5],
];
