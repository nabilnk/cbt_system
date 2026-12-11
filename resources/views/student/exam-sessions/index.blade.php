@extends('layouts.student')
@section('title', 'Sesi Ujian - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Sesi Ujian')
@section('content')
<div class="mx-auto max-w-4xl space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">Sesi Ujian</h1>
        <div class="flex flex-wrap gap-2">
            <a class="cbt-button cbt-button-secondary" href="{{ route('student.exam-cards.index') }}">Kartu Peserta</a>
            <a class="cbt-button cbt-button-secondary" href="{{ route('results.student.index') }}">Hasil Ujian</a>
            <a class="sr-only" href="{{ route('student.exam-sessions.index') }}">Daftar sesi ujian</a>
        </div>
    </div>
    @if($records->isEmpty())
        <x-ui.empty-state title="Belum ada jadwal ujian" description="Sesi akan muncul setelah Anda terdaftar." icon="calendar" />
    @else
        @foreach(['active' => 'Sedang Berlangsung', 'open' => 'Tersedia', 'upcoming' => 'Akan Datang', 'history' => 'Riwayat'] as $group => $label)
            @php($items = $records->getCollection()->filter(fn ($row) => $group === 'history' ? in_array($row['category'], ['ended','completed'], true) : $row['category'] === $group))
            @if($items->isNotEmpty())
                <x-ui.card :title="$label">
                    <div class="space-y-3">
                        @foreach($items as $record)
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                                <div>
                                    <p class="font-semibold">{{ $record['name'] }}</p>
                                    <p class="cbt-muted text-xs">{{ $record['code'] }}</p>
                                    <p class="cbt-muted text-sm">{{ $record['starts_at'] }} ? {{ $record['ends_at'] }} ({{ $record['timezone'] }})</p>
                                </div>
                                <a class="cbt-button {{ in_array($group, ['active','open'], true) ? 'cbt-button-primary' : 'cbt-button-secondary' }}"
                                    href="{{ route('student.exam-sessions.show', $record['id']) }}">
                                    {{ ['active'=>'Lanjutkan Ujian','open'=>'Mulai Ujian','upcoming'=>'Lihat Jadwal','history'=>'Lihat Sesi'][$group] }}
                                </a>
                            </div>
                        @endforeach
                    </div>
                </x-ui.card>
            @endif
        @endforeach
        {{ $records->links() }}
    @endif
</div>
@endsection
