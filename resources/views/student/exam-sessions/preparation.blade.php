@extends('layouts.student')
@section('title', 'Persiapan Ujian - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Persiapan Ujian')
@section('content')
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Persiapan Ujian</h1>
                <p class="cbt-muted text-sm">{{ $record['name'] }} · {{ auth()->user()->name }}</p>
            </div>
            <a class="cbt-button cbt-button-secondary"
                href="{{ route('student.exam-sessions.show', $record['id']) }}">Kembali</a>
        </div>
        <x-ui.card title="{{ $record['title'] }}">
            <x-ui.badge variant="success">Akses terverifikasi</x-ui.badge>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="cbt-muted text-sm">Durasi latihan</p>
                    <p class="text-xl font-semibold">{{ $record['practice_minutes'] }} menit</p>
                </div>
                <div>
                    <p class="cbt-muted text-sm">Durasi ujian</p>
                    <p class="text-xl font-semibold">{{ $record['main_minutes'] }} menit</p>
                </div>
            </div>
        </x-ui.card>
        <x-ui.card title="Petunjuk dan Tata Tertib">
            <p class="whitespace-pre-wrap break-words text-sm">{{ $record['instructions'] }}</p>
            <p class="cbt-muted mt-4 text-sm">Latihan wajib diselesaikan sebelum ujian utama. Jawaban latihan tidak
                memengaruhi nilai ujian.</p>
        </x-ui.card>
        <x-ui.card title="Kesiapan Browser">
            <div x-data="{ supported: false, online: true }"
                x-init="supported = !!document.fullscreenEnabled; online = navigator.onLine" @online.window="online = true"
                @offline.window="online = false" class="space-y-3">
                <div>
                    <p class="text-sm font-medium">Dukungan fullscreen</p>
                    <p class="cbt-muted text-sm"
                        x-text="supported ? 'Tersedia' : 'Tidak terdeteksi. Gunakan Chrome atau Edge desktop.'"></p>
                </div>
                <div>
                    <p class="text-sm font-medium">Koneksi browser</p>
                    <p class="cbt-muted text-sm"
                        x-text="online ? 'Browser terhubung ke jaringan' : 'Browser melaporkan tidak terhubung' "></p>
                </div>
                <p class="cbt-muted text-sm">Siapkan perangkat dan ikuti petunjuk pengawas.</p>
            </div>
        </x-ui.card>
        @if($errors->any())
            <div role="alert" class="rounded-xl border border-red-500/50 p-4 text-sm text-red-600 dark:text-red-400">
                @foreach($errors->all() as $message)
                <p>{{ $message }}</p>@endforeach
            </div>
        @endif
        <x-ui.card title="Konfirmasi Persiapan">
            <form method="POST" action="{{ route('student.exam-sessions.attempt.prepare', $record['id']) }}"
                class="space-y-3">
                @csrf
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required> Saya
                    telah membaca petunjuk ujian.</label>
                <x-ui.button type="submit">Simpan Persiapan</x-ui.button>
            </form>
            <p class="cbt-muted mt-3 text-sm">Waktu pengerjaan belum berjalan.</p>
        </x-ui.card>
    </div>
@endsection