@extends('layouts.student')
@section('title','Latihan Ujian - '.auth()->user()->school->displayAppName())
@section('page-title','Latihan Ujian')
@section('content')
<div class="mx-auto max-w-4xl space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold">Latihan Ujian</h1><p class="cbt-muted text-sm">{{ $record['title'] }}</p></div>
        <a class="cbt-button cbt-button-secondary" href="{{ route('student.exam-sessions.show',$record['session_id']) }}">Informasi Sesi</a>
    </div>
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-500/50 p-4 text-sm text-red-600 dark:text-red-400">
            @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
        </div>
    @endif
    @if($record['status']==='prepared')
        <x-ui.card title="Mulai Latihan">
            <p class="mb-4 text-sm">Latihan berlangsung {{ $record['duration_minutes'] }} menit. Simpan jawaban sebelum waktu habis. Jawaban latihan tidak memengaruhi nilai ujian.</p>
            <form method="POST" action="{{ route('student.exam-sessions.practice.start',$record['session_id']) }}" class="space-y-3">
                @csrf
                <input type="hidden" name="attempt_id" value="{{ $record['attempt_id'] }}">
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required> Saya siap memulai latihan.</label>
                <x-ui.button type="submit">Mulai Latihan</x-ui.button>
            </form>
        </x-ui.card>
    @elseif($record['status']==='practice_completed')
        <x-ui.card title="Latihan selesai">
            <x-ui.badge variant="success">Latihan selesai</x-ui.badge>
            <p class="mt-3 text-sm">{{ $record['finish_reason']==='timeout'?'Waktu latihan telah berakhir.':'Latihan telah dikumpulkan.' }} Jawaban latihan tidak masuk nilai ujian.</p>
           <p class="cbt-muted mt-2 text-sm">Durasi ujian utama: {{ $record['main_minutes'] }} menit.</p>
    <form method="POST" action="{{ route('student.exam-sessions.main.start',$record['session_id']) }}" class="mt-4 space-y-3">
        @csrf
        <input type="hidden" name="attempt_id" value="{{ $record['attempt_id'] }}">
        <label class="flex items-start gap-2 text-sm">
            <input type="checkbox" name="confirm" value="1" required>
            Saya siap memulai ujian utama. Waktu akan berjalan setelah ujian dimulai.
        </label>
        <button type="submit" class="cbt-button cbt-button-primary">Mulai Ujian Utama</button>
    </form>
        </x-ui.card>
    @else
        <div class="space-y-5" x-data="{
            initial: {{ (int)$record['remaining_seconds'] }}, remaining: {{ (int)$record['remaining_seconds'] }},
            anchor: 0, timer: null, busy: false,
            init() {
                this.anchor = performance.now();
                if (this.initial === 0) return;
                this.timer = setInterval(() => {
                    this.remaining = Math.max(0, Math.ceil(this.initial - (performance.now() - this.anchor) / 1000));
                    if (this.remaining === 0) {
                        clearInterval(this.timer);
                        if (this.$refs.finishDialog.open) this.$refs.finishDialog.close();
                        if (!this.busy && navigator.onLine) this.$refs.finish.requestSubmit();
                    }
                }, 250);
            },
            destroy() { if (this.timer !== null) clearInterval(this.timer); },
            display() { return String(Math.floor(this.remaining / 60)).padStart(2,'0') + ':' + String(this.remaining % 60).padStart(2,'0'); }
        }">
            <x-ui.card>
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div><p class="cbt-muted text-sm">Sisa waktu latihan</p>
                        <p class="text-3xl font-bold tabular-nums" x-text="display()">{{ sprintf('%02d:%02d',intdiv($record['remaining_seconds'],60),$record['remaining_seconds']%60) }}</p>
                    </div>
                    <p class="cbt-muted text-sm">Durasi ujian utama {{ $record['main_minutes'] }} menit tetap terpisah.</p>
                </div>
                <p x-show="remaining===0" class="mt-3 text-sm" role="status">Waktu habis. Selesaikan latihan atau muat ulang halaman jika koneksi terputus.</p>
            </x-ui.card>
            @if(!$record['expired'])
            <div x-data="examHeartbeat(@js(route('student.exam-sessions.heartbeat',$record['session_id'])), @js((int)$record['attempt_id']), @js(csrf_token()))">
                    <p class="cbt-muted text-xs" role="status" x-text="notice"></p>
                </div>
                <p class="cbt-muted text-sm">Simpan jawaban setiap soal. Perubahan yang belum disimpan tidak akan dipulihkan setelah refresh.</p>
                <div class="space-y-5" x-show="remaining>0">
                    @foreach($record['questions'] as $q)
                        <x-ui.card title="Soal {{ $loop->iteration }} — {{ $q['type_label'] }}">
                            @if($q['stimulus_html']!==null)
                                <div class="cbt-rich-content mb-4 rounded-lg border border-gray-200 p-3 dark:border-gray-700">{!! $q['stimulus_html'] !!}</div>
                            @endif
                            <div class="cbt-rich-content mb-4 break-words">{!! $q['prompt_html'] !!}</div>
                            <form method="POST" action="{{ route('student.exam-sessions.practice.answer',[$record['session_id'],$q['id']]) }}" class="space-y-3" @submit="busy=true">
                                @csrf
                                <input type="hidden" name="attempt_id" value="{{ $record['attempt_id'] }}">
                                <input type="hidden" name="revision" value="{{ $record['revision'] }}">
                                @if(in_array($q['type'],['single_choice','multiple_choice'],true))
                                    <p class="cbt-muted text-sm">{{ $q['type']==='single_choice'?'Pilih satu jawaban.':'Pilih satu atau lebih jawaban.' }}</p>
                                    @foreach($q['items'] as $o)
                                        <label class="flex items-start gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                                            <input class="mt-1" type="{{ $q['type']==='single_choice'?'radio':'checkbox' }}" name="{{ $q['type']==='single_choice'?'answer':'answer[]' }}" value="{{ $o['key'] }}" @checked(in_array($o['key'],(array)$q['answer'],true))>
                                            <span class="cbt-rich-content min-w-0 break-words">{!! $o['html'] !!}</span>
                                        </label>
                                    @endforeach
                                    @if($q['type']==='single_choice')
                                        <label class="flex items-center gap-3 text-sm"><input type="radio" name="answer" value="" @checked($q['answer']===null)> Kosongkan jawaban</label>
                                    @endif
                                @elseif(in_array($q['type'],['categorical','matching'],true))
                                    <p class="cbt-muted text-sm">{{ $q['type']==='matching'?'Pasangkan setiap item dengan target yang berbeda.':'Pilih kategori setiap item. Kategori boleh digunakan kembali.' }}</p>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        @foreach($q['targets'] as $target)
                                            <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700"><span class="cbt-muted text-xs">Target {{ $loop->iteration }}</span><div class="cbt-rich-content">{!! $target['html'] !!}</div></div>
                                        @endforeach
                                    </div>
                                    @foreach($q['items'] as $o)
                                        <div class="space-y-2 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                                            <label class="cbt-rich-content block" for="practice-{{ $q['id'] }}-{{ $o['key'] }}">{!! $o['html'] !!}</label>
                                            <select class="cbt-input" id="practice-{{ $q['id'] }}-{{ $o['key'] }}" name="answer[{{ $o['key'] }}]">
                                                <option value="">Belum dipilih</option>
                                                @foreach($q['targets'] as $target)
                                                    <option value="{{ $target['key'] }}" @selected(($q['answer'][$o['key']]??null)===$target['key'])>Target {{ $loop->iteration }} — {{ $target['text'] }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endforeach
                                @else
                                    <label class="cbt-field-label" for="practice-text-{{ $q['id'] }}">{{ $q['type']==='short_answer'?'Tulis jawaban singkat.':'Tulis jawaban uraian.' }}</label>
                                    <textarea class="cbt-input" id="practice-text-{{ $q['id'] }}" name="answer" rows="{{ $q['type']==='short_answer'?3:8 }}" maxlength="{{ $q['type']==='short_answer'?1000:20000 }}">{{ $q['answer'] }}</textarea>
                                @endif
                                <button type="submit" class="cbt-button cbt-button-primary" :disabled="busy || remaining===0">Simpan Jawaban</button>
                                @if($q['answer']!==null)<p class="cbt-muted text-xs">Jawaban tersimpan.</p>@endif
                            </form>
                        </x-ui.card>
                    @endforeach
                </div>
            @endif
            <x-ui.card title="Selesaikan Latihan">
                <p class="mb-3 text-sm">Pastikan jawaban yang ingin disimpan sudah dikirim. Latihan yang selesai tidak dapat dibuka kembali.</p>
                <form method="POST" action="{{ route('student.exam-sessions.practice.finish',$record['session_id']) }}" x-ref="finish" @submit="if (busy) $event.preventDefault(); else busy = true">
                    @csrf
                    <input type="hidden" name="attempt_id" value="{{ $record['attempt_id'] }}">
                    <input type="hidden" name="revision" value="{{ $record['revision'] }}">
                    <input type="hidden" name="confirm" value="1">
                    <button type="button" class="cbt-button cbt-button-primary" :disabled="busy" @click="$refs.finishDialog.showModal()">Selesaikan Latihan</button>
                    <dialog class="cbt-exam-dialog" x-ref="finishDialog" aria-labelledby="practice-finish-title">
                        <h2 id="practice-finish-title" class="text-lg font-bold">Selesaikan Latihan?</h2>
                        <p class="mt-2 text-sm">Jawaban yang sudah disimpan akan dikumpulkan. Latihan tidak dapat dibuka kembali.</p>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <button type="button" class="cbt-button cbt-button-secondary" @click="$refs.finishDialog.close()" autofocus>Batal</button>
                            <button type="submit" class="cbt-button cbt-button-primary" :disabled="busy" @click="$refs.finishDialog.close()">Ya, Selesaikan</button>
                        </div>
                    </dialog>
                </form>
                <noscript><p class="cbt-muted mt-2 text-sm">JavaScript tidak aktif. Muat ulang halaman untuk melihat sisa waktu terbaru. Batas waktu tetap diperiksa server.</p></noscript>
            </x-ui.card>
        </div>
    @endif
</div>
@endsection
