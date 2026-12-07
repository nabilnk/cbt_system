@extends('layouts.student')
@section('title', 'Hasil Ujian - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Hasil Ujian')
@section('content')
    <div class="mx-auto max-w-xl space-y-6">
        <h1 class="text-2xl font-bold">Hasil Ujian</h1>
        <a class="cbt-button cbt-button-secondary" href="{{ route('results.student.index') }}">Kembali ke Hasil Ujian</a>
        <x-ui.card title="Nilai ujian">
            <p class="text-4xl font-bold tabular-nums">{{ $result['score'] }}</p>
            <p class="cbt-muted text-sm mt-3">Dipublikasikan: {{ $result['published_at'] }} (UTC)</p>
        </x-ui.card>
    </div>
@endsection