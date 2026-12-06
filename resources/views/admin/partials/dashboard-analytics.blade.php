@php($analytics = app(\App\Services\Diagnostics\AdminDashboardAnalytics::class)->summarize(auth()->user()))
<section class="space-y-4" aria-labelledby="analytics-title">
    <h2 id="analytics-title" class="text-xl font-semibold">Ringkasan Ujian</h2>
    <p class="cbt-muted text-sm">Ringkasan seluruh periode yang tercatat.</p>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach(['questions'=>'Bank Soal','periods'=>'Periode Ujian','packages'=>'Paket Ujian','sessions'=>'Sesi Ujian','published_versions'=>'Versi Ujian Pernah Dipublikasikan'] as $key => $label)
            <x-ui.card>
                <p class="cbt-muted text-sm">{{ $label }}</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums">{{ number_format($analytics[$key], 0, ',', '.') }}</p>
            </x-ui.card>
        @endforeach
    </div>
    <div class="grid gap-4 lg:grid-cols-2">
        <x-ui.card title="Status Sesi Ujian">
            <div class="space-y-3">
                @foreach($analytics['session_status'] as $label => $count)
                    @php($percent = $analytics['sessions'] ? 100 * $count / $analytics['sessions'] : 0)
                    <div>
                        <div class="flex justify-between gap-2 text-sm"><span>{{ $label }}</span><span>{{ $count }}</span></div>
                        <progress class="mt-1 block h-3 w-full accent-blue-600" max="100" value="{{ $percent }}" aria-label="{{ $label }}"></progress>
                    </div>
                @endforeach
            </div>
        </x-ui.card>
        <x-ui.card title="Penyelesaian Ujian">
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-2"><dt>Total pengerjaan tercatat</dt><dd>{{ $analytics['attempts'] }}</dd></div>
                <div class="flex justify-between gap-2"><dt>Sedang ujian utama</dt><dd>{{ $analytics['in_progress'] }}</dd></div>
                <div class="flex justify-between gap-2"><dt>Terkumpul</dt><dd>{{ $analytics['submitted'] }}</dd></div>
            </dl>
            @if($analytics['completion_percent'] !== null)
                <p class="mt-4 font-semibold">{{ number_format($analytics['completion_percent'], 1, ',', '.') }}% terkumpul</p>
                <progress class="mt-1 block h-3 w-full accent-blue-600" max="100" value="{{ $analytics['completion_percent'] }}" aria-label="Persentase pengerjaan terkumpul"></progress>
            @else
                <p class="cbt-muted mt-4 text-sm">Belum ada pengerjaan tercatat.</p>
            @endif
            <p class="cbt-muted mt-2 text-xs">Berdasarkan pengerjaan tercatat, bukan jumlah siswa unik.</p>
        </x-ui.card>
    </div>
    <x-ui.card title="Akses Cepat">
        <div class="flex flex-wrap gap-2">
            <a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-sessions.index') }}">Sesi Ujian</a>
            <a class="cbt-button cbt-button-secondary" href="{{ route('results.report') }}">Laporan Nilai</a>
            <a class="cbt-button cbt-button-secondary" href="{{ route('results.analysis') }}">Analisis Jawaban</a>
        </div>
    </x-ui.card>
</section>