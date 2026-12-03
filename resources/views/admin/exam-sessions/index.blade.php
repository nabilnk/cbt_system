@extends('layouts.staff')
@section('title','Sesi Ujian - '.auth()->user()->school->displayAppName())
@section('page-title','Sesi Ujian')
@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold">Sesi Ujian</h1><p class="cbt-muted text-sm">Atur jadwal, urutan ujian, peserta, dan pengawas.</p></div>
        <a href="{{ route('admin.exam-sessions.create') }}" class="cbt-button cbt-button-primary">+ Buat Sesi</a>
    </div>
    <x-ui.card title="Daftar Sesi">
        <form method="GET" action="{{ route('admin.exam-sessions.index') }}" class="mb-4 flex flex-wrap items-end gap-3">
            <div class="min-w-[180px] flex-1"><x-ui.input name="q" label="Pencarian" :value="$q" maxlength="150" placeholder="Kode atau nama sesi" /></div>
            <div class="cbt-field"><label class="cbt-field-label" for="filter-period">Periode</label><select class="cbt-input" id="filter-period" name="period_id"><option value="">Semua periode</option>@foreach($periods as $p)<option value="{{ $p->id }}" @selected((string)$periodId===(string)$p->id)>{{ $p->name }}</option>@endforeach</select></div>
            <div class="cbt-field"><label class="cbt-field-label" for="filter-state">Status</label><select class="cbt-input" id="filter-state" name="state"><option value="">Semua status</option>@foreach(['draft'=>'Rencana','scheduled'=>'Terjadwal','cancelled'=>'Dibatalkan'] as $key=>$label)<option value="{{ $key }}" @selected($state===$key)>{{ $label }}</option>@endforeach</select></div>
            <x-ui.button type="submit">Cari</x-ui.button><a href="{{ route('admin.exam-sessions.index') }}" class="cbt-button cbt-button-secondary">Reset</a>
        </form>
        @if($records->isEmpty())
            <x-ui.empty-state title="Belum ada sesi" description="Buat sesi ujian atau sesuaikan pencarian." icon="clock" />
        @else
            <x-ui.table><thead><tr><th>Sesi</th><th>Jadwal</th><th>Ujian</th><th>Peserta</th><th>Pengawas</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
                @foreach($records as $s)
                    <tr><td><strong>{{ $s->name }}</strong><br><span class="cbt-muted text-xs">{{ $s->code }} · {{ $s->period->name }}</span></td>
                        <td>{{ $s->starts_at->setTimezone($s->timezone)->format('d/m/Y H:i') }}<br>{{ $s->ends_at->setTimezone($s->timezone)->format('d/m/Y H:i') }}<br><span class="cbt-muted text-xs">{{ $s->timezone }}</span></td>
                        <td>{{ $s->exams_count }}</td><td>{{ $s->participants_count }}</td><td>{{ $s->supervisors_count }}</td>
                        <td><x-ui.badge variant="neutral">{{ ['draft'=>'Rencana','scheduled'=>'Terjadwal','cancelled'=>'Dibatalkan'][$s->status] }}</x-ui.badge></td>
                        <td><a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-sessions.edit',$s->id) }}">Kelola</a></td></tr>
                @endforeach
            </tbody></x-ui.table>
            <div class="mt-4">{{ $records->links() }}</div>
        @endif
    </x-ui.card>
</div>
@endsection