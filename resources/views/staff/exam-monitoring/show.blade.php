@extends('layouts.staff')
@section('title','Monitoring Ujian - '.auth()->user()->school->displayAppName())
@section('page-title','Monitoring Ujian')
@section('content')
<div class="space-y-5" x-data="examMonitor(@js($snapshot), @js(route($prefix.'poll',$snapshot['session']['id'])))"
    @visibilitychange.document="visibilityChanged()">
    <h1 class="text-2xl font-bold">Monitoring Ujian</h1>
    <div class="flex flex-wrap items-end gap-3">
        <label class="block text-sm">Sesi ujian
            <select class="cbt-input" @change="selectSession($event.target.value, Number($event.target.selectedOptions[0].dataset.session))">
                @unless($sessions->contains('id',$snapshot['session']['id']))
                    <option value="{{ route($prefix.'poll',$snapshot['session']['id']) }}" data-session="{{ $snapshot['session']['id'] }}" selected>{{ $snapshot['session']['name'] }}</option>
                @endunless
                @foreach($sessions as $session)
                    <option value="{{ route($prefix.'poll',$session->id) }}" data-session="{{ $session->id }}" @selected($session->id===$snapshot['session']['id'])>{{ $session->name }} · {{ $session->code }}</option>
                @endforeach
            </select>
        </label>
        <a class="cbt-button cbt-button-secondary" href="{{ route($prefix.'index') }}">Semua sesi</a>
    </div>

    <x-ui.card title="Peserta sesi">
        <form class="mb-4 flex flex-wrap items-end gap-3" @submit.prevent="applyFilters()">
            <label class="text-sm">Cari peserta
                <input class="cbt-input" type="search" maxlength="100" placeholder="Nama, NISN atau nomor peserta" x-model="search">
            </label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="violations"> Ada pelanggaran</label>
            <button type="submit" class="cbt-button cbt-button-secondary">Terapkan</button>
        </form>
        <div class="mb-3 flex flex-wrap items-center gap-3 text-sm cbt-muted">
            <span role="status" x-text="notice" :class="stale || denied ? 'text-amber-600 dark:text-amber-400' : ''"></span>
            <span x-show="snapshot">Pembaruan terakhir <span x-text="localTime(snapshot?.server_now)"></span></span>
            <button type="button" class="cbt-button cbt-button-secondary" @click="refresh()" :disabled="busy || denied">Perbarui</button>
        </div>
        <p class="mb-2 text-sm" role="status" x-text="actionNotice"></p>
        <div class="overflow-x-auto" x-show="snapshot">
            <x-ui.table>
                <thead><tr><th>Peserta</th><th>Status</th><th>Jawaban</th><th>Sisa waktu</th><th>Pelanggaran</th><th>Sinyal koneksi</th><th>Aksi</th></tr></thead>
                <tbody>
                    <template x-for="row in (snapshot?.rows ?? [])" :key="row.student_id">
                        <tr>
                            <td><p class="font-semibold" x-text="row.name"></p><p class="cbt-muted text-xs" x-text="[row.nisn ?? row.participant_number, row.class].filter(Boolean).join(' · ')"></p></td>
                            <td>
                                <p x-text="row.state_label"></p>
                                <p class="cbt-muted text-xs" x-text="row.current?.title"></p>
                                <p class="text-xs text-amber-700 dark:text-amber-400" x-show="row.pending_recovery">Permintaan pemulihan</p>
                            </td>
                            <td x-text="row.current ? row.current.answered + ' / ' + row.current.total : row.completed_exams + ' / ' + row.total_exams + ' ujian'"></td>
                            <td class="tabular-nums" x-text="clock(row.current?.remaining_seconds)"></td>
                            <td><p x-text="row.violations"></p><p class="cbt-muted text-xs" x-text="row.last_violation"></p></td>
                            <td x-text="row.connection_label"></td>
                            <td class="space-y-1">
                                <button type="button" class="cbt-button cbt-button-secondary" @click="openDetail(row.detail_url)">Detail</button>
                                <button type="button" class="cbt-button cbt-button-primary" x-show="row.unblock_url" @click="openUnblock(row)">Buka Blokir</button>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="snapshot?.rows.length === 0"><td colspan="7">Tidak ada peserta yang cocok.</td></tr>
                </tbody>
            </x-ui.table>
        </div>
        <div class="mt-4 flex flex-wrap items-center gap-3" x-show="snapshot">
            <button type="button" class="cbt-button cbt-button-secondary" @click="goToPage(snapshot.page-1)" :disabled="!snapshot || snapshot.page <= 1">Sebelumnya</button>
            <span class="cbt-muted text-sm" x-text="snapshot ? 'Halaman ' + snapshot.page + ' dari ' + snapshot.last_page + ' · ' + snapshot.total + ' peserta' : ''"></span>
            <button type="button" class="cbt-button cbt-button-secondary" @click="goToPage(snapshot.page+1)" :disabled="!snapshot || snapshot.page >= snapshot.last_page">Berikutnya</button>
        </div>
    </x-ui.card>
    <x-ui.overlay-dialog title="Detail Peserta" label-id="monitor-detail-title" x-ref="detailDialog" @close="clearDetail()">
        <p class="text-sm" role="status" x-show="detailLoading">Memuat detail peserta…</p>
        <p class="text-sm text-red-600" role="alert" x-show="detailError" x-text="detailError"></p>
        <div x-html="detailHtml" @submit.prevent="submitAction($event, true)"></div>
    </x-ui.overlay-dialog>
    <x-ui.overlay-dialog title="Buka Blokir" label-id="monitor-unblock-title" x-ref="unblockDialog">
        <p class="mb-3 text-sm">Buka kembali akses <strong x-text="unblockRow?.name"></strong>. Waktu ujian tetap berjalan.</p>
        <form method="POST" :action="unblockRow?.unblock_url" x-ref="unblockForm" @submit.prevent="submitAction($event, false)" class="space-y-3">
            @csrf
            <input type="hidden" name="epoch" :value="unblockRow?.current.security_epoch">
            <label class="block text-sm">Alasan pembukaan blokir<textarea name="reason" class="cbt-input" required maxlength="500"></textarea></label>
            <label class="flex gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required> Saya telah memeriksa kondisi peserta.</label>
            <p class="text-sm text-red-600" role="alert" x-show="unblockError" x-text="unblockError"></p>
            <button type="submit" class="cbt-button cbt-button-primary" :disabled="actionBusy">Buka Blokir</button>
        </form>
    </x-ui.overlay-dialog>
</div>
@endsection
