@extends('layouts.staff')
@section('title', 'Paket Ujian - '.auth()->user()->school->displayAppName())
@section('page-title', 'Paket Ujian')
@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div><h1 class="text-2xl font-bold">Paket Ujian</h1><p class="cbt-muted text-sm">Kelola paket ujian berdasarkan periode dan mata pelajaran.</p></div>
        <div class="flex flex-wrap gap-2"><a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-periods.index') }}">Periode Ujian</a><a class="cbt-button cbt-button-primary" href="{{ route('admin.exam-packages.create') }}">+ Buat Paket</a></div>
    </div>
    <x-ui.card title="Daftar Paket Ujian">
        <form method="GET" action="{{ route('admin.exam-packages.index') }}" class="mb-5 flex flex-wrap items-end gap-3">
            <div class="flex-1 min-w-[180px]"><x-ui.input name="q" label="Pencarian" :value="$q" maxlength="150" placeholder="Nama ujian" /></div>
            <div class="cbt-field"><label for="period_id" class="cbt-field-label">Periode</label><select id="period_id" name="period_id" class="cbt-input"><option value="">Semua Periode</option>@foreach($periods as $period)<option value="{{ $period->id }}" @selected((string)$periodId === (string)$period->id)>{{ $period->name }} ({{ $period->code }})</option>@endforeach</select></div>
            <x-ui.button type="submit">Cari</x-ui.button><a href="{{ route('admin.exam-packages.index') }}" class="cbt-button cbt-button-secondary">Reset</a>
        </form>
        @if($records->isEmpty())
            <x-ui.empty-state title="Belum ada paket ujian" description="Buat paket baru atau sesuaikan filter pencarian." icon="clipboard" />
        @else
            <x-ui.table><thead><tr><th>Nama Ujian</th><th>Periode</th><th>Mata Pelajaran</th><th>Versi</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
                @foreach($records as $package)
                    <tr><td class="font-medium">{{ $package->latestVersion?->title ?? '—' }}</td><td>{{ $package->period->name }}</td><td>{{ $package->subject->name }}</td><td>V{{ $package->latestVersion?->version_number }}</td><td><x-ui.badge :variant="$package->latestVersion?->isDraft() ? 'warning' : 'neutral'">{{ $package->latestVersion?->isDraft() ? 'Draft' : ($package->latestVersion ? 'Dipublikasikan' : 'Tidak tersedia') }}</x-ui.badge></td><td><a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-packages.edit',$package->id) }}">Kelola</a></td></tr>
                @endforeach
            </tbody></x-ui.table>
            <div class="mt-4">{{ $records->links() }}</div>
        @endif
    </x-ui.card>
</div>
@endsection