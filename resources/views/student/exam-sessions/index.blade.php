@extends('layouts.student')
@section('title', 'Sesi Ujian - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Sesi Ujian')
@section('content')
    <div class="mx-auto max-w-4xl space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Sesi Ujian</h1>
                <p class="cbt-muted text-sm">{{ auth()->user()->name }} · NISN {{ auth()->user()->nisn }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a class="cbt-button cbt-button-primary" href="{{ route('student.exam-cards.index') }}">Kartu Peserta</a>
                <a class="cbt-button cbt-button-secondary" href="{{ route('results.student.index') }}">Hasil Ujian</a>
                <a class="cbt-button cbt-button-secondary" href="{{ route('student.dashboard') }}">Dashboard</a>
            </div>
        </div>
        <x-ui.card title="Jadwal Anda">
            @if($records->isEmpty())
                <x-ui.empty-state title="Belum ada jadwal ujian"
                    description="Jadwal akan muncul setelah Anda terdaftar pada sesi terjadwal." icon="calendar" />
            @else
                <div class="space-y-3">
                    @foreach($records as $record)
                        <div
                            class="rounded-xl border border-gray-200 p-4 dark:border-gray-700 flex flex-wrap items-center justify-between gap-4">
                            <div class="space-y-1">
                                <p class="cbt-muted text-xs">{{ $record['period'] }} · {{ $record['code'] }}</p>
                                <h2 class="font-semibold">{{ $record['name'] }}</h2>
                                <p class="text-sm">{{ $record['starts_at'] }} – {{ $record['ends_at'] }}</p>
                                <p class="cbt-muted text-xs">{{ $record['timezone'] }}</p>
                                <x-ui.badge :variant="$record['state'] === 'open' ? 'success' : 'neutral'">{{ ['upcoming' => 'Belum mulai', 'open' => 'Sedang berlangsung', 'ended' => 'Berakhir'][$record['state']] }}</x-ui.badge>
                            </div>
                            <a href="{{ route('student.exam-sessions.show', $record['id']) }}"
                                class="cbt-button cbt-button-primary">Lihat Sesi</a>
                        </div>
                    @endforeach
                </div>
                <div class="mt-4">{{ $records->links() }}</div>
            @endif
        </x-ui.card>
    </div>
@endsection