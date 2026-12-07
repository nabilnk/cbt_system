@extends('layouts.student')
@section('title', 'Hasil Ujian - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Hasil Ujian')
@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">Hasil Ujian</h1>
        <a class="cbt-button cbt-button-secondary" href="{{ route('student.exam-sessions.index') }}">Sesi Ujian</a>
    </div>
    <p class="cbt-muted text-sm">Hasil dapat diperiksa setelah diterbitkan dan diizinkan untuk ditampilkan. Hasil yang sedang ditinjau mungkin belum tersedia.</p>
    <x-ui.card title="Ujian yang telah dikumpulkan">
        @forelse($records as $record)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 py-4 dark:border-gray-700">
                <div>
                    <p class="font-semibold">{{ $record['title'] }}</p>
                    <p class="cbt-muted text-sm">{{ $record['session'] }}</p>
                    <p class="cbt-muted text-xs">Dikumpulkan: {{ $record['submitted_at'] }} (UTC)</p>
                </div>
                @if($record['can_check'])
                    <a class="cbt-button cbt-button-primary" href="{{ route('results.student.show', $record['id']) }}">Periksa Hasil</a>
                @else
                    <span class="cbt-muted text-sm">Hasil belum tersedia</span>
                @endif
            </div>
        @empty
            <p class="cbt-muted text-sm">Belum ada ujian yang dikumpulkan.</p>
        @endforelse
        <div class="mt-4">{{ $records->links() }}</div>
    </x-ui.card>
</div>
@endsection