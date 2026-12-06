<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Riwayat Hasil Ujian</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100"><main class="mx-auto max-w-4xl p-6 space-y-5">
<h1 class="text-2xl font-semibold">Riwayat Hasil Ujian</h1>
<a href="{{ route('results.publication.form') }}">Kembali</a>
@forelse($history as $entry)
<section class="rounded-xl border p-4 space-y-3"><h2 class="font-semibold">Publikasi {{ $entry['revision'] }}</h2>
<p>{{ $entry['published_at'] }} UTC · ID petugas {{ $entry['published_by'] }}</p>
@if($entry['reason'])<p>Alasan: {{ $entry['reason'] }}</p>@endif
<table class="w-full text-left"><thead><tr><th>ID Peserta</th><th>Nilai</th></tr></thead><tbody>
@foreach($entry['results'] as $result)<tr><td>{{ $result->student_id }}</td><td>{{ number_format((float)$result->score,2,'.','') }}</td></tr>@endforeach
</tbody></table></section>
@empty<p>Belum ada riwayat publikasi.</p>@endforelse
</main></body></html>