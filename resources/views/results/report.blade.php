<!doctype html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan Nilai</title>@vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-5xl space-y-6 p-6">
        <a class="underline" href="{{ route('results.publication.form') }}">Kembali ke publikasi hasil</a>
        <h1 class="text-2xl font-semibold">Laporan Nilai</h1>
        <a class="underline"
            href="{{ route('results.analysis', array_intersect_key($scope, array_flip(['period', 'package', 'version']))) }}">Analisis
            jawaban</a>
        <form method="GET" action="{{ route('results.report') }}" class="space-y-4 rounded-xl border p-5">
            @foreach(['period' => 'ID Periode', 'package' => 'ID Paket', 'version' => 'ID Versi'] as $field => $label)
                <label class="block">{{ $label }}<input class="block w-full rounded border p-2" type="number" min="1"
                        required name="{{ $field }}" value="{{ old($field, $scope[$field] ?? '') }}"></label>
            @endforeach
            <button class="rounded bg-blue-700 px-4 py-2 text-white" type="submit">Tampilkan laporan</button>
        </form>
        @if($errors->any())
            <div role="alert">@foreach($errors->all() as $error)
            <p>{{ $error }}</p>@endforeach
        </div>@endif
        @if($unavailable)
        <p role="status">Laporan belum tersedia atau memerlukan peninjauan.</p>@endif
        @if($report)
            <section class="space-y-4 rounded-xl border p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-semibold">Hasil ujian resmi</h2>
                    <a class="rounded bg-emerald-700 px-4 py-2 text-white"
                        href="{{ route('results.report.excel', ['period' => $scope['period'], 'package' => $scope['package'], 'version' => $scope['version']]) }}">Unduh
                        Excel</a>
                </div>
                <p>Jumlah peserta: {{ $total }} · Revisi: {{ $report['revision'] }}</p>
                <p>Dipublikasikan: {{ $report['published_at'] }} (UTC)</p>
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="border-b">
                                <th scope="col" class="p-3">No.</th>
                                <th scope="col" class="p-3">Nama peserta</th>
                                <th scope="col" class="p-3 text-right">Nilai</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($report['rows'] as $i => $row)
                                <tr class="border-b">
                                    <td class="p-3">{{ ($page - 1) * 50 + $i + 1 }}</td>
                                    <td class="p-3">{{ $row['name'] }}</td>
                                    <td class="p-3 text-right tabular-nums">{{ $row['score'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <nav class="flex items-center gap-4" aria-label="Halaman laporan">
                    @if($page > 1)<a class="underline"
                    href="{{ route('results.report', array_merge($scope, ['page' => $page - 1])) }}">Sebelumnya</a>@endif
                    <span>Halaman {{ $page }} dari {{ max(1, (int) ceil($total / 50)) }}</span>
                    @if($page * 50 < $total)<a class="underline"
                    href="{{ route('results.report', array_merge($scope, ['page' => $page + 1])) }}">Berikutnya</a>@endif
                </nav>
            </section>
        @endif
    </main>
</body>

</html>