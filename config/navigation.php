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
                'route' => 'admin.subjects.index',
                'active' => 'admin.subjects.*',
                'roles' => ['admin'],
            ],
            [
                'label' => 'Mata Pelajaran',
                'icon' => 'book',
                'route' => 'teacher.subjects.index',
                'active' => 'teacher.subjects.*',
                'roles' => ['teacher'],
            ],
            [
                'label' => 'Kelas',
                'icon' => 'school',
                'route' => 'admin.school-classes.index',
                'active' => 'admin.school-classes.*',
                'roles' => ['admin'],
            ],
            [
                'label' => 'Kelas',
                'icon' => 'school',
                'route' => 'teacher.school-classes.index',
                'active' => 'teacher.school-classes.*',
                'roles' => ['teacher'],
            ],
            [
                'label' => 'Siswa',
                'icon' => 'users',
                'route' => 'admin.students.index',
                'active' => 'admin.students.*',
                'roles' => ['admin'],
            ],
            [
                'label' => 'Siswa',
                'icon' => 'users',
                'route' => 'teacher.students.index',
                'active' => 'teacher.students.*',
                'roles' => ['teacher'],
            ],
            [
                'label' => 'User Guru',
                'icon' => 'user',
                'route' => 'admin.teachers.index',
                'active' => 'admin.teachers.*',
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
                'route' => 'admin.questions.index',
                'active' => 'admin.questions.*',
                'roles' => ['admin'],
            ],
            [
                'label' => 'Bank Soal',
                'icon' => 'library',
                'route' => 'teacher.questions.index',
                'active' => 'teacher.questions.*',
                'roles' => ['teacher'],
            ],
            [
                'label' => 'Periode Ujian',
                'icon' => 'calendar',
                'route' => 'admin.exam-periods.index',
                'active' => 'admin.exam-periods.*',
                'roles' => ['admin'],
            ],
            [
                'label' => 'Paket Ujian',
                'icon' => 'clipboard',
                'route' => 'admin.exam-packages.index',
                'active' => 'admin.exam-packages.*',
                'roles' => ['admin'],
            ],
            [
                'label' => 'Sesi Ujian',
                'icon' => 'clock',
                'route' => 'admin.exam-sessions.index',
                'active' => 'admin.exam-sessions.*',
                'roles' => ['admin'],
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