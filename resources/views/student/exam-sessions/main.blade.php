@extends('layouts.student')
@section('title', 'Ujian - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Ujian')
@section('content')
<div class="mx-auto max-w-6xl space-y-5" x-data="examAutosave" @exam-heartbeat="applyHeartbeat($event.detail)"
    @exam-heartbeat-denied="heartbeatDenied()" data-deadline-at="{{ $record['deadline_at'] }}"
    data-remaining="{{ $record['remaining_seconds'] }}" data-attempt="{{ $record['attempt_id'] }}"
    data-revision="{{ $record['revision'] }}" data-position="{{ $record['position'] }}"
    data-total="{{ $record['total'] }}" data-answered="{{ $record['answered'] }}"
    data-question-type="{{ $record['question']['type'] ?? '' }}"
    data-saved="{{ ($record['question']['answer'] ?? null) !== null ? '1' : '0' }}"
    data-endpoint="{{ route('student.exam-sessions.main.sync', [$record['session_id'], $record['position']]) }}"
    data-security-required="1" data-blocked="{{ $record['security']['blocked'] ? '1' : '0' }}"
    data-security-epoch="{{ $record['security']['epoch'] }}" data-violation-total="{{ $record['security']['total'] }}"
    data-violation-cycle="{{ $record['security']['cycle'] }}" data-tolerance="{{ $record['security']['tolerance'] }}"
    data-security-endpoint="{{ route('student.exam-sessions.main.security.report', $record['session_id']) }}"
    data-finish-endpoint="{{ route('student.exam-sessions.main.submit', $record['session_id']) }}"
    data-completion-url="{{ route('student.exam-sessions.completion', $record['session_id']) }}"
    data-submit-threshold="{{ $record['submit_threshold'] }}"
    data-navigation-mode="{{ $record['navigation_mode'] }}"
    data-fragment-url="{{ route('student.exam-sessions.main.fragment', $record['session_id']) }}"
    data-base-url="{{ route('student.exam-sessions.main', $record['session_id']) }}">
    <div x-data="examHeartbeat(@js(route('student.exam-sessions.heartbeat',$record['session_id'])), @js((int)$record['attempt_id']), @js(csrf_token()))">
        <p class="cbt-muted text-xs" role="status" x-text="notice"></p>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ $record['title'] }}</h1>
            <p class="cbt-muted text-sm">Ujian utama · {{ $record['duration_minutes'] }} menit</p>
        </div>
        <div class="rounded-xl border border-gray-200 p-3 dark:border-gray-700" role="timer">
            <p class="cbt-muted text-sm">Sisa waktu</p>
            <p class="text-2xl font-bold tabular-nums" x-text="display()">
                {{ sprintf('%02d:%02d', intdiv($record['remaining_seconds'], 60), $record['remaining_seconds'] % 60) }}</p>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-2" x-show="ready" x-cloak>
        <button type="button" class="cbt-button cbt-button-secondary" x-show="navigationMode === 'free'" :disabled="locked() || position <= 1" @click="go($event, position - 1)">Sebelumnya</button>
        <button type="button" class="cbt-button cbt-button-primary" :disabled="locked() || position >= total" @click="next()">Simpan &amp; Berikutnya</button>
        <button type="button" class="cbt-button cbt-button-secondary" x-show="submitThreshold >= 0" :disabled="!canFinish()" @click="openFinish()">Kumpulkan Ujian</button>
        <label class="cbt-muted text-sm">Zoom konten <input type="range" min="80" max="130" step="10" x-model.number="contentZoom"> <span x-text="contentZoom + '%'"></span></label>
        <label class="cbt-muted text-sm">Ukuran font <input type="range" min="90" max="150" step="10" x-model.number="fontSize"> <span x-text="fontSize + '%'"></span></label>
    </div>
    <dialog class="cbt-exam-dialog" x-ref="submitDialog" aria-labelledby="submit-dialog-title">
        <h2 id="submit-dialog-title" class="text-lg font-bold">Kumpulkan Ujian?</h2>
        <p class="mt-2 text-sm"><span x-text="answered"></span> dari <span x-text="total"></span> soal dijawab. <span x-text="total - answered"></span> belum dijawab.</p>
        <div class="mt-4 flex flex-wrap gap-2">
            <button type="button" class="cbt-button cbt-button-secondary" @click="$refs.submitDialog.close()" autofocus>Batal</button>
            <button type="button" class="cbt-button cbt-button-primary" :disabled="!canFinish()" @click="$refs.submitDialog.close(); finishExam(false)">Ya, Kumpulkan</button>
        </div>
    </dialog>
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-500/50 p-4 text-sm text-red-600 dark:text-red-400">
            @foreach($errors->all() as $message)
            <p>{{ $message }}</p>@endforeach
        </div>
    @endif
    <div x-show="remaining===0" role="status" class="rounded-xl border border-amber-500/50 p-4 text-sm">Waktu ujian
        telah berakhir. Jawaban yang sudah tersimpan tetap tercatat. Hubungi pengawas.</div>
    <a x-show="fatal || finishUncertain" class="cbt-button cbt-button-secondary" href="{{ route('student.exam-sessions.main',$record['session_id']) }}">Periksa Akses dari Server</a>
        <div x-show="ready" style="display:none" class="rounded-xl border border-gray-200 p-3 text-sm dark:border-gray-700">
        <p role="status" aria-live="polite" x-text="message"></p>
        <p x-show="offline" class="text-amber-600 dark:text-amber-400">Koneksi terputus. Waktu tetap berjalan.</p>
        <button type="button" x-show="(pending() || destination !== null) && !busy && !fatal && remaining>0" @click="retryNow()"
            class="cbt-button cbt-button-secondary mt-2" x-text="destination === null ? 'Coba Simpan Lagi' : 'Coba Buka Soal Lagi'">Coba Simpan Lagi</button>
        <a x-show="fatal" class="cbt-button cbt-button-secondary mt-2"
            href="{{ route('student.exam-sessions.main', $record['session_id']) }}">Muat Ulang dari Server</a>
    </div>
    @if(!$record['expired'])
        <x-ui.card title="Pengawasan Ujian">
            <p class="text-sm">Laporan tercatat: <span x-text="violationTotal">{{ $record['security']['total'] }}</span></p>
            <p class="cbt-muted text-sm">Laporan pada putaran ini: <span
                    x-text="violationCycle">{{ $record['security']['cycle'] }}</span> · Toleransi: <span
                    x-text="tolerance">{{ $record['security']['tolerance'] }}</span></p>
            <p class="mt-2 text-sm" role="status" aria-live="polite" x-text="securityMessage">
                {{ $record['security']['blocked'] ? 'Akses ujian diblokir. Hubungi pengawas.' : 'Masuk fullscreen untuk melanjutkan.' }}
            </p>
            <button type="button" class="cbt-button cbt-button-primary mt-3"
                x-show="securityRequired && !securityBlocked && !securityError && !securityFullscreen && remaining>0"
                style="display:none" @click="enterFullscreen()">Masuk Fullscreen</button>
            <p x-show="securityBlocked" class="mt-2 text-sm text-red-600" @if(!$record['security']['blocked'])
            style="display:none" @endif>Jawaban tersimpan tetap tercatat. Waktu ujian tetap berjalan. Minta bantuan
                pengawas.</p>
            <a class="cbt-button cbt-button-secondary mt-3" x-show="securityBlocked || securityError || fatal"
                @if(!$record['security']['blocked']) style="display:none" @endif
                href="{{ route('student.exam-sessions.main', $record['session_id']) }}">Muat Ulang dari Server</a>
        </x-ui.card>
    @endif
    @if(!$record['expired'] && !$record['security']['blocked'])
    <div x-show="remaining>0 && !securityLocked()" style="display:none"
        class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_16rem]">
        <div class="space-y-4 min-w-0 overflow-x-auto">
            <div x-ref="questionContent" tabindex="-1" class="cbt-question-content" :style="{ zoom: contentZoom / 100, fontSize: fontSize + '%' }">
                @include('student.exam-sessions.main-question')
            </div>
            <p class="cbt-muted text-xs" x-show="ready" style="display:none">Tunggu konfirmasi penyimpanan sebelum
                menutup halaman.</p>
            <p class="cbt-muted text-xs" x-show="!ready">Simpan jawaban sebelum berpindah soal atau memuat ulang
                halaman.</p>
        </div>
        <x-ui.card title="Nomor Soal">
            <p class="cbt-muted mb-3 text-sm"><span x-text="answered">{{ $record['answered'] }}</span> /
                {{ $record['total'] }} dijawab</p>
            <div class="grid grid-cols-5 gap-2">
                @foreach($record['navigation'] as $n)
                @php($classes = 'rounded-lg border p-2 text-center text-sm font-medium border-gray-300 dark:border-gray-700 data-[answered=1]:border-emerald-500 data-[answered=1]:bg-emerald-500/10 data-[flagged=1]:border-amber-500 data-[flagged=1]:bg-amber-300/50 ')
                @php($label = 'Soal ' . $n['position'] . ($n['answered'] ? ', terjawab' : '') . ($n['flagged'] ? ', ragu-ragu' : ''))
                @if($record['navigation_mode'] === 'free')
                    <a class="{{ $classes }}" data-question-position="{{ $n['position'] }}" :class="{ 'ring-2 ring-indigo-500/40': position === {{ $n['position'] }} }" :aria-current="position === {{ $n['position'] }} ? 'step' : null"
                        data-answered="{{ $n['answered'] ? '1' : '0' }}" data-flagged="{{ $n['flagged'] ? '1' : '0' }}"
                        aria-label="{{ $label }}" @if($n['position'] === $record['position']) aria-current="step" @endif
                        @click="go($event,{{ $n['position'] }})"
                        href="{{ route('student.exam-sessions.main', [$record['session_id'], $n['position']]) }}">
                        {{ $n['position'] }} <span data-flag-label class="text-amber-600 dark:text-amber-400"
                            @if(!$n['flagged']) hidden @endif>?</span>
                    </a>
                @else
                    <span class="{{ $classes }}" data-question-position="{{ $n['position'] }}" :class="{ 'ring-2 ring-indigo-500/40': position === {{ $n['position'] }} }" :aria-current="position === {{ $n['position'] }} ? 'step' : null"
                        data-answered="{{ $n['answered'] ? '1' : '0' }}" data-flagged="{{ $n['flagged'] ? '1' : '0' }}"
                        aria-label="{{ $label }}" @if($n['position'] === $record['position']) aria-current="step" @endif>
                        {{ $n['position'] }} <span data-flag-label class="text-amber-600 dark:text-amber-400"
                            @if(!$n['flagged']) hidden @endif>?</span>
                    </span>
                @endif
                @endforeach
            </div>
            <p class="cbt-muted mt-3 text-xs">Hijau: terjawab · ?: ragu-ragu</p>
            <p class="cbt-muted mt-1 text-xs">
                {{ $record['navigation_mode'] === 'free' ? 'Navigasi bebas.' : 'Navigasi berurutan tanpa kembali.' }}</p>
        </x-ui.card>
    </div>
    @endif
    <x-ui.card title="Pengumpulan Ujian">
        <input type="hidden" x-ref="finishCsrf" value="{{ csrf_token() }}">
        @if($record['submit_threshold'] < 0)
            <p class="text-sm">Ujian dikumpulkan otomatis ketika waktu habis.</p>
        @else
            <p class="text-sm">Pastikan semua jawaban yang ingin dikumpulkan sudah tersimpan. Setelah dikumpulkan, jawaban
                tidak dapat diubah.</p>
            <p class="cbt-muted mt-2 text-xs" x-show="remaining>submitThreshold">Pengumpulan manual tersedia setelah waktu
                minimum terpenuhi.</p>
            <p class="cbt-muted mt-2 text-xs" x-show="pending() && remaining>0">Tunggu konfirmasi penyimpanan jawaban
                sebelum mengumpulkan.</p>
        @endif
        <p class="mt-2 text-sm" role="status" aria-live="polite" x-text="finishMessage"></p>
        <a class="cbt-button cbt-button-secondary mt-3"
            href="{{ route('student.exam-sessions.completion', $record['session_id']) }}"
            x-show="remaining===0 || finishUncertain || securityBlocked" @if(!$record['expired'] && !$record['security']['blocked']) style="display:none" @endif>Periksa Penyelesaian Sesi</a>
    </x-ui.card>
    <noscript>
        <p class="cbt-muted text-sm">JavaScript harus aktif untuk mode fullscreen dan pengawasan ujian. Hubungi
            pengawas.</p>
    </noscript>
</div>
@endsection
