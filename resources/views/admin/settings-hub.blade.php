@extends('layouts.staff')

@section('title', 'Pengaturan Sistem - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Pengaturan Sistem')

@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Pengaturan Sistem</h1>
                <p class="cbt-muted mt-1 text-sm">Kelola konfigurasi sekolah dan pelaksanaan ujian.</p>
            </div>
            <a href="{{ route('admin.dashboard') }}" class="cbt-button cbt-button-secondary">Kembali</a>
        </div>

        <x-ui.card title="Sekolah">
            <p class="font-semibold">{{ auth()->user()->school->name }}</p>
            <p class="cbt-muted mt-1 text-sm">Zona waktu: {{ auth()->user()->school->timezone }}</p>
        </x-ui.card>

        <div class="grid gap-4 sm:grid-cols-2">
            @foreach([
                ['Pengaturan Sekolah', 'Kelola identitas sekolah dan pengaturan yang tersedia.', 'admin.settings.edit'],
                ['Tahun Ajaran', 'Kelola tahun ajaran dan semester.', 'admin.academic-years.index'],
                ['Sesi Ujian', 'Kelola jadwal, peserta, dan pelaksanaan ujian.', 'admin.exam-sessions.index'],
                ['Laporan Nilai', 'Lihat hasil ujian yang tersedia.', 'results.report'],
                ['Analisis Jawaban', 'Lihat ringkasan jawaban dan statistik butir.', 'results.analysis'],
            ] as [$label, $description, $destination])
                <x-ui.card>
                    <h2 class="font-semibold">{{ $label }}</h2>
                    <p class="cbt-muted mt-2 text-sm">{{ $description }}</p>
                    <a href="{{ route($destination) }}" class="cbt-button cbt-button-secondary mt-4">Buka {{ $label }}</a>
                </x-ui.card>
            @endforeach
        </div>
    </div>
@endsection