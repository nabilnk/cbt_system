<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Kartu Peserta Ujian</title>
<style>
*{box-sizing:border-box}body{font:14px Arial,sans-serif;color:#111827;background:#f1f5f9;margin:0;padding:20px}.toolbar{max-width:800px;margin:0 auto 16px;display:flex;gap:12px;align-items:center}.toolbar a,.toolbar button{padding:10px 16px;background:#fff;border:1px solid #64748b;border-radius:6px;color:#111827;text-decoration:none;cursor:pointer}.card{max-width:800px;margin:0 auto 18px;background:#fff;border:1px solid #334155;padding:20px}.heading{display:flex;gap:16px;align-items:center;border-bottom:2px solid #334155;padding-bottom:12px}.heading h1{font-size:19px;margin:0}.heading p{margin:4px 0}.identity{margin:14px 0;line-height:1.7}.session{margin-top:12px}.session h2{font-size:14px;margin:0 0 5px}table{width:100%;border-collapse:collapse;margin-top:8px}th,td{border:1px solid #94a3b8;padding:6px;text-align:left}th{background:#e2e8f0}small{font-size:11px}.note{margin-top:12px;font-size:12px}@page{size:A4;margin:12mm}@media print{body{background:white;padding:0;font-size:11pt}.toolbar{display:none}.card{margin:0;max-width:none;break-after:page}.card:last-child{break-after:auto}tr{break-inside:avoid}thead{display:table-header-group}.heading,.identity{break-inside:avoid}}
</style></head><body>
<div class="toolbar"><a href="{{ route($role.'.exam-cards.index', array_filter(['period_id'=>$period->id, 'class_id'=>$classId, 'page'=>$batch])) }}">Kembali</a><button type="button" onclick="window.print()">Cetak / Simpan PDF</button></div>
@foreach($cards as $card)
<article class="card">
    <header class="heading">
        @if($school->logo_path)<img src="{{ route('branding.logo') }}" alt="Logo sekolah" width="64" height="64" style="object-fit:contain">@endif
        <div><h1>{{ $school->name }}</h1><p>KARTU PESERTA UJIAN</p><p>{{ $period->name }}</p><p>{{ $period->starts_on }} – {{ $period->ends_on }}</p></div>
    </header>
    <div class="identity"><strong>Nama:</strong> {{ $card['name'] }}<br><strong>{{ $card['nisn'] === null ? 'Nomor Peserta' : 'NISN' }}:</strong> {{ $card['nisn'] ?? $card['participant_number'] }}</div>
    @foreach($card['sessions'] as $session)
        <section class="session"><h2>{{ $session['name'] }} · Kelas {{ $session['class'] }}</h2>
            <div>{{ $session['start'] }} – {{ $session['end'] }} <small>({{ $session['timezone'] }})</small></div>
            <table><thead><tr><th>Urutan</th><th>Mata Pelajaran / Ujian</th><th>Latihan</th><th>Ujian</th></tr></thead><tbody>
                @foreach($session['exams'] as $exam)<tr><td>{{ $exam->position }}</td><td>{{ $exam->subject }}<br><small>{{ $exam->title }}</small></td><td>{{ $exam->practice_minutes }} menit</td><td>{{ $exam->main_minutes }} menit</td></tr>@endforeach
            </tbody></table>
        </section>
    @endforeach
    <p class="note">Ikuti urutan ujian dan arahan pengawas. Kartu ini bukan token akses ujian.</p>
</article>
@endforeach
</body></html>
