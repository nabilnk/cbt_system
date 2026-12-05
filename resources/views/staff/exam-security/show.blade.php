@extends('layouts.staff')
@section('title','Riwayat Pengawasan - '.auth()->user()->school->displayAppName())
@section('page-title','Riwayat Pengawasan')
@section('content')
<div class="space-y-5">
    <a class="cbt-button cbt-button-secondary" href="{{ route($prefix.'index') }}">Kembali</a>
    <x-ui.card title="Informasi Peserta">
        <p class="text-lg font-semibold">{{ $attempt->student->name }}</p>
        <p class="cbt-muted text-sm">{{ $attempt->session->name }} · {{ $attempt->examVersion->title }}</p>
        <p class="mt-3 text-sm">Total laporan dihitung: {{ $attempt->violation_total }} · Per putaran: {{ $attempt->violation_cycle }}</p>
        <p class="mt-1 text-sm">Status akses: {{ $attempt->blocked_at?'Diblokir':'Tidak diblokir' }}</p>
        @if($attempt->main_deadline_at)<p class="cbt-muted text-sm">Batas waktu: {{ $attempt->main_deadline_at->setTimezone($attempt->session->timezone)->format('d/m/Y H:i:s') }}</p>@endif
    </x-ui.card>
    @if($errors->any())<div role="alert" class="text-sm text-red-600">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    @if($attempt->blocked_at && $attempt->status==='in_progress' && $attempt->session->status==='scheduled' && now('UTC')<$attempt->main_deadline_at && now('UTC')<$attempt->session->ends_at)
        <x-ui.card title="Buka Blokir">
            <p class="cbt-muted mb-3 text-sm">Periksa identitas dan kondisi peserta. Waktu tidak ditambah, jawaban dan riwayat tidak dihapus.</p>
            <form method="POST" action="{{ route($prefix.'unblock',$attempt->id) }}" class="space-y-3">
                @csrf
                <input type="hidden" name="epoch" value="{{ $attempt->security_epoch }}">
                <label for="reason" class="cbt-field-label">Alasan pembukaan blokir</label>
                <textarea id="reason" name="reason" class="cbt-input" required maxlength="500" rows="3"></textarea>
                <label class="flex gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required> Saya telah memeriksa kondisi peserta.</label>
                <button type="submit" class="cbt-button cbt-button-primary">Buka Blokir</button>
            </form>
        </x-ui.card>
    @endif
    <x-ui.card title="Riwayat Aktivitas">
        @forelse($events as $e)
            <div class="border-b border-gray-200 py-3 text-sm dark:border-gray-700">
                <p class="font-semibold">{{ match($e->kind){'fullscreen_exit'=>'Keluar fullscreen','visibility_hidden'=>'Halaman tidak terlihat','unblock'=>'Pembukaan blokir',default=>'Aktivitas'} }}</p>
                <p class="cbt-muted">{{ $e->occurred_at->setTimezone($attempt->session->timezone)->format('d/m/Y H:i:s') }} · {{ $e->actor->name }}</p>
                <p>{{ $e->kind==='unblock'?'Tindakan petugas':($e->counted?'Dihitung':'Digabung dengan laporan sebelumnya') }} · Total: {{ $e->total_after }} · {{ $e->blocked_after?'Diblokir':'Tidak diblokir' }}</p>
                @if($e->reason)<p class="break-words">{{ $e->reason }}</p>@endif
            </div>
        @empty<p class="cbt-muted text-sm">Belum ada riwayat.</p>@endforelse
        <div class="mt-4">{{ $events->links() }}</div>
    </x-ui.card>
</div>
@endsection