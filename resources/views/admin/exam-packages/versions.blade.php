@extends('layouts.staff')
@section('title','Riwayat Paket - '.auth()->user()->school->displayAppName())
@section('page-title','Paket Ujian')
@section('content')
<x-ui.read-only-detail title="Detail Versi Paket">
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold">Riwayat Versi Paket</h1><p class="cbt-muted text-sm">{{ $package->period->name }} · {{ $package->subject->name }}</p></div>
        <a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-packages.edit',$package->id) }}">Kembali</a>
    </div>
    <x-ui.card>
        <x-ui.table><thead><tr><th>Versi</th><th>Nama Ujian</th><th>Status</th><th>Publikasi</th><th>Aksi</th></tr></thead><tbody>
        @foreach($versions as $v)
            <tr><td>V{{ $v->version_number }}</td><td>{{ $v->title }}</td><td><x-ui.badge :variant="$v->isDraft()?'warning':'success'">{{ $v->isDraft()?'Draft':'Dipublikasikan' }}</x-ui.badge></td><td>{{ $v->published_at?->setTimezone(auth()->user()->school->timezone)->format('d/m/Y H:i') ?? '—' }}</td><td><a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-packages.versions.show',[$package->id,$v->id]) }}" data-read-only-detail>Lihat</a></td></tr>
        @endforeach
        </tbody></x-ui.table>
        <div class="mt-4">{{ $versions->links() }}</div>
    </x-ui.card>
</div>
</x-ui.read-only-detail>
@endsection
