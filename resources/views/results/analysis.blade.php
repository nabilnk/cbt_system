<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Analisis Jawaban</title>@vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-7xl space-y-6 p-6">
        <a class="underline" href="{{ route('results.report') }}">Kembali ke laporan nilai</a>
        <h1 class="text-2xl font-semibold">Analisis Jawaban</h1>
        <form method="GET" action="{{ route('results.analysis') }}" class="space-y-4 rounded-xl border p-5">
            @foreach(['period' => 'ID Periode', 'package' => 'ID Paket', 'version' => 'ID Versi'] as $field => $label)
                <label class="block">{{ $label }}<input class="block w-full rounded border p-2 dark:bg-slate-900"
                        type="number" min="1" required name="{{ $field }}"
                        value="{{ old($field, $scope[$field] ?? '') }}"></label>
            @endforeach
            <button class="rounded bg-blue-700 px-4 py-2 text-white" type="submit">Tampilkan analisis</button>
        </form>
        @if($errors->any())
            <div role="alert">@foreach($errors->all() as $error)
            <p>{{ $error }}</p>@endforeach
        </div>@endif
        @if($unavailable)
        <p role="status">Analisis belum tersedia atau memerlukan peninjauan.</p>@endif
        @if($report && $report['ready'])
            <section class="space-y-4 rounded-xl border p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-semibold">Ringkasan per butir</h2>
                    <a class="rounded bg-emerald-700 px-4 py-2 text-white"
                        href="{{ route('results.analysis.excel', ['period' => $scope['period'], 'package' => $scope['package'], 'version' => $scope['version']]) }}">Unduh
                        Excel</a>
                </div>
                <p>Jumlah peserta: {{ $report['participants'] }} Â· Jumlah butir: {{ count($report['rows']) }}</p>
                <p class="text-sm">ID butir adalah identitas soal, bukan urutan soal pada layar peserta.</p>
                <p class="text-sm">Kesulitan lebih tinggi berarti capaian rata-rata lebih rendah. Standar deviasi
                    menggunakan skala 0–1; daya pembeda menggunakan skala −1 sampai 1. Tanda — berarti belum dapat dihitung.
                </p>
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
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
                                        {{ $row['mean_percent'] }}%
                                    </td>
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
    </main>
</body>

</html>