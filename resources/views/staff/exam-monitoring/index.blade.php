@extends('layouts.staff')
@section('title','Monitoring Ujian - '.auth()->user()->school->displayAppName())
@section('page-title','Monitoring Ujian')
@section('content')
<div class="space-y-5">
    <div><h1 class="text-2xl font-bold">Monitoring Ujian</h1><p class="cbt-muted text-sm">Pilih sesi untuk memantau peserta, melihat riwayat pengawasan, dan menangani pemulihan akses.</p></div>
    <x-ui.card title="Sesi ujian">
        @forelse($sessions as $s)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b py-4" style="border-color:var(--cbt-border)">
                <div><p class="font-semibold">{{ $s->code }} · {{ $s->name }}</p>
                    <p class="cbt-muted text-sm">{{ $s->starts_at->setTimezone($s->timezone)->format('d/m/Y H:i') }} – {{ $s->ends_at->setTimezone($s->timezone)->format('d/m/Y H:i') }} ({{ $s->timezone }})</p>
                    <p class="cbt-muted text-sm">{{ $s->participants_count }} peserta terdaftar</p></div>
                <a class="cbt-button cbt-button-primary" href="{{ route($prefix.'show',$s->id) }}">Pantau Sesi</a>
            </div>
        @empty
            <x-ui.empty-state title="Belum ada sesi" description="Sesi yang dapat Anda pantau akan tampil di sini." icon="clipboard" />
        @endforelse
        <div class="mt-4">{{ $sessions->links() }}</div>
    </x-ui.card>
</div>
@endsection