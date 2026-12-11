@extends('layouts.staff')
@section('title','Detail Koreksi - '.auth()->user()->school->displayAppName())
@section('page-title','Detail Koreksi')
@section('content')
<div class="space-y-5">
    <a href="{{ route($prefix.'index') }}" class="cbt-button">Kembali ke Daftar</a>
    <x-ui.card title="Informasi peserta">
        <h1 class="text-xl font-bold">{{ $record->student_name }}</h1>
        <p class="cbt-muted text-sm">{{ $record->nisn ?? $record->participant_number ?? '—' }} · {{ $record->class_grade }} {{ $record->class_name ?? 'Independen' }}</p>
        <p>{{ $record->exam_title }} · {{ $record->session_name }}</p>
        <p class="cbt-muted text-sm">{{ $record->graded_count }}/{{ $record->essay_count }} uraian dikoreksi</p>
    </x-ui.card>
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-500/50 p-4 text-sm text-red-600 dark:text-red-400">
            @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
            <p>Periksa kembali isian pada soal yang akan disimpan.</p>
        </div>
    @endif
    @foreach($rows as $row)
        <x-ui.card title="Soal {{ $row['position'] }} — Uraian">
            <div class="space-y-4">
                @if($row['stimulus_html'] !== null)
                    <div class="cbt-rich-content rounded-lg border p-3" style="border-color:var(--cbt-border)">{!! $row['stimulus_html'] !!}</div>
                @endif
                <div class="cbt-rich-content break-words">{!! $row['prompt_html'] !!}</div>
                <div>
                    <h3 class="mb-2 font-semibold">Jawaban peserta</h3>
                    <div class="rounded-lg border p-3 whitespace-pre-wrap break-words" style="border-color:var(--cbt-border)">{{ $row['answer'] ?? 'Tidak dijawab' }}</div>
                </div>
                @if($row['guidance'])
                    <div><h3 class="font-semibold">Pedoman koreksi</h3><p class="whitespace-pre-wrap break-words">{{ $row['guidance'] }}</p></div>
                @endif
                <form method="POST" action="{{ route($prefix.'store',[$record->id,$row['version_id']]) }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $row['revision'] }}">
                    <h3 class="font-semibold">Rubrik penilaian</h3>
                    @if($row['revision'] > 0)
                        <p class="text-sm text-green-600 dark:text-green-400">Sudah dikoreksi · Revisi {{ $row['revision'] }}</p>
                    @else
                        <p class="text-sm text-amber-600 dark:text-amber-400">Belum dikoreksi</p>
                    @endif
                    @foreach($row['criteria'] as $criterion)
                        @php($fieldId = 'points-'.$row['version_id'].'-'.$criterion['key'])
                        <div class="grid gap-2 rounded-lg border p-3 sm:grid-cols-[minmax(0,1fr)_9rem]" style="border-color:var(--cbt-border)">
                            <label for="{{ $fieldId }}" class="break-words">{{ $criterion['description'] }}<span class="cbt-muted block text-sm">Maksimal {{ $criterion['max_points'] }} poin</span></label>
                            <input id="{{ $fieldId }}" type="number" name="points[{{ $criterion['key'] }}]" min="0" max="{{ $row['answer'] === null ? 0 : $criterion['max_points'] }}" step="1" required class="cbt-input w-full" value="{{ $row['points'][$criterion['key']] ?? ($row['answer'] === null ? 0 : '') }}">
                        </div>
                    @endforeach
                    <div>
                        <label for="reason-{{ $row['version_id'] }}" class="cbt-field-label">{{ $row['revision'] > 0 ? 'Alasan koreksi ulang (wajib)' : 'Catatan koreksi (opsional)' }}</label>
                        <textarea id="reason-{{ $row['version_id'] }}" name="reason" rows="2" maxlength="500" @if($row['revision'] > 0) required @endif class="cbt-input w-full"></textarea>
                    </div>
                    <x-ui.button type="submit">{{ $row['revision'] > 0 ? 'Simpan Koreksi Ulang' : 'Simpan Koreksi' }}</x-ui.button>
                </form>
                @if($row['history']->isNotEmpty())
                    <details class="rounded-lg border p-3" style="border-color:var(--cbt-border)">
                        <summary class="cursor-pointer font-semibold">Riwayat koreksi (10 terbaru)</summary>
                        @foreach($row['history'] as $h)
                            <div class="border-t py-3 text-sm" style="border-color:var(--cbt-border)">
                                <p class="font-medium">Revisi {{ $h->revision }} · {{ $h->grader_name }}</p>
                                <p class="cbt-muted">{{ \Illuminate\Support\Carbon::parse($h->graded_at,'UTC')->setTimezone($record->timezone)->format('d/m/Y H:i:s') }} ({{ $record->timezone }})</p>
                                @php($historicalPoints = json_decode($h->awarded_points,true) ?? [])
                                @foreach($row['criteria'] as $criterion)
                                    <p class="break-words">{{ $criterion['description'] }}: {{ $historicalPoints[$criterion['key']] ?? '—' }}/{{ $criterion['max_points'] }}</p>
                                @endforeach
                                @if($h->reason)<p class="whitespace-pre-wrap break-words">{{ $h->reason }}</p>@endif
                            </div>
                        @endforeach
                    </details>
                @endif
            </div>
        </x-ui.card>
    @endforeach
</div>
@endsection
