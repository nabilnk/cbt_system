@extends('layouts.student')
@section('title', 'Detail Sesi - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Detail Sesi')
@section('content')
    <div class="mx-auto max-w-4xl space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ $record['name'] }}</h1>
                <p class="cbt-muted text-sm">{{ $record['period'] }} · {{ $record['code'] }}</p>
            </div>
            <a class="cbt-button cbt-button-secondary" href="{{ route('student.exam-sessions.index') }}">Kembali</a>
        </div>
        <x-ui.card title="Informasi Sesi">
            <p>{{ $record['starts_at'] }} – {{ $record['ends_at'] }}</p>
            <p class="cbt-muted text-xs">{{ $record['timezone'] }}</p>
            <div class="mt-4 space-y-3">
                @foreach($record['exams'] as $exam)
                    <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                        <p class="font-semibold">{{ $exam['position'] }}. {{ $exam['title'] }}</p>
                        <p class="cbt-muted text-sm">Latihan {{ $exam['practice_minutes'] }} menit · Ujian
                            {{ $exam['main_minutes'] }} menit
                        </p>
                    </div>
                @endforeach
            </div>
        </x-ui.card>
        <x-ui.card title="Akses Sesi">
            @if($record['state'] === 'upcoming')
                <p>Sesi belum dimulai. Kembali pada waktu yang tertera.</p>
            @elseif($record['state'] === 'ended' && !$record['active_main'])
                <p>Jadwal sesi telah berakhir.</p>
            @elseif($record['admission'] === 'other_browser')
                <p class="mb-4">Sesi telah diotorisasi pada browser lain. Hubungi pengawas jika perlu berpindah komputer.</p>
                <a class="cbt-button cbt-button-secondary"
                    href="{{ route('student.exam-sessions.recovery', $record['id']) }}">Ajukan Pemulihan Akses</a>
            @elseif($record['admission'] === 'authorized')
                <p class="mb-4">Akses sesi telah diverifikasi.</p>
                <a class="cbt-button cbt-button-primary"
                    href="{{ route($record['active_main'] ? 'student.exam-sessions.main' : ($record['active_practice'] ? 'student.exam-sessions.attempt' : 'student.exam-sessions.preparation'), $record['id']) }}">{{ $record['active_main'] || $record['active_practice'] ? 'Lanjutkan Ujian' : 'Lanjut ke Persiapan' }}</a>
            @else
                <p class="cbt-muted mb-4 text-sm">Gunakan komputer atau laptop. Masukkan token yang diberikan oleh petugas.</p>
                <div x-data x-init="@if($errors->has('token')) $refs.tokenDialog.showModal() @endif">
                    <button type="button" class="cbt-button cbt-button-primary" @click="$refs.tokenDialog.showModal()">Masukkan Token</button>
                    <dialog x-ref="tokenDialog" aria-labelledby="token-dialog-title" class="cbt-exam-dialog" @close="$refs.tokenInput.value = ''">
                        <h2 id="token-dialog-title" class="text-lg font-bold">Masukkan Token Ujian</h2>
                        <form method="POST" action="{{ route('student.exam-sessions.admit', $record['id']) }}" class="mt-4 space-y-4" autocomplete="off">
                            @csrf
                            <label for="exam-token" class="cbt-field-label">Token Ujian</label>
                            <input id="exam-token" x-ref="tokenInput" name="token" type="password" class="cbt-input" maxlength="12"
                                minlength="12" pattern="[0-9A-Fa-f]{12}" autocomplete="off" spellcheck="false" autofocus required>
                            @error('token') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                            <div class="flex flex-wrap gap-2">
                                <button type="button" class="cbt-button cbt-button-secondary" @click="$refs.tokenDialog.close()">Batal</button>
                                <x-ui.button type="submit">Verifikasi Token</x-ui.button>
                            </div>
                        </form>
                    </dialog>
                </div>
            @endif
            @if($record['admission'] === 'authorized')
                <a class="cbt-button cbt-button-secondary mt-3"
                    href="{{ route('student.exam-sessions.completion', $record['id']) }}">Lihat Status Penyelesaian Sesi</a>
            @endif
        </x-ui.card>
    </div>
@endsection
