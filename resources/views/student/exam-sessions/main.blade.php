@extends('layouts.student')
@section('title','Ujian - '.auth()->user()->school->displayAppName())
@section('page-title','Ujian')
@section('content')
<div class="mx-auto max-w-6xl space-y-5" x-data="{
    initial: {{ (int)$record['remaining_seconds'] }}, remaining: {{ (int)$record['remaining_seconds'] }}, anchor: 0, timer: null,
    init() {
        this.anchor=performance.now();
        if (this.remaining===0) return;
        this.timer=setInterval(()=>{
            this.remaining=Math.max(0,Math.ceil(this.initial-(performance.now()-this.anchor)/1000));
            if(this.remaining===0) clearInterval(this.timer);
        },250);
    },
    destroy(){ if(this.timer!==null) clearInterval(this.timer); },
    display(){ return String(Math.floor(this.remaining/60)).padStart(2,'0')+':'+String(this.remaining%60).padStart(2,'0'); }
}">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold">{{ $record['title'] }}</h1><p class="cbt-muted text-sm">Ujian utama · {{ $record['duration_minutes'] }} menit</p></div>
        <div class="rounded-xl border border-gray-200 p-3 dark:border-gray-700" role="timer"><p class="cbt-muted text-sm">Sisa waktu</p>
            <p class="text-2xl font-bold tabular-nums" x-text="display()">{{ sprintf('%02d:%02d',intdiv($record['remaining_seconds'],60),$record['remaining_seconds']%60) }}</p></div>
    </div>
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-500/50 p-4 text-sm text-red-600 dark:text-red-400">
            @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
        </div>
    @endif
    <div x-show="remaining===0" role="status" class="rounded-xl border border-amber-500/50 p-4 text-sm">Waktu ujian telah berakhir. Jawaban yang sudah tersimpan tetap tercatat. Hubungi pengawas.</div>
    @if(!$record['expired'])
        <div x-show="remaining>0" class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_16rem]">
            <div class="space-y-4 min-w-0">
                @php($q=$record['question'])
                <x-ui.card title="Soal {{ $record['position'] }} — {{ $q['type_label'] }}">
            @if($q['stimulus_html']!==null)
                <div class="cbt-rich-content mb-4 rounded-lg border border-gray-200 p-3 dark:border-gray-700">{!! $q['stimulus_html'] !!}</div>
            @endif
            <div class="cbt-rich-content mb-4 break-words">{!! $q['prompt_html'] !!}</div>
            <form method="POST" action="{{ route('student.exam-sessions.main.answer',[$record['session_id'],$record['position']]) }}" class="space-y-3">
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
                            <label class="cbt-rich-content block" for="main-{{ $q['id'] }}-{{ $o['key'] }}">{!! $o['html'] !!}</label>
                            <select class="cbt-input" id="main-{{ $q['id'] }}-{{ $o['key'] }}" name="answer[{{ $o['key'] }}]">
                                <option value="">Belum dipilih</option>
                                @foreach($q['targets'] as $target)
                                    <option value="{{ $target['key'] }}" @selected(($q['answer'][$o['key']]??null)===$target['key'])>Target {{ $loop->iteration }} — {{ $target['text'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                @else
                    <label class="cbt-field-label" for="main-text-{{ $q['id'] }}">{{ $q['type']==='short_answer'?'Tulis jawaban singkat.':'Tulis jawaban uraian.' }}</label>
                    <textarea class="cbt-input" id="main-text-{{ $q['id'] }}" name="answer" rows="{{ $q['type']==='short_answer'?3:8 }}" maxlength="{{ $q['type']==='short_answer'?1000:20000 }}">{{ $q['answer'] }}</textarea>
                @endif
                <div class="flex flex-wrap gap-2">
                    <button name="action" value="save" type="submit" class="cbt-button cbt-button-secondary" :disabled="remaining===0">Simpan Jawaban</button>
                    @if($record['position']<$record['total'])
                        <button name="action" value="next" type="submit" class="cbt-button cbt-button-primary" :disabled="remaining===0">Simpan &amp; Berikutnya</button>
                    @endif
                </div>
                @if($q['answer']!==null)<p class="cbt-muted text-xs">Jawaban tersimpan.</p>@endif
            </form>
                </x-ui.card>
                @if($record['navigation_mode']==='free' && $record['position']>1)
                    <a class="cbt-button cbt-button-secondary" href="{{ route('student.exam-sessions.main',[$record['session_id'],$record['position']-1]) }}">Sebelumnya</a>
                @endif
                <p class="cbt-muted text-xs">Simpan jawaban sebelum berpindah soal atau memuat ulang halaman.</p>
            </div>
            <x-ui.card title="Nomor Soal">
                <p class="cbt-muted mb-3 text-sm">{{ $record['answered'] }} / {{ $record['total'] }} dijawab</p>
                <div class="grid grid-cols-5 gap-2">
                    @foreach($record['navigation'] as $n)
                        @php($classes='rounded-lg border p-2 text-center text-sm font-medium '.($n['position']===$record['position']?'border-indigo-500 ring-2 ring-indigo-500/30':($n['answered']?'border-emerald-500 bg-emerald-500/10':'border-gray-300 dark:border-gray-700')))
                        @if($record['navigation_mode']==='free')
                            <a class="{{ $classes }}" aria-label="Soal {{ $n['position'] }}{{ $n['answered']?', terjawab':'' }}" @if($n['position']===$record['position']) aria-current="step" @endif href="{{ route('student.exam-sessions.main',[$record['session_id'],$n['position']]) }}">{{ $n['position'] }}</a>
                        @else
                            <span class="{{ $classes }}" @if($n['position']===$record['position']) aria-current="step" @endif>{{ $n['position'] }}</span>
                        @endif
                    @endforeach
                </div>
                <p class="cbt-muted mt-3 text-xs">{{ $record['navigation_mode']==='free'?'Navigasi bebas.':'Navigasi berurutan tanpa kembali.' }}</p>
            </x-ui.card>
        </div>
    @endif
    <noscript><p class="cbt-muted text-sm">JavaScript tidak aktif. Muat ulang halaman untuk melihat sisa waktu. Server tetap memeriksa batas waktu.</p></noscript>
</div>
@endsection