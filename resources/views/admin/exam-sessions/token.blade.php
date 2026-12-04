@extends('layouts.staff')
@section('title','Token Akses - '.auth()->user()->school->displayAppName())
@section('page-title','Token Akses')
@section('content')
<div class="space-y-6">
    <x-ui.card title="Token Akses Sesi">
        <p class="font-medium">{{ $session->name }} · {{ $session->code }}</p>
        <p class="my-4 select-all break-all font-mono text-3xl font-bold tracking-wider">{{ $token }}</p>
        <p class="text-sm">Berlaku {{ $session->token_valid_from->setTimezone($session->timezone)->format('d/m/Y H:i:s') }} – {{ $session->token_expires_at->setTimezone($session->timezone)->format('d/m/Y H:i:s') }} ({{ $session->timezone }}).</p>
        <p class="cbt-muted mt-3 text-sm">Simpan token secara aman. Token hanya ditampilkan pada halaman ini. Mengganti token akan membatalkan token sebelumnya. @if($session->isDraft()) Token ini untuk rencana sesi dan akan dibatalkan saat jadwal ditetapkan. @endif</p>
        <div class="mt-4"><a href="{{ route('admin.exam-sessions.edit',$session->id) }}" class="cbt-button cbt-button-primary">Kembali ke Sesi</a></div>
    </x-ui.card>
</div>
@endsection