@extends('layouts.staff')
@section('title', 'Laporan Nilai - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Laporan Nilai')
@section('content')
<div class="space-y-6 min-w-0">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">Laporan Nilai</h1>
        <div class="flex flex-wrap gap-2">
<a class="cbt-button cbt-button-secondary" href="{{ route('results.publication.form') }}">Publikasi Hasil</a>
<a class="cbt-button cbt-button-secondary" href="{{ route('results.analysis', array_intersect_key($scope, array_flip(['period','package','version']))) }}">Analisis Jawaban</a>
        </div>
    </div>
<form method="GET" action="{{ route('results.report') }}" class="space-y-4 rounded-xl border p-5" style="border-color:var(--cbt-border)">
@foreach(['period'=>'ID Periode','package'=>'ID Paket','version'=>'ID Versi'] as $field=>$label)
<label class="block text-sm font-medium">{{ $label }}<input class="cbt-input mt-1" type="number" min="1" required name="{{ $field }}" value="{{ old($field,$scope[$field] ?? '') }}"></label>
@endforeach
<button class="cbt-button cbt-button-primary" type="submit">Tampilkan laporan</button>
</form>
@if($errors->any())<div role="alert" class="rounded-lg border border-red-500 p-3 text-sm text-red-700 dark:text-red-300">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if($unavailable)<p role="status" class="cbt-muted rounded-lg border p-3 text-sm">Laporan belum tersedia atau memerlukan peninjauan.</p>@endif
@if($report)
<section class="space-y-4 rounded-xl border p-5" style="border-color:var(--cbt-border)">
<div class="flex flex-wrap items-center justify-between gap-3">
<h2 class="font-semibold">Hasil ujian resmi</h2>
<a class="cbt-button cbt-button-secondary" href="{{ route('results.report.excel', ['period'=>$scope['period'],'package'=>$scope['package'],'version'=>$scope['version']]) }}">Unduh Excel</a>
</div>
<p>Jumlah peserta: {{ $total }} · Revisi: {{ $report['revision'] }}</p>
<p>Dipublikasikan: {{ $report['published_at'] }} (UTC)</p>
<div class="overflow-x-auto" tabindex="0" role="region" aria-label="Tabel laporan nilai"><table class="w-full text-left text-sm"><thead><tr class="border-b"><th scope="col" class="p-3">No.</th><th scope="col" class="p-3">Nama peserta</th><th scope="col" class="p-3 text-right">Nilai</th></tr></thead><tbody>
@foreach($report['rows'] as $i=>$row)
<tr class="border-b"><td class="p-3">{{ ($page-1)*50+$i+1 }}</td><td class="p-3">{{ $row['name'] }}</td><td class="p-3 text-right tabular-nums">{{ $row['score'] }}</td></tr>
@endforeach
</tbody></table></div>
<nav class="flex flex-wrap items-center gap-4" aria-label="Halaman laporan">
@if($page>1)<a class="cbt-button cbt-button-secondary" href="{{ route('results.report', array_merge($scope,['page'=>$page-1])) }}">Sebelumnya</a>@endif
<span>Halaman {{ $page }} dari {{ max(1,(int)ceil($total/50)) }}</span>
@if($page*50<$total)<a class="cbt-button cbt-button-secondary" href="{{ route('results.report', array_merge($scope,['page'=>$page+1])) }}">Berikutnya</a>@endif
</nav>
</section>
@endif
</div>
@endsection