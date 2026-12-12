@extends('layouts.staff')
@section('title','Riwayat Versi')
@section('page-title','Bank Soal')
@section('content')
<x-ui.read-only-detail title="Detail Versi Soal">
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold">Riwayat Versi</h1><p class="cbt-muted text-sm">{{ $question->latestVersion?->title }} · {{ $question->type->label() }}</p></div>
        <a class="cbt-button cbt-button-secondary" href="{{ route($routePrefix.'.edit',$question->id) }}">Kembali ke Soal</a>
    </div>
    <x-ui.card title="Daftar Versi">
        <x-ui.table>
            <thead><tr><th>Versi</th><th>Judul</th><th>Status</th><th>Dipublikasikan</th><th>Aksi</th></tr></thead>
            <tbody>
            @foreach($versions as $v)
                <tr>
                    <td>V{{ $v->version_number }}</td><td>{{ $v->title }}</td>
                    <td><x-ui.badge :variant="$v->isDraft() ? 'warning' : 'success'">{{ $v->status->label() }}</x-ui.badge></td>
                    <td>{{ $v->published_at?->setTimezone(auth()->user()->school->timezone)->format('d/m/Y H:i') ?? '-' }}</td>
                    <td><a class="cbt-button cbt-button-secondary" href="{{ route($routePrefix.'.versions.show',['question'=>$question->id,'version'=>$v->id]) }}" data-read-only-detail>Lihat</a></td>
                </tr>
            @endforeach
            </tbody>
        </x-ui.table>
        <x-ui.pagination :paginator="$versions" />
    </x-ui.card>
</div>
</x-ui.read-only-detail>
@endsection
