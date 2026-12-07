@extends('layouts.staff')
@section('title','Riwayat Publikasi - '.auth()->user()->school->displayAppName())
@section('page-title','Riwayat Publikasi')
@section('content')
<div class="space-y-6 min-w-0">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">Riwayat Publikasi</h1>
        <a class="cbt-button cbt-button-secondary" href="{{ route('results.publication.form',$scope) }}">Kembali</a>
    </div>
    @php($exam = collect($options)->first(fn ($r) => (int)$r['period']===(int)$scope['period'] && (int)$r['package']===(int)$scope['package'] && (int)$r['version']===(int)$scope['version']))
    @if($exam)<p class="cbt-muted">{{ $exam['period_name'] }} / {{ $exam['package_name'] }} / Versi {{ $exam['version_number'] }}</p>@endif
    @forelse($history as $entry)
        <x-ui.card :title="'Publikasi '.$entry['revision']">
            <p class="cbt-muted text-sm">{{ $entry['published_at'] }} (UTC) · {{ $names->get($entry['published_by'], 'Petugas tidak tersedia') }}</p>
            @if($entry['reason'])<p class="mt-2">Alasan: {{ $entry['reason'] }}</p>@endif
            <p class="my-3 text-sm">Jumlah hasil: {{ count($entry['results']) }}</p>
            <x-ui.table>
                <thead><tr><th>Nama peserta</th><th>Nilai</th></tr></thead>
                <tbody>@foreach($entry['results'] as $result)
                    <tr><td>{{ $names->get($result->student_id, 'Peserta tidak tersedia') }}</td><td>{{ number_format((float)$result->score,2,'.','') }}</td></tr>
                @endforeach</tbody>
            </x-ui.table>
        </x-ui.card>
    @empty
        <x-ui.empty-state title="Belum ada riwayat publikasi" description="Riwayat tersedia setelah hasil dipublikasikan." icon="clock" />
    @endforelse
</div>
@endsection