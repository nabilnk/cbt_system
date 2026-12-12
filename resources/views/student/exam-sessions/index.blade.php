@extends('layouts.student')
@section('title', 'Ujian Saya - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Ujian Saya')
@section('content')
@php
    $student = auth()->user();
    $pending = $records->getCollection()->flatMap(fn ($row) => $row['results'])
        ->filter(fn ($result) => $result['enabled'] && !in_array($result['id'], $available, true))->pluck('id')->values()->all();
@endphp
<div class="mx-auto max-w-4xl space-y-5" x-data="studentExamPortal(@js($available), @js($pending), @js($records->url($records->currentPage())))">
    <x-ui.card>
        <h1 class="text-2xl font-bold">{{ $student->name }}</h1>
        <p class="cbt-muted text-sm">{{ $student->nisn ? 'NISN '.$student->nisn : 'Nomor peserta '.$student->participant_number }}</p>
    </x-ui.card>

    <x-ui.card title="Sesi Ujian">
        <div class="space-y-3">
            @forelse($records as $record)
                <article class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="font-semibold">{{ $record['name'] }}</h3>
                            <p class="cbt-muted text-xs">{{ $record['code'] }}</p>
                            <p class="cbt-muted text-sm">{{ $record['starts_at'] }} – {{ $record['ends_at'] }} ({{ $record['timezone'] }})</p>
                            @switch($record['category'])
                                @case('upcoming') <p class="text-sm">Belum dibuka</p> @break
                                @case('ended') <p class="text-sm">Ujian berakhir</p> @break
                                @case('finishing') <p class="text-sm">Waktu habis. Menunggu penyelesaian ujian.</p> @break
                                @case('blocked') <p class="text-sm text-red-600 dark:text-red-400">Akses terblokir. Hubungi pengawas ujian.</p> @break
                                @case('completed') <p class="text-sm">Selesai</p> @break
                            @endswitch
                        </div>
                        @if(in_array($record['category'], ['open','active'], true))
                            @if($record['admission'] === 'other_browser')
                                <a class="cbt-button cbt-button-secondary" href="{{ route('student.exam-sessions.recovery', $record['id']) }}">Ajukan Pemulihan Akses</a>
                            @elseif($record['admission'] === 'authorized')
                                <a class="cbt-button cbt-button-primary" href="{{ route('student.exam-sessions.'.$record['resume'], $record['id']) }}">Lanjutkan Ujian</a>
                            @elseif($record['category'] === 'open')
                                <button type="button" class="cbt-button cbt-button-primary" @click="openToken(@js(route('student.exam-sessions.admit', $record['id'])))">Mulai Mengerjakan</button>
                            @endif
                        @endif
                    </div>
                    @foreach($record['results'] as $result)
                        <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-gray-200 pt-3 dark:border-gray-700">
                            <span class="text-sm font-medium">{{ $result['title'] }}</span>
                            <span class="cbt-muted text-sm" x-show="!available.includes({{ $result['id'] }})">Hasil ujian belum tersedia</span>
                            <button type="button" class="cbt-button cbt-button-secondary" x-cloak x-show="available.includes({{ $result['id'] }})"
                                @click="openResult(@js(route('results.student.show', $result['id'])), {{ $result['id'] }})">Lihat Hasil</button>
                        </div>
                    @endforeach
                </article>
            @empty
                <p class="cbt-muted text-sm">Belum ada jadwal ujian.</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $records->links() }}</div>
    </x-ui.card>

    <x-ui.overlay-dialog title="Masukkan Token Ujian" label-id="dashboard-token-title" close-disabled="tokenBusy" x-ref="tokenDialog"
        @cancel="if (tokenBusy) $event.preventDefault()" @close="$refs.tokenInput.value = ''">
        <form class="space-y-4" method="POST" :action="tokenAction" @submit.prevent="admit($event)" autocomplete="off">
            @csrf
            <label class="cbt-field-label" for="dashboard-token">Token ujian</label>
            <input id="dashboard-token" x-ref="tokenInput" name="token" class="cbt-input" type="password" minlength="12"
                maxlength="12" pattern="[0-9A-Fa-f]{12}" autocomplete="off" spellcheck="false" required>
            <p x-show="tokenError" x-text="tokenError" role="alert" class="text-sm text-red-600 dark:text-red-400"></p>
            <button type="submit" class="cbt-button cbt-button-primary" :disabled="tokenBusy">Verifikasi Token</button>
        </form>
    </x-ui.overlay-dialog>

    <x-ui.overlay-dialog title="Hasil Ujian" label-id="dashboard-result-title" x-ref="resultDialog" @close="closeResult()">
        <p role="status" class="text-sm" x-show="resultLoading">Memuat hasil ujian…</p>
        <p role="alert" class="text-sm" x-show="resultError" x-text="resultError"></p>
        <div x-show="result">
            <p class="cbt-muted text-sm">Nilai ujian</p>
            <p class="text-4xl font-bold tabular-nums" x-text="result?.score"></p>
        </div>
    </x-ui.overlay-dialog>
</div>
@endsection
