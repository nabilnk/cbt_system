@extends($role === 'admin' ? 'layouts.staff' : 'layouts.student')
@section('title', 'Kartu Peserta - '.auth()->user()->school->displayAppName())
@section('page-title', 'Kartu Peserta')
@section('content')
<div class="space-y-6">
    <div><h1 class="text-2xl font-bold">Kartu Peserta Ujian</h1><p class="cbt-muted text-sm">Pilih periode untuk melihat kartu dan jadwal ujian.</p></div>
    <x-ui.card title="Periode Ujian">
        <form method="GET" action="{{ route($role.'.exam-cards.index') }}" class="flex flex-wrap items-end gap-3">
            <div class="cbt-field flex-1"><label for="period_id" class="cbt-field-label">Periode</label>
                <select id="period_id" name="period_id" class="cbt-input" required>
                    <option value="">Pilih periode ujian</option>
                    @foreach($periods as $p)<option value="{{ $p->id }}" @selected($periodId === (int)$p->id)>{{ $p->name }} ({{ $p->starts_on }} – {{ $p->ends_on }})</option>@endforeach
                </select>
            </div>
            <x-ui.button type="submit">Tampilkan</x-ui.button>
        </form>
        @if($periods->isEmpty())<p class="cbt-muted mt-4">Belum ada kepesertaan pada sesi terjadwal.</p>@endif
    </x-ui.card>
    @if($periodId && $cards->isNotEmpty())
        <x-ui.card title="Daftar Kartu Peserta">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <p>{{ $period->name }} · {{ $cards->count() }} peserta</p>
                <a class="cbt-button cbt-button-primary" href="{{ route($role.'.exam-cards.print', $periodId) }}">{{ $role === 'admin' ? 'Cetak Semua' : 'Cetak Kartu Saya' }}</a>
            </div>
            <x-ui.table><thead><tr><th>Nama</th><th>NISN</th><th>Jumlah Sesi</th>@if($role === 'admin')<th>Aksi</th>@endif</tr></thead><tbody>
                @foreach($cards as $card)
                    <tr><td>{{ $card['name'] }}</td><td>{{ $card['nisn'] }}</td><td>{{ count($card['sessions']) }}</td>
                        @if($role === 'admin')<td><a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-cards.print', ['period'=>$periodId, 'student'=>$card['id']]) }}">Cetak</a></td>@endif
                    </tr>
                @endforeach
            </tbody></x-ui.table>
        </x-ui.card>
    @endif
</div>
@endsection