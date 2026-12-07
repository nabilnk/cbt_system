@extends('layouts.staff')
@section('title', 'Analisis Jawaban - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Analisis Jawaban')
@section('content')
    <div class="space-y-6 min-w-0">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">Analisis Jawaban</h1>
            <div class="flex flex-wrap gap-2">
                <a class="cbt-button cbt-button-secondary"
                    href="{{ route('results.report', array_intersect_key($scope, array_flip(['period', 'package', 'version']))) }}">LaporanNilai</a>

                    <a class="cbt-button cbt-button-secondary"
                    href="{{ route('results.publication.form', array_intersect_key($scope, array_flip(['period','package','version']))) }}">Publikasi Hasil</a>
            </div>
        </div>
        @include('results.partials.scope-selector', ['scopeRoute' => 'results.analysis'])
        @if($selectionReset)
            <p role="status" class="cbt-muted text-sm">Pilihan sebelumnya tidak tersedia. Silakan lengkapi pilihan ujian
        kembali.</p>@endif
        @if(!$report && !$unavailable)
        <p class="cbt-muted text-sm">Lengkapi pilihan periode, paket, dan versi untuk menampilkan analisis.</p>@endif
        @if($errors->any())
            <div role="alert" class="rounded-lg border border-red-500 p-3 text-sm text-red-700 dark:text-red-300">
                @foreach($errors->all() as $error)
                <p>{{ $error }}</p>@endforeach
        </div>@endif
        @if($unavailable)
            <p role="status" class="cbt-muted rounded-lg border p-3 text-sm">Analisis belum tersedia atau memerlukan peninjauan.
        </p>@endif
        @if($report && $report['ready'])
            <section class="space-y-4 rounded-xl border p-5" style="border-color:var(--cbt-border)">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-semibold">Ringkasan per butir</h2>
                    <a class="cbt-button cbt-button-secondary"
                        href="{{ route('results.analysis.excel', ['period' => $scope['period'], 'package' => $scope['package'], 'version' => $scope['version']]) }}">Unduh
                        Excel</a>
                </div>
                <p>Jumlah peserta: {{ $report['participants'] }} · Jumlah butir: {{ count($report['rows']) }}</p>
                <p class="text-sm">ID butir adalah identitas soal, bukan urutan soal pada layar peserta.</p>
                <p class="text-sm">Kesulitan lebih tinggi berarti capaian rata-rata lebih rendah. Standar deviasi menggunakan
                    skala 0–1; daya pembeda menggunakan skala −1 sampai 1. Tanda — berarti belum dapat dihitung.</p>
                <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Tabel analisis jawaban">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b">
                                @foreach(['ID Butir', 'Penuh', 'Sebagian', 'Nol', 'Kosong', 'Capaian rata-rata', 'Kesulitan', 'Standar deviasi', 'Daya pembeda', 'Keterangan'] as $heading)
                                <th scope="col" class="p-3">{{ $heading }}</th>@endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($report['rows'] as $row)
                                <tr class="border-b">@foreach(['item', 'full', 'partial', 'zero', 'blank'] as $key)
                                <td class="p-3 tabular-nums">{{ $row[$key] }}</td>@endforeach<td class="p-3 tabular-nums">
                                        {{ $row['mean_percent'] }}%</td>
                                    <td class="p-3 tabular-nums">{{ $row['difficulty_percent'] }}%</td>
                                    <td class="p-3 tabular-nums">{{ $row['sd'] }}</td>
                                    <td class="p-3 tabular-nums">{{ $row['correlation'] ?? '—' }}</td>
                                    <td class="p-3">{{ $row['note'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
@endsection