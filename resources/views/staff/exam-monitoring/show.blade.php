@extends('layouts.staff')
@section('title','Monitoring Sesi - '.auth()->user()->school->displayAppName())
@section('page-title','Monitoring Sesi')
@section('content')
<div class="space-y-5" x-data="examMonitor(@js($snapshot), @js(route($prefix.'poll', ['session'=>$snapshot['session']['id'],'page'=>$snapshot['page']])))">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><a class="cbt-muted text-sm" href="{{ route($prefix.'index') }}">&larr; Daftar sesi</a>
            <h1 class="text-2xl font-bold">{{ $snapshot['session']['name'] }}</h1><p class="cbt-muted text-sm">{{ $snapshot['session']['code'] }} · {{ $snapshot['session']['timezone'] }}</p></div>
        <button type="button" class="cbt-button cbt-button-secondary" x-on:click="refresh()" x-bind:disabled="busy || denied">Perbarui</button>
    </div>
    <p class="text-sm" role="status" x-text="notice" :class="stale || denied ? 'text-amber-600 dark:text-amber-400' : 'cbt-muted'"></p>
    <noscript><p>Aktifkan JavaScript untuk pembaruan monitoring.</p></noscript>
    <template x-if="snapshot && !denied">
        <div class="space-y-5">
            <div class="flex flex-wrap gap-3 text-sm cbt-muted">
                <span x-text="windowLabel(snapshot.window)"></span><span>· Data per <span x-text="localTime(snapshot.server_now)"></span></span>
                <span>· Pembaruan berkala saat halaman terlihat.</span>
            </div>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
                <x-ui.card title="Total peserta"><p class="text-2xl font-bold" x-text="snapshot.total"></p></x-ui.card>
                @foreach($labels as $key=>$label)
                    <x-ui.card :title="$label"><p class="text-2xl font-bold" x-text="snapshot.summary[@js($key)] ?? 0"></p></x-ui.card>
                @endforeach
            </div>
            <x-ui.card title="Progres peserta">
                <p class="cbt-muted mb-4 text-sm">Sisa waktu berdasarkan snapshot server. Aktivitas terakhir mencakup perubahan yang tercatat, termasuk tindakan petugas. Tidak menSinyal komunikasi bukan bukti kondisi fisik perangkat.</p>
                <div class="overflow-x-auto">
                    <x-ui.table>
                        <thead><tr><th>Peserta</th><th>Status</th><th>Ujian saat ini</th><th>Jawaban</th><th>Sisa waktu</th><th>Pelanggaran</th><th>Aktivitas terakhir</th><th>Sinyal koneksi</th><th>Aksi</th></tr></thead>
                        <tbody>
                            <template x-for="row in snapshot.rows" :key="row.student_id">
                                <tr>
                                    <td><p class="font-semibold" x-text="row.name"></p><p class="cbt-muted text-xs" x-text="(row.nisn ?? row.participant_number ?? '—')+' · '+row.class"></p></td>
                                    <td><p x-text="row.state_label" :class="row.state==='blocked'?'text-red-600 dark:text-red-400':row.state==='completed'?'text-green-600 dark:text-green-400':''"></p><p class="cbt-muted text-xs" x-text="row.account_active?(row.admitted?'Sudah akses':'Belum akses'):'Akun nonaktif'"></p></td>
                                    <td><p x-text="row.current?.title ?? '—'"></p><p class="cbt-muted text-xs" x-text="row.completed_exams+' / '+row.total_exams+' ujian selesai'"></p></td>
                                    <td><p x-text="row.current?row.current.answered+' / '+row.current.total:'—'"></p><p class="cbt-muted text-xs" x-text="row.current && row.current.flagged?row.current.flagged+' ragu-ragu':''"></p></td>
                                    <td class="tabular-nums" x-text="clock(row.current?.remaining_seconds)"></td>
                                    <td x-text="row.violations"></td><td x-text="row.last_activity_label"></td>
                                    <td><p x-text="row.connection_label" :class="row.connection==='stale'?'text-amber-600 dark:text-amber-400':''"></p></td>
                                    <td><a class="cbt-button cbt-button-secondary" :href="row.detail_url">Detail</a></td>
                                </tr>
                            </template>
                            <tr x-show="snapshot.rows.length===0"><td colspan="9" class="cbt-muted">Belum ada peserta.</td></tr>
                        </tbody>
                    </x-ui.table>
                </div>
                <div class="mt-4 flex items-center gap-3">
                    @if($snapshot['page']>1)<a class="cbt-button cbt-button-secondary" href="{{ route($prefix.'show',['session'=>$snapshot['session']['id'],'page'=>$snapshot['page']-1]) }}">Sebelumnya</a>@endif
                    <span class="cbt-muted text-sm">Halaman {{ $snapshot['page'] }} dari {{ $snapshot['last_page'] }}</span>
                    @if($snapshot['page']<$snapshot['last_page'])<a class="cbt-button cbt-button-secondary" href="{{ route($prefix.'show',['session'=>$snapshot['session']['id'],'page'=>$snapshot['page']+1]) }}">Berikutnya</a>@endif
                </div>
            </x-ui.card>
        </div>
    </template>
</div>
@endsection
