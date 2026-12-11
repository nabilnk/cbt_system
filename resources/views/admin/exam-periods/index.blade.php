@extends('layouts.staff')
@section('title', 'Periode Ujian - '.auth()->user()->school->displayAppName())
@section('page-title', 'Periode Ujian')
@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div><h1 class="text-2xl font-bold">Periode Ujian</h1><p class="cbt-muted text-sm">Kelola kelompok dan rentang pelaksanaan ujian.</p></div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.exam-packages.index') }}" class="cbt-button cbt-button-secondary">Paket Ujian</a>
            <a href="{{ route('admin.exam-periods.create') }}" class="cbt-button cbt-button-primary">+ Tambah Periode</a>
        </div>
    </div>
    <x-ui.card title="Daftar Periode">
        <form method="GET" action="{{ route('admin.exam-periods.index') }}" class="mb-5 flex flex-wrap items-end gap-3">
            <div class="min-w-[180px] flex-1"><x-ui.input name="q" label="Pencarian" :value="$q" maxlength="150" placeholder="Nama atau kode periode" /></div>
            <div class="cbt-field"><label for="period-state" class="cbt-field-label">Status</label><select id="period-state" name="state" class="cbt-input"><option value="open" @selected($state === 'open')>Tersedia</option><option value="archived" @selected($state === 'archived')>Diarsipkan</option></select></div>
            <x-ui.button type="submit">Cari</x-ui.button>
            <a href="{{ route('admin.exam-periods.index') }}" class="cbt-button cbt-button-secondary">Reset</a>
        </form>
        @if($records->isEmpty())
            <x-ui.empty-state title="Belum ada periode" description="Tambahkan periode ujian atau sesuaikan pencarian." icon="calendar" />
        @else
            <x-ui.table>
                <thead><tr><th>Kode / Nama</th><th>Tahun / Semester</th><th>Rentang tanggal</th><th>Paket</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                @foreach($records as $period)
                    <tr>
                        <td><div class="font-semibold">{{ $period->name }}</div><span class="cbt-muted text-xs">{{ $period->code }}</span></td>
                        <td>
                            @if($period->isIndependent())
                                Independen
                            @else
                                {{ $period->academicYear->label }}<br><span class="cbt-muted text-xs">{{ $period->semester->number === 1 ? 'Ganjil' : 'Genap' }}</span>
                            @endif
                        </td>
                        <td>{{ $period->starts_on->format('d/m/Y') }} – {{ $period->ends_on->format('d/m/Y') }}</td>
                        <td>{{ $period->packages_count }}</td>
                        <td><x-ui.badge :variant="$period->isArchived() ? 'neutral' : 'success'">{{ $period->isArchived() ? 'Diarsipkan' : 'Tersedia' }}</x-ui.badge></td>
                        <td><a href="{{ route('admin.exam-periods.edit',$period->id) }}" class="cbt-button cbt-button-secondary">Kelola</a></td>
                    </tr>
                @endforeach
                </tbody>
            </x-ui.table>
            <div class="mt-4">{{ $records->links() }}</div>
        @endif
    </x-ui.card>
</div>
@endsection
