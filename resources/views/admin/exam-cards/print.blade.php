<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kartu Peserta Ujian</title>
<style>
* { box-sizing: border-box; }
body { font: 14px Arial, sans-serif; color: #172033; background: #eef2f6; margin: 0; }
main { max-width: 210mm; margin: 20px auto; padding: 12px; }
.toolbar { margin-bottom: 16px; display: flex; flex-wrap: wrap; gap: 12px; align-items: center; }
.toolbar button, .toolbar a { padding: 10px; border: 1px solid #64748b; border-radius: 6px; background: white; color: #172033; }
.cards { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 4mm; }
.card { background: white; border: 1px solid #334155; border-radius: 3mm; padding: 4mm; min-height: 60mm; break-inside: avoid; page-break-inside: avoid; overflow-wrap: anywhere; }
.card h2 { font-size: 15px; margin: 0 0 5px; }
.card h3 { font-size: 13px; margin: 0 0 8px; }
.card p { margin: 4px 0; }
.card hr { border: 0; border-top: 1px solid #94a3b8; }
.note { font-size: 11px; }
@media screen and (max-width: 600px) { .cards { grid-template-columns: 1fr; } }
@page { size: A4 portrait; margin: 10mm; }
@media print {
  body { background: white; color: black; }
  main { margin: 0; padding: 0; max-width: none; }
  .toolbar, .screen-only { display: none !important; }
  .cards { display: block; }
  .print-row { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 4mm; margin-bottom: 4mm; break-inside: avoid; page-break-inside: avoid; }
  .card { border-radius: 0; }
}
@media screen { .print-row { display: contents; } }
</style>
</head>
<body><main>
<div class="toolbar">
<a href="{{ route('admin.exam-sessions.edit', ['session' => $sessionId]) }}">Kembali ke sesi</a>
<button type="button" onclick="window.print()">Cetak kartu</button>
<a href="{{ route('admin.exam-sessions.cards', ['session' => $sessionId]) }}">Semua peserta</a>
<form method="GET" action="{{ route('admin.exam-sessions.cards', ['session' => $sessionId]) }}">
<label for="student">ID peserta</label>
<input id="student" name="student" type="number" min="1" required>
<button type="submit">Tampilkan satu peserta</button>
</form>
</div>
<p class="screen-only">Jumlah kartu: {{ count($cards) }}. Gunakan A4 dan nonaktifkan header/footer browser saat mencetak.</p>
<div class="cards">
@foreach(array_chunk($cards, 2) as $pair)
<div class="print-row">
@foreach($pair as $card)
<article class="card">
<h2>{{ $schoolName }}</h2>
<h3>KARTU PESERTA UJIAN</h3>
<hr>
<p><strong>Nama:</strong> {{ $card['name'] }}</p>
<p><strong>ID peserta:</strong> {{ $card['id'] }}</p>
<p><strong>Sesi:</strong> {{ $sessionName }}</p>
<p><strong>Mulai:</strong> {{ $startsAt }} WIB</p>
<p><strong>Selesai:</strong> {{ $endsAt }} WIB</p>
<p class="note">Tunjukkan kartu kepada pengawas sesuai ketentuan sekolah.</p>
</article>
@endforeach
</div>
@endforeach
</div>
</main></body></html>