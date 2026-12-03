<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Soal telah berubah</title></head>
<body style="font-family:system-ui,sans-serif;max-width:38rem;margin:5rem auto;padding:1rem;line-height:1.6">
<h1>Soal telah berubah</h1>
<p>Data soal telah diperbarui atau versi yang Anda buka tidak lagi berlaku. Perubahan Anda belum disimpan.</p>
<p>Buka kembali soal untuk memeriksa isi terbaru sebelum melakukan perubahan.</p>
@if(auth()->check() && (auth()->user()->isAdmin() || auth()->user()->isTeacher()))
<a href="{{ route(auth()->user()->isAdmin() ? 'admin.questions.index' : 'teacher.questions.index') }}">Kembali ke Bank Soal</a>
@else
<a href="{{ route('home') }}">Kembali</a>
@endif
</body></html>