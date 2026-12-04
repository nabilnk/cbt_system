@extends('layouts.student')
@section('title','Persiapan Ujian - '.auth()->user()->school->displayAppName())
@section('page-title','Persiapan Ujian')
@section('content')
<div class="mx-auto max-w-3xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold">Persiapan Ujian</h1><p class="cbt-muted text-sm">{{ $record['session_name'] }}</p></div>
        <a class="cbt-button cbt-button-secondary" href="{{ route('student.exam-sessions.show',$record['session_id']) }}">Kembali</a>
    </div>
    <x-ui.card title="{{ $record['title'] }}">
        <x-ui.badge variant="success">Persiapan tersimpan</x-ui.badge>
        <p class="cbt-muted mt-3 text-sm">Ujian {{ $record['position'] }} dari {{ $record['total_exams'] }} · V{{ $record['version'] }}</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div><p class="cbt-muted text-sm">Latihan</p><p class="text-xl font-semibold">{{ $record['practice_minutes'] }} menit</p></div>
            <div><p class="cbt-muted text-sm">Ujian utama</p><p class="text-xl font-semibold">{{ $record['main_minutes'] }} menit</p></div>
        </div>
    </x-ui.card>
    <x-ui.card title="Petunjuk dan Tata Tertib">
        <p class="whitespace-pre-wrap break-words text-sm">{{ $record['instructions'] }}</p>
        <p class="cbt-muted mt-4 text-sm">Waktu pengerjaan belum berjalan. Ikuti petunjuk pengawas.</p>
    </x-ui.card>
</div>
@endsection