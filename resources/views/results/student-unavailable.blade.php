@extends('layouts.student')
@section('title', 'Hasil Ujian - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Hasil Ujian')
@section('content')
<div class="mx-auto max-w-xl space-y-6">
    <h1 class="text-2xl font-bold">Hasil belum tersedia</h1>
    <x-ui.card title="Informasi hasil ujian">
        <p class="cbt-muted text-sm">Hasil ujian tidak dapat ditampilkan saat ini. Silakan kembali ke daftar hasil ujian.</p>
        <div class="mt-4 flex flex-wrap gap-2">
            <a class="cbt-button cbt-button-primary" href="{{ route('results.student.index') }}">Kembali ke Hasil Ujian</a>
            <a class="cbt-button cbt-button-secondary" href="{{ route('student.dashboard') }}">Dashboard</a>
        </div>
    </x-ui.card>
</div>
@endsection