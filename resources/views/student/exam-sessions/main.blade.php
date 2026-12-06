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
        <button type="button" x-show="pending() && !busy && !fatal && remaining>0" @click="retryNow()"
            class="cbt-button cbt-button-secondary mt-2">Coba Simpan Lagi</button>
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
        <div class="space-y-4 min-w-0">
            @php($q = $record['question'])
            <x-ui.card title="Soal {{ $record['position'] }} — {{ $q['type_label'] }}">
                @if($q['stimulus_html'] !== null)
                    <div class="cbt-rich-content mb-4 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                        {!! $q['stimulus_html'] !!}</div>
                @endif
                <div class="cbt-rich-content mb-4 break-words">{!! $q['prompt_html'] !!}</div>
                <form method="POST"
                    action="{{ route('student.exam-sessions.main.answer', [$record['session_id'], $record['position']]) }}"
                    class="space-y-3" x-ref="answerForm" @submit="submit($event)" @input="changed()">
                    @csrf
                    <input type="hidden" name="attempt_id" value="{{ $record['attempt_id'] }}">
                    <input type="hidden" name="revision" value="{{ $record['revision'] }}" :value="revision">
                    <fieldset class="space-y-3" :disabled="locked()">
                        @if(in_array($q['type'], ['single_choice', 'multiple_choice'], true))
                            <p class="cbt-muted text-sm">
                                {{ $q['type'] === 'single_choice' ? 'Pilih satu jawaban.' : 'Pilih satu atau lebih jawaban.' }}
                            </p>
                            @foreach($q['items'] as $o)
                                <label
                                    class="flex items-start gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                                    <input class="mt-1" type="{{ $q['type'] === 'single_choice' ? 'radio' : 'checkbox' }}"
                                        name="{{ $q['type'] === 'single_choice' ? 'answer' : 'answer[]' }}" value="{{ $o['key'] }}"
                                        @checked(in_array($o['key'], (array) $q['answer'], true))>
                                    <span class="cbt-rich-content min-w-0 break-words">{!! $o['html'] !!}</span>
                                </label>
                            @endforeach
                            @if($q['type'] === 'single_choice')
                                <label class="flex items-center gap-3 text-sm"><input type="radio" name="answer" value=""
                                        @checked($q['answer'] === null)> Kosongkan jawaban</label>
                            @endif
                        @elseif(in_array($q['type'], ['categorical', 'matching'], true))
                            <p class="cbt-muted text-sm">
                                {{ $q['type'] === 'matching' ? 'Pasangkan setiap item dengan target yang berbeda.' : 'Pilih kategori setiap item. Kategori boleh digunakan kembali.' }}
                            </p>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach($q['targets'] as $target)
                                    <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700"><span
                                            class="cbt-muted text-xs">Target {{ $loop->iteration }}</span>
                                        <div class="cbt-rich-content">{!! $target['html'] !!}</div>
                                    </div>
                                @endforeach
                            </div>
                            @foreach($q['items'] as $o)
                                <div class="space-y-2 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                                    <label class="cbt-rich-content block"
                                        for="main-{{ $q['id'] }}-{{ $o['key'] }}">{!! $o['html'] !!}</label>
                                    <select class="cbt-input" id="main-{{ $q['id'] }}-{{ $o['key'] }}"
                                        name="answer[{{ $o['key'] }}]">
                                        <option value="">Belum dipilih</option>
                                        @foreach($q['targets'] as $target)
                                            <option value="{{ $target['key'] }}"
                                                @selected(($q['answer'][$o['key']] ?? null) === $target['key'])>Target
                                                {{ $loop->iteration }} — {{ $target['text'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endforeach
                        @else
                            <label class="cbt-field-label"
                                for="main-text-{{ $q['id'] }}">{{ $q['type'] === 'short_answer' ? 'Tulis jawaban singkat.' : 'Tulis jawaban uraian.' }}</label>
                            <textarea class="cbt-input" id="main-text-{{ $q['id'] }}" name="answer"
                                rows="{{ $q['type'] === 'short_answer' ? 3 : 8 }}"
                                maxlength="{{ $q['type'] === 'short_answer' ? 1000 : 20000 }}">{{ $q['answer'] }}</textarea>
                        @endif
                        <label x-show="ready" style="display:none" class="flex items-center gap-2 text-sm">
                            <input type="checkbox" x-ref="flag" @checked($q['flagged'])> Tandai ragu-ragu
                        </label>
                    </fieldset>
                    <div class="flex flex-wrap gap-2">
                        <button name="action" value="save" type="submit" class="cbt-button cbt-button-secondary"
                            :disabled="locked()">Simpan Jawaban</button>
                        @if($record['position'] < $record['total'])
                            <button name="action" value="next" type="submit" class="cbt-button cbt-button-primary"
                                :disabled="locked()">Simpan &amp; Berikutnya</button>
                        @endif
                    </div>
                    @if($q['answer'] !== null)
                    <p x-show="!ready" class="cbt-muted text-xs">Jawaban tersimpan.</p>@endif
                </form>
            </x-ui.card>
            @if($record['navigation_mode'] === 'free' && $record['position'] > 1)
                <a class="cbt-button cbt-button-secondary" @click="go($event,{{ $record['position'] - 1 }})"
                    href="{{ route('student.exam-sessions.main', [$record['session_id'], $record['position'] - 1]) }}">Sebelumnya</a>
            @endif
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
                @php($classes = 'rounded-lg border p-2 text-center text-sm font-medium border-gray-300 dark:border-gray-700 data-[answered=1]:border-emerald-500 data-[answered=1]:bg-emerald-500/10 data-[flagged=1]:border-amber-500 ' . ($n['position'] === $record['position'] ? 'ring-2 ring-indigo-500/40' : ''))
                @php($label = 'Soal ' . $n['position'] . ($n['answered'] ? ', terjawab' : '') . ($n['flagged'] ? ', ragu-ragu' : ''))
                @if($record['navigation_mode'] === 'free')
                    <a class="{{ $classes }}" data-question-position="{{ $n['position'] }}"
                        data-answered="{{ $n['answered'] ? '1' : '0' }}" data-flagged="{{ $n['flagged'] ? '1' : '0' }}"
                        aria-label="{{ $label }}" @if($n['position'] === $record['position']) aria-current="step" @endif
                        @click="go($event,{{ $n['position'] }})"
                        href="{{ route('student.exam-sessions.main', [$record['session_id'], $n['position']]) }}">
                        {{ $n['position'] }} <span data-flag-label class="text-amber-600 dark:text-amber-400"
                            @if(!$n['flagged']) hidden @endif>?</span>
                    </a>
                @else
                    <span class="{{ $classes }}" data-question-position="{{ $n['position'] }}"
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
            <button type="button" style="display:none" x-show="remaining>0 && !securityBlocked" :disabled="!canFinish()"
                @click="finishExam(false)" class="cbt-button cbt-button-primary mt-3">Kumpulkan Ujian</button>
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