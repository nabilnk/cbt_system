@extends('layouts.staff')
@section('title','Detail Peserta - '.auth()->user()->school->displayAppName())
@section('page-title','Detail Peserta')
@section('content')
@php
    $local=fn($v)=>$v?\Illuminate\Support\Carbon::parse($v)->setTimezone($session['timezone'])->format('d/m/Y H:i:s'):'—';
    $eventsLabel=['fullscreen_exit'=>'Keluar layar penuh','visibility_hidden'=>'Halaman tidak terlihat','unblock'=>'Akses dibuka kembali'];
    $recoveryLabel=['pending'=>'Menunggu','approved'=>'Disetujui','rejected'=>'Ditolak','expired'=>'Kedaluwarsa','superseded'=>'Digantikan'];
@endphp
<div class="space-y-5">
    <div><a class="cbt-muted text-sm" href="{{ route($prefix.'show',$session['id']) }}">&larr; Monitoring sesi</a><h1 class="text-2xl font-bold">{{ $row['name'] }}</h1><p class="cbt-muted text-sm">{{ $session['name'] }} · {{ $row['nisn']??'—' }} · {{ $row['class'] }}</p></div>
    <x-ui.card title="Ringkasan peserta">
        <div class="grid gap-3 md:grid-cols-2"><p>Status: <strong>{{ $row['state_label'] }}</strong></p><p>Ujian selesai: {{ $row['completed_exams'] }}/{{ $row['total_exams'] }}</p><p>Akses sesi: {{ $local($admitted_at) }}</p><p>Aktivitas terakhir: {{ $row['last_activity_label'] }}</p><p>Total pelanggaran: {{ $row['violations'] }}</p><p>Akun: {{ $row['account_active']?'Aktif':'Nonaktif' }}</p></div>
        <p class="cbt-muted mt-3 text-sm">Waktu tercatat dalam {{ $session['timezone'] }}. Muat ulang untuk data terbaru. Aktivitas tercatat bukan indikator koneksi langsung.</p>
    </x-ui.card>
    <x-ui.card title="Urutan ujian">
        @foreach($row['exams'] as $e)
            <div class="border-b py-4" style="border-color:var(--cbt-border)">
                <p class="font-semibold">{{ $e['position'] }}. {{ $e['title'] }}</p>
                <p class="cbt-muted text-sm">{{ $e['status_label'] }} · {{ $e['answered'] }}/{{ $e['total'] }} jawaban · {{ $e['violations'] }} pelanggaran</p>
                @if($e['due'])<p class="text-amber-600 text-sm">Menunggu finalisasi</p>@elseif($e['blocked'])<p class="text-red-600 text-sm">Akses diblokir</p>@endif
                @if($e['remaining_seconds']!==null)<p class="text-sm">Sisa waktu saat data diambil: {{ $e['remaining_seconds'] }} detik</p>@endif
                @if($e['submitted_at'])<p class="text-sm">Dikumpulkan: {{ $local($e['submitted_at']) }}</p>@endif
                @if($e['attempt_id'] && ($e['violations']>0 || $e['blocked']))
                    <a class="cbt-button cbt-button-secondary mt-2" href="{{ route($securityPrefix.'show',$e['attempt_id']) }}">Riwayat Pengawasan / Kelola Akses</a>
                @endif
            </div>
        @endforeach
    </x-ui.card>
    <x-ui.card title="Aktivitas pengawasan terbaru">
        @forelse($events as $e)
            <p class="border-b py-2 text-sm" style="border-color:var(--cbt-border)">{{ $local($e['at']) }} · {{ $eventsLabel[$e['kind']]??'Aktivitas pengawasan' }} · {{ $e['counted']?'Dihitung':'Tidak menambah pelanggaran' }}</p>
        @empty<p class="cbt-muted text-sm">Belum ada aktivitas pengawasan.</p>@endforelse
    </x-ui.card>
    <x-ui.card title="Pemulihan akses terbaru">
        @forelse($recoveries as $e)
            <p class="border-b py-2 text-sm" style="border-color:var(--cbt-border)">{{ $local($e['at']) }} · {{ $recoveryLabel[$e['status']]??'Perlu pemeriksaan' }} @if($e['decided_at']) · Diproses {{ $local($e['decided_at']) }} @endif</p>
        @empty<p class="cbt-muted text-sm">Belum ada permintaan pemulihan.</p>@endforelse
    </x-ui.card>
</div>
@endsection