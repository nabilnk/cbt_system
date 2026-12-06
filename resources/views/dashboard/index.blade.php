@extends(
    auth()->user()->isStudent()
    ? 'layouts.student'
    : 'layouts.staff'
)

@section('title', 'Dashboard - ' . auth()->user()->school->displayAppName())

@section('page-title', 'Dashboard')

@section('content')

    @php
        $user = auth()->user();
        $school = $user->school;
    @endphp

    <div class="space-y-6">

        <!-- Page Heading -->

        <div>

            <h1 class="text-2xl font-bold tracking-tight">
                Dashboard
            </h1>

            <p class="cbt-muted mt-1 text-sm">

                @if ($user->isStudent())

                    Informasi dan jadwal ujian Anda.

                @else

                    Ringkasan sistem ujian sekolah Anda.

                @endif

            </p>

        </div>

        <!-- Welcome Card -->

        <section class="relative overflow-hidden rounded-2xl
                                                       bg-gradient-to-br from-slate-900
                                                       via-indigo-950 to-indigo-800
                                                       p-7 text-white sm:p-9">

            <div class="pointer-events-none absolute
                                                           -right-16 -top-20 h-64 w-64
                                                           rounded-full bg-indigo-400/10"></div>

            <div class="pointer-events-none absolute
                                                           -bottom-28 right-24 h-60 w-60
                                                           rounded-full bg-violet-400/10"></div>

            <div class="relative z-10">

                <div class="mb-5 flex items-center gap-3">

                    <div class="rounded-xl bg-white/10 p-3">

                        <x-school-logo :school="$school" :size="30" />

                    </div>

                    <div>

                        <p class="font-semibold">
                            {{ $school->displayAppName() }}
                        </p>

                        <p class="mt-1 text-xs text-indigo-200">
                            {{ $school->name }}
                        </p>

                    </div>

                </div>

                <p class="text-sm text-indigo-200">

                    {{ $user->role->label() }}

                </p>

                <h2 class="mt-2 text-2xl font-bold sm:text-3xl">

                    Selamat datang, {{ $user->name }}.

                </h2>

                <p class="mt-3 max-w-xl text-sm leading-relaxed
                                                              text-indigo-100">

                    @if ($user->isStudent())

                        Melalui portal ini, Anda dapat mengikuti
                        ujian yang telah dijadwalkan oleh sekolah.

                    @elseif ($user->isTeacher())

                        Kelola soal, ujian, dan pengawasan peserta
                        sesuai penugasan Anda.

                    @else

                        Kelola seluruh kebutuhan pelaksanaan ujian
                        sekolah dalam satu sistem terintegrasi.

                    @endif

                </p>

            </div>

        </section>

        @if ($user->isAdmin() && $licenseSummary !== null)

            @include('partials.license-summary', [
                'summary' => $licenseSummary,
            ])

        @endif

        <x-ui.card>

            <div class="flex flex-wrap items-center justify-between gap-4">

                <div class="flex items-center gap-3">

                    <div class="rounded-xl bg-indigo-500/10 p-3">

                        <x-icon name="calendar" class="text-indigo-500" :size="24" />

                    </div>

                    <div>

                        <p class="cbt-muted text-sm">
                            Periode Akademik Aktif
                        </p>

                        <p class="mt-1 text-lg font-semibold">

                            {{ $academicCalendar['year']?->label ?? 'Belum ditentukan' }}

                            @if ($academicCalendar['semester'])

                                — Semester {{ $academicCalendar['semester']->label() }}

                            @endif

                        </p>

                    </div>

                </div>

                @if ($user->isAdmin())

                    <a href="{{ route('admin.academic-years.index') }}" class="cbt-button cbt-button-secondary">
                        Kelola Tahun Ajaran
                    </a>

                @endif

            </div>

        </x-ui.card>

        @if ($user->isAdmin() && $masterSummary !== null)

            <div class="grid gap-4 sm:grid-cols-2">

                <x-ui.card>

                    <div class="flex items-start justify-between gap-4">

                        <div>

                            <p class="cbt-muted text-sm">
                                Mata Pelajaran Aktif
                            </p>

                            <p class="mt-2 text-3xl font-bold">
                                {{ $masterSummary['active_subjects'] }}
                            </p>

                            <a href="{{ route('admin.subjects.index') }}"
                                class="mt-3 inline-block text-xs font-medium text-indigo-500 hover:underline">
                                Kelola Mata Pelajaran
                            </a>

                        </div>

                        <div class="rounded-xl bg-indigo-500/10 p-3">

                            <x-icon name="book" :size="26" class="text-indigo-500" />

                        </div>

                    </div>

                </x-ui.card>

                <x-ui.card>

                    <div class="flex items-start justify-between gap-4">

                        <div>

                            <p class="cbt-muted text-sm">
                                Kelas Aktif
                            </p>

                            <p class="mt-2 text-3xl font-bold">
                                {{ $masterSummary['active_classes'] }}
                            </p>

                            <p class="cbt-muted mt-1 text-xs">

                                {{ $academicCalendar['year']?->label
                ?? 'Belum ada tahun ajaran aktif' }}

                            </p>

                            <a href="{{ route('admin.school-classes.index', [
                'academic_year_id' => $academicCalendar['year']?->id,
            ]) }}" class="mt-3 inline-block text-xs font-medium text-indigo-500 hover:underline">
                                Kelola Kelas
                            </a>

                        </div>

                        <div class="rounded-xl bg-emerald-500/10 p-3">

                            <x-icon name="school" :size="26" class="text-emerald-500" />

                        </div>

                    </div>

                </x-ui.card>

            </div>

        @endif

        @if ($user->isAdmin() && $teacherSummary !== null)

            <x-ui.card>

                <div class="flex flex-wrap items-center justify-between gap-4">

                    <div class="flex items-center gap-4">

                        <div class="rounded-xl bg-violet-500/10 p-3">

                            <x-icon name="users" :size="26" class="text-violet-500" />

                        </div>

                        <div>

                            <p class="cbt-muted text-sm">
                                Guru Aktif
                            </p>

                            <p class="mt-1 text-2xl font-bold">

                                {{ $teacherSummary['active'] }}

                                <span class="cbt-muted text-sm font-normal">
                                    / {{ $teacherSummary['total'] }}
                                </span>

                            </p>

                            <p class="cbt-muted text-xs">
                                Total akun Guru terdaftar
                            </p>

                        </div>

                    </div>

                    <a href="{{ route('admin.teachers.index') }}" class="cbt-button cbt-button-secondary">
                        Kelola Guru
                    </a>

                </div>

            </x-ui.card>

        @endif

        @if ($user->isTeacher() && $teachingSummary !== null)

            <div class="grid gap-4 sm:grid-cols-3">

                <x-ui.card>

                    <p class="cbt-muted text-sm">
                        Mata Pelajaran Diampu
                    </p>

                    <p class="mt-2 text-3xl font-bold">
                        {{ $teachingSummary['subjects'] }}
                    </p>

                    <a href="{{ route('teacher.subjects.index') }}"
                        class="mt-3 inline-block text-xs font-medium text-indigo-500 hover:underline">
                        Lihat Mata Pelajaran
                    </a>

                </x-ui.card>

                <x-ui.card>

                    <p class="cbt-muted text-sm">
                        Kelas Diampu
                    </p>

                    <p class="mt-2 text-3xl font-bold">
                        {{ $teachingSummary['classes'] }}
                    </p>

                    <a href="{{ route('teacher.school-classes.index') }}"
                        class="mt-3 inline-block text-xs font-medium text-indigo-500 hover:underline">
                        Lihat Kelas
                    </a>

                </x-ui.card>

                <x-ui.card>

                    <p class="cbt-muted text-sm">
                        Penugasan Efektif
                    </p>

                    <p class="mt-2 text-3xl font-bold">
                        {{ $teachingSummary['assignments'] }}
                    </p>

                    <p class="cbt-muted mt-3 text-xs">
                        Periode akademik berjalan
                    </p>

                </x-ui.card>

            </div>

        @endif

        @if ($user->isAdmin() && $studentSummary !== null)

            <x-ui.card>

                <div class="flex flex-wrap items-center justify-between gap-4">

                    <div class="flex items-center gap-4">

                        <div class="rounded-xl bg-emerald-500/10 p-3">
                            <x-icon name="users" :size="26" class="text-emerald-500" />
                        </div>

                        <div>
                            <p class="cbt-muted text-sm">Siswa Aktif</p>

                            <p class="mt-1 text-2xl font-bold">
                                {{ $studentSummary['active'] }}
                                <span class="cbt-muted text-sm font-normal">
                                    / {{ $studentSummary['total'] }}
                                </span>
                            </p>

                            <p class="cbt-muted text-xs">
                                Total akun siswa terdaftar
                            </p>
                        </div>

                    </div>

                    <a href="{{ route('admin.students.index') }}" class="cbt-button cbt-button-secondary">
                        Kelola Siswa
                    </a>

                </div>

            </x-ui.card>

        @endif

        @if ($user->isTeacher())

            <x-ui.card>
                <p class="cbt-muted text-sm">Siswa Diampu</p>

                <p class="mt-2 text-3xl font-bold">
                    {{ $rosterCount }}
                </p>

                <a href="{{ route('teacher.students.index') }}"
                    class="mt-3 inline-block text-xs font-medium text-indigo-500 hover:underline">
                    Lihat Daftar Siswa
                </a>
            </x-ui.card>

        @endif

        @if ($user->isStudent())

            <x-ui.card>
                <p class="cbt-muted text-sm">Kelas Saat Ini</p>

                <p class="mt-2 text-xl font-bold">
                    {{ $studentEnrollment?->schoolClass?->displayName()
                ?? 'Belum ditempatkan' }}
                </p>

                <p class="cbt-muted mt-1 text-sm">
                    {{ $studentEnrollment?->academicYear?->label ?? '-' }}
                </p>
            </x-ui.card>

        @endif

        @if ($user->isStudent())

            <!-- Student Information -->

            <div class="grid gap-4 sm:grid-cols-2">

                <x-ui.card>

                    <div class="flex items-center gap-3">

                        <div class="rounded-xl bg-indigo-500/10 p-3">

                            <x-icon name="card" class="text-indigo-500" :size="23" />

                        </div>

                        <div>

                            <p class="cbt-muted text-sm">
                                NISN
                            </p>

                            <p class="mt-1 font-semibold">

                                {{ $user->nisn }}

                            </p>

                        </div>

                    </div>

                </x-ui.card>

                <x-ui.card>

                    <div class="flex items-center gap-3">

                        <div class="rounded-xl bg-emerald-500/10 p-3">

                            <x-icon name="shield" class="text-emerald-500" :size="23" />

                        </div>

                        <div>

                            <p class="cbt-muted text-sm">
                                Status Akun
                            </p>

                            <div class="mt-1">

                                <x-ui.badge :variant="$user->is_active ? 'success' : 'danger'">

                                    {{ $user->is_active ? 'Aktif' : 'Nonaktif' }}

                                </x-ui.badge>

                            </div>

                        </div>

                    </div>

                </x-ui.card>

            </div>

            <x-ui.card title="Sesi Ujian">

                <p class="cbt-muted mb-4 text-sm">
                    Lihat jadwal ujian yang dapat Anda ikuti.
                </p>

                <a href="{{ route('student.exam-sessions.index') }}" class="cbt-button cbt-button-primary">
                    Lihat Jadwal Ujian
                </a>

            </x-ui.card>

        @else

            <!-- Staff Information -->

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">

                <x-ui.card>

                    <div class="flex items-start justify-between gap-3">

                        <div class="min-w-0">

                            <p class="cbt-muted text-sm">
                                Sekolah
                            </p>

                            <p class="mt-2 break-words font-semibold">
                                {{ $school->name }}
                            </p>

                        </div>

                        <div class="rounded-xl bg-indigo-500/10 p-3">

                            <x-icon name="school" class="text-indigo-500" :size="22" />

                        </div>

                    </div>

                </x-ui.card>

                <x-ui.card>

                    <div class="flex items-start justify-between gap-3">

                        <div>

                            <p class="cbt-muted text-sm">
                                Hak Akses
                            </p>

                            <p class="mt-2 font-semibold">
                                {{ $user->role->label() }}
                            </p>

                        </div>

                        <div class="rounded-xl bg-violet-500/10 p-3">

                            <x-icon name="user" class="text-violet-500" :size="22" />

                        </div>

                    </div>

                </x-ui.card>

                <x-ui.card>

                    <div class="flex items-start justify-between gap-3">

                        <div>

                            <p class="cbt-muted text-sm">
                                Status Akun
                            </p>

                            <div class="mt-2">

                                <x-ui.badge :variant="$user->is_active ? 'success' : 'danger'">

                                    {{ $user->is_active ? 'Aktif' : 'Nonaktif' }}

                                </x-ui.badge>

                            </div>

                        </div>

                        <div class="rounded-xl bg-emerald-500/10 p-3">

                            <x-icon name="shield" class="text-emerald-500" :size="22" />

                        </div>

                    </div>

                </x-ui.card>

                <x-ui.card>

                    <div class="flex items-start justify-between gap-3">

                        <div class="min-w-0">

                            <p class="cbt-muted text-sm">
                                Zona Waktu
                            </p>

                            <p class="mt-2 break-words font-semibold">
                                {{ $school->timezone }}
                            </p>

                        </div>

                        <div class="rounded-xl bg-amber-500/10 p-3">

                            <x-icon name="clock" class="text-amber-500" :size="22" />

                        </div>

                    </div>

                </x-ui.card>

            </div>

            @if ($user->isAdmin() || $user->isTeacher())
                <x-ui.card title="Pemulihan Akses Ujian">
                    <p class="cbt-muted mb-4 text-sm">
                        Kelola permintaan pemulihan akses peserta sesuai kewenangan Anda.
                    </p>
                    <a href="{{ route($user->isAdmin() ? 'admin.exam-recoveries.index' : 'teacher.exam-recoveries.index') }}"
                        class="cbt-button cbt-button-primary">
                        Lihat Permintaan Pemulihan
                    </a>
                </x-ui.card>
            @endif


            {{-- Tambahan Batch 5.6, setelah Pemulihan Akses Ujian --}}
            @if ($user->isAdmin() || $user->isTeacher())
                <x-ui.card title="Pengawasan Ujian">
                    <p class="cbt-muted mb-4 text-sm">
                        Periksa laporan aktivitas peserta dan kelola akses ujian sesuai kewenangan Anda.
                    </p>
                    <a href="{{ route($user->isAdmin() ? 'admin.exam-security.index' : 'teacher.exam-security.index') }}"
                        class="cbt-button cbt-button-primary">
                        Lihat Pengawasan Ujian
                    </a>
                </x-ui.card>
            @endif

            @if ($user->isAdmin() || $user->isTeacher())
                <x-ui.card title="Monitoring Ujian">
                    <p class="cbt-muted mb-4 text-sm">
                        Pantau status peserta, progres pengerjaan, dan sisa waktu sesuai kewenangan Anda.
                    </p>
                    <a href="{{ route($user->isAdmin() ? 'admin.exam-monitoring.index' : 'teacher.exam-monitoring.index') }}"
                        class="cbt-button cbt-button-primary">
                        Buka Monitoring Ujian
                    </a>
                </x-ui.card>
            @endif

            @if ($user->isAdmin() || $user->isTeacher())
                <x-ui.card title="Koreksi Uraian">
                    <p class="cbt-muted mb-4 text-sm">Periksa jawaban peserta dan simpan penilaian berdasarkan rubrik soal.</p>
                    <a href="{{ route($user->isAdmin() ? 'admin.essay-grading.index' : 'teacher.essay-grading.index') }}"
                        class="cbt-button cbt-button-primary">Buka Koreksi Uraian</a>
                </x-ui.card>
            @endif

            @if ($user->isAdmin() && request()->routeIs('admin.dashboard'))

                <x-ui.card title="Pengaturan Sistem">
                    <p class="cbt-muted mb-4 text-sm">Kelola konfigurasi sekolah dan akses pengelolaan ujian.</p>
                    <a href="{{ route('admin.settings.hub') }}" class="cbt-button cbt-button-secondary">
                        Buka Pengaturan Sistem
                    </a>
                </x-ui.card>

                @include('admin.partials.dashboard-analytics')

            @else

                <div class="grid gap-5 xl:grid-cols-2">

                    <x-ui.card title="Ringkasan Ujian">

                        <x-ui.empty-state title="Belum ada informasi ujian"
                            description="Statistik dan aktivitas ujian akan tersedia setelah modul ujian diimplementasikan."
                            icon="chart" />

                    </x-ui.card>

                    <x-ui.card title="Aktivitas Sesi">

                        <x-ui.empty-state title="Belum ada sesi aktif"
                            description="Informasi peserta dan sesi ujian akan ditampilkan melalui modul monitoring."
                            icon="monitor" />

                    </x-ui.card>

                </div>

            @endif

        @endif

    </div>

@endsection