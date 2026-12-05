@extends('layouts.staff')
@section('title','Pengawasan Ujian - '.auth()->user()->school->displayAppName())
@section('page-title','Pengawasan Ujian')
@section('content')
<div class="space-y-5">
    <div><h1 class="text-2xl font-bold">Pengawasan Ujian</h1><p class="cbt-muted text-sm">Periksa laporan aktivitas dan akses peserta. Laporan browser perlu diverifikasi oleh petugas.</p></div>
    <x-ui.card title="Riwayat aktivitas peserta">
        @forelse($records as $a)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 py-4 dark:border-gray-700">
                <div class="min-w-0"><p class="font-semibold">{{ $a->student->name }}</p><p class="cbt-muted text-sm">{{ $a->session->name }} · {{ $a->examVersion->title }}</p>
                    <p class="cbt-muted text-sm">Total laporan dihitung: {{ $a->violation_total }} · {{ $a->blocked_at?'Diblokir':'Tidak diblokir' }}</p></div>
                <a class="cbt-button cbt-button-secondary" href="{{ route($prefix.'show',$a->id) }}">Lihat Riwayat</a>
            </div>
        @empty
            <x-ui.empty-state title="Belum ada laporan" description="Laporan aktivitas peserta akan ditampilkan di sini." icon="shield" />
        @endforelse
        <div class="mt-4">{{ $records->links() }}</div>
    </x-ui.card>
</div>
@endsection