@extends($role === 'admin' ? 'layouts.staff' : 'layouts.student')
@section('title', 'Kartu Peserta - '.auth()->user()->school->displayAppName())
@section('page-title', 'Kartu Peserta')
@section('content')
<div class="space-y-6">
    <h1 class="text-2xl font-bold">Kartu Peserta Ujian</h1>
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
    @if($periodId && $cards !== null)
        @if($role === 'admin')
            <x-ui.card title="Filter Kelas">
                <form method="GET" action="{{ route('admin.exam-cards.index') }}" class="flex flex-wrap items-end gap-3">
                    <input type="hidden" name="period_id" value="{{ $periodId }}">
                    <div class="cbt-field flex-1"><label for="class_id" class="cbt-field-label">Kelas</label>
                    <select id="class_id" name="class_id" class="cbt-input"><option value="">Semua kelas</option>
                        @foreach($classes as $class)<option value="{{ $class->id }}" @selected($classId === (int)$class->id)>{{ $class->grade }}-{{ $class->name }}</option>@endforeach
                    </select></div>
                    <x-ui.button type="submit">Terapkan</x-ui.button>
                </form>
            </x-ui.card>
        @endif
        <x-ui.card title="Daftar Kartu Peserta">
            <p class="mb-3">{{ $period->name }} · {{ $cards->total() }} peserta</p>
            @if($cards->count())
                @if($role === 'admin')
                    <a class="cbt-button cbt-button-primary mb-3" href="{{ route('admin.exam-cards.print', array_filter(['period'=>$periodId,'class_id'=>$classId,'batch'=>$cards->currentPage()])) }}">Cetak kelompok halaman ini ({{ $cards->count() }} peserta)</a>
                    <p class="cbt-muted text-sm mb-3">Untuk mencetak seluruh kelas atau periode, cetak setiap halaman secara berurutan.</p>
                @else
                    <a class="cbt-button cbt-button-primary mb-3" href="{{ route('student.exam-cards.print', $periodId) }}">Cetak Kartu Saya</a>
                @endif
                <x-ui.table><thead><tr><th>Nama</th><th>NISN / Nomor Peserta</th>@if($role === 'admin')<th>Aksi</th>@endif</tr></thead><tbody>
                    @foreach($cards as $card)
                        <tr><td>{{ $card->name }}</td><td>{{ $card->nisn ?? $card->participant_number }}</td>@if($role === 'admin')<td><a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-cards.print', array_filter(['period'=>$periodId,'student'=>$card->id,'class_id'=>$classId])) }}">Cetak</a></td>@endif</tr>
                    @endforeach
                </tbody></x-ui.table>
            @else<p class="cbt-muted">Tidak ada peserta pada halaman ini.</p>@endif
            @if($role === 'admin')
                <div class="flex flex-wrap items-center gap-3 mt-4">
                    @if($cards->currentPage() > 1)<a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-cards.index', array_filter(['period_id'=>$periodId,'class_id'=>$classId,'page'=>max(1,min($cards->lastPage(),$cards->currentPage()-1))])) }}">Sebelumnya</a>@endif
                    <span>Halaman {{ $cards->currentPage() }} / {{ $cards->lastPage() }}</span>
                    @if($cards->hasMorePages())<a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-cards.index', array_filter(['period_id'=>$periodId,'class_id'=>$classId,'page'=>$cards->currentPage()+1])) }}">Berikutnya</a>@endif
                </div>
            @endif
        </x-ui.card>
    @endif
</div>
@endsection
