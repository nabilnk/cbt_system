<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Hasil Ujian</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body class="bg-slate-100 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
<main class="mx-auto max-w-lg p-6 space-y-4">
<h1 class="text-2xl font-semibold">Hasil Ujian</h1>
<section class="rounded-xl border p-6"><p>Nilai</p><p class="text-4xl font-bold">{{ $result['score'] }}</p></section>
</main></body></html>