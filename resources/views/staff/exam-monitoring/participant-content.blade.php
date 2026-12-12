    @php
        $local = fn($v) => $v ? \Illuminate\Support\Carbon::parse($v)->setTimezone($session['timezone'])->format('d/m/Y H:i:s') : '—';
        $eventsLabel = ['fullscreen_exit' => 'Keluar layar penuh', 'visibility_hidden' => 'Halaman tidak terlihat', 'unblock' => 'Akses dibuka kembali', 'manual_block' => 'Pemblokiran oleh petugas'];
        $recoveryLabel = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'expired' => 'Kedaluwarsa', 'superseded' => 'Digantikan'];
    @endphp
    <div class="space-y-5">
        <div>@unless(request()->boolean('panel'))<a class="cbt-muted text-sm" href="{{ route($prefix . 'show', $session['id']) }}">&larr; Monitoring sesi</a>@endunless
            <h1 class="text-2xl font-bold">{{ $row['name'] }}</h1>
            <p class="cbt-muted text-sm">{{ $session['name'] }} · {{ $row['nisn'] ?? $row['participant_number'] ?? '—' }} · {{ $row['class'] }}</p>
        </div>
        <x-ui.card title="Ringkasan peserta">
            <p class="text-sm mt-2">Sinyal koneksi: {{ $row['connection_label'] }} · {{ $local($row['last_seen_at']) }}</p>
            <div class="grid gap-3 md:grid-cols-2">
                <p>Status: <strong>{{ $row['state_label'] }}</strong></p>
                <p>Ujian selesai: {{ $row['completed_exams'] }}/{{ $row['total_exams'] }}</p>
                <p>Akses sesi: {{ $local($admitted_at) }}</p>
                <p>Aktivitas terakhir: {{ $row['last_activity_label'] }}</p>
                <p>Total pelanggaran: {{ $row['violations'] }}</p>
                <p>Akun: {{ $row['account_active'] ? 'Aktif' : 'Nonaktif' }}</p>
            </div>
            <p class="cbt-muted mt-3 text-sm">Waktu tercatat dalam {{ $session['timezone'] }}. Sinyal koneksi berdasarkan laporan terakhir perangkat.</p>
        </x-ui.card>
        <x-ui.card title="Urutan ujian">
            @foreach($row['exams'] as $e)
                <div class="border-b py-4" style="border-color:var(--cbt-border)">
                    <p class="font-semibold">{{ $e['position'] }}. {{ $e['title'] }}</p>
                    <p class="cbt-muted text-sm">{{ $e['status_label'] }} · {{ $e['answered'] }}/{{ $e['total'] }} jawaban ·
                        {{ $e['violations'] }} pelanggaran
                    </p>
                    @if($e['due'])
                    <p class="text-amber-600 text-sm">Menunggu finalisasi</p>@elseif($e['blocked'])
                    <p class="text-red-600 text-sm">Akses diblokir</p>@endif
                    @if($e['remaining_seconds'] !== null)
                    <p class="text-sm">Sisa waktu saat data diambil: {{ $e['remaining_seconds'] }} detik</p>@endif
                    @if($e['submitted_at'])
                    <p class="text-sm">Dikumpulkan: {{ $local($e['submitted_at']) }}</p>@endif
                    @if($e['attempt_id'])
                        <a class="text-sm underline" href="{{ route($securityPrefix . 'show', $e['attempt_id']) }}">Tindakan pengawas dan riwayat lengkap</a>
                    @endif
                    @if($e['extra_minutes'] > 0)
                        <p class="text-sm">Tambahan waktu: {{ $e['extra_minutes'] }} menit</p>
                    @endif
                </div>
            @endforeach
        </x-ui.card>

        <x-ui.card title="Riwayat tambahan waktu">
            @forelse($extensions as $extension)
                @php
                    $exam = collect($row['exams'])->firstWhere(
                        'attempt_id',
                        $extension['attempt_id']
                    );
                @endphp

                <div class="border-b py-3 space-y-1" style="border-color:var(--cbt-border)">

                    <p class="font-semibold text-sm">
                        {{ $exam['title'] ?? 'Ujian' }}
                        — +{{ $extension['minutes'] }} menit
                    </p>

                    <p class="cbt-muted text-sm">
                        Diberikan: {{ $local($extension['at']) }}
                    </p>

                    <p class="text-sm">
                        Alasan: {{ $extension['reason'] }}
                    </p>

                    <p class="text-sm">
                        Batas waktu sebelumnya:
                        {{ $local($extension['before']) }}
                    </p>

                    <p class="text-sm">
                        Batas waktu terbaru:
                        {{ $local($extension['after']) }}
                    </p>

                    <p class="text-sm">
                        Total tambahan waktu:
                        {{ $extension['total_after'] }} menit
                    </p>
                </div>
            @empty
                <p class="cbt-muted text-sm">
                    Belum ada riwayat tambahan waktu.
                </p>
            @endforelse
        </x-ui.card>

        <x-ui.card title="Aktivitas pengawasan terbaru">
            @forelse($events as $e)
                <p class="border-b py-2 text-sm" style="border-color:var(--cbt-border)">{{ $local($e['at']) }} ·
                    {{ $eventsLabel[$e['kind']] ?? 'Aktivitas pengawasan' }} ·
                    {{ $e['counted'] ? 'Dihitung' : 'Tidak menambah pelanggaran' }}
                    @if($e['reason']) ? {{ $e['reason'] }} @endif
                </p>
            @empty<p class="cbt-muted text-sm">Belum ada aktivitas pengawasan.</p>@endforelse
        </x-ui.card>
        <x-ui.card title="Pemulihan akses terbaru">
            @forelse($recoveries as $e)
                <p class="border-b py-2 text-sm" style="border-color:var(--cbt-border)">{{ $local($e['at']) }} ·
                    {{ $recoveryLabel[$e['status']] ?? 'Perlu pemeriksaan' }} @if($e['decided_at']) · Diproses
                    {{ $local($e['decided_at']) }} @endif
                    @if($e['reason']) ? {{ $e['reason'] }} @endif
                </p>
                @if($e['status'] === 'pending')
                    <form method="POST" action="{{ route($recoveryPrefix . 'approve', $e['id']) }}" class="space-y-2 py-2">
                        @csrf
                        <label class="block text-sm">Alasan keputusan
                            <textarea name="reason" class="cbt-input" required maxlength="500"></textarea>
                        </label>
                        <label class="flex gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required> Saya telah memeriksa permintaan ini.</label>
                        <button type="submit" class="cbt-button cbt-button-primary">Setujui Pemindahan Akses</button>
                        <button type="submit" class="cbt-button cbt-button-secondary" formaction="{{ route($recoveryPrefix . 'reject', $e['id']) }}">Tolak Permintaan</button>
                    </form>
                @endif
            @empty<p class="cbt-muted text-sm">Belum ada permintaan pemulihan.</p>@endforelse
        </x-ui.card>
    </div>
