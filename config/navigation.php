<?php

return [

    [
        'label' => 'Utama',

        'items' => [
            [
                'label' => 'Dashboard',
                'icon' => 'dashboard',
                'route' => 'dashboard',
                'roles' => ['admin', 'teacher'],
            ],
        ],
    ],

    [
        'label' => 'Manajemen',

        'items' => [
            [
                'label' => 'Tahun Ajaran',
                'icon' => 'calendar',
                'route' => 'admin.academic-years.index',
                'active' => 'admin.academic-years.*',
                'roles' => ['admin'],
            ],
            [
                'label' => 'Mata Pelajaran',
                'icon' => 'book',
                'route' => null,
                'roles' => ['admin', 'teacher'],
            ],
            [
                'label' => 'Kelas',
                'icon' => 'school',
                'route' => null,
                'roles' => ['admin', 'teacher'],
            ],
            [
                'label' => 'Siswa',
                'icon' => 'users',
                'route' => null,
                'roles' => ['admin', 'teacher'],
            ],
            [
                'label' => 'User Guru',
                'icon' => 'user',
                'route' => null,
                'roles' => ['admin'],
            ],
        ],
    ],

    [
        'label' => 'Ujian',

        'items' => [
            [
                'label' => 'Bank Soal',
                'icon' => 'library',
                'route' => null,
                'roles' => ['admin', 'teacher'],
            ],
            [
                'label' => 'Periode Ujian',
                'icon' => 'calendar',
                'route' => null,
                'roles' => ['admin', 'teacher'],
            ],
            [
                'label' => 'Ujian',
                'icon' => 'clipboard',
                'route' => null,
                'roles' => ['admin', 'teacher'],
            ],
            [
                'label' => 'Sesi Ujian',
                'icon' => 'clock',
                'route' => null,
                'roles' => ['admin', 'teacher'],
            ],
            [
                'label' => 'Monitoring',
                'icon' => 'monitor',
                'route' => null,
                'roles' => ['admin', 'teacher'],
            ],
        ],
    ],

    [
        'label' => 'Lainnya',

        'items' => [
            [
                'label' => 'Cetak Kartu',
                'icon' => 'card',
                'route' => null,
                'roles' => ['admin'],
            ],
            [
                'label' => 'Laporan Nilai',
                'icon' => 'chart',
                'route' => null,
                'roles' => ['admin', 'teacher'],
            ],
            [
                'label' => 'Pengaturan',
                'icon' => 'settings',
                'route' => 'admin.settings.edit',
                'active' => 'admin.settings.*',
                'roles' => ['admin'],
            ],
        ],
    ],

];