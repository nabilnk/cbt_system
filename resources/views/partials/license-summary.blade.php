@php
    $status = $summary['status'];

    $variant = match ($status) {
        'active' => 'success',
        'expired' => 'danger',
        default => 'warning',
    };

    $limit = $summary['student_limit'];
    $used = $summary['students_used'];

    $percentage = $limit > 0
        ? min(100, ($used / $limit) * 100)
        : 0;
@endphp

<x-ui.card>

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">

        <div class="flex items-center gap-3">

            <div class="rounded-xl bg-indigo-500/10 p-3">

                <x-icon
                    name="shield"
                    class="text-indigo-500"
                    :size="23"
                />

            </div>

            <div>

                <h2 class="font-semibold">
                    Informasi Lisensi
                </h2>

                <p class="cbt-muted mt-1 text-xs">
                    Masa aktif dan kapasitas aplikasi
                </p>

            </div>

        </div>

        <x-ui.badge :variant="$variant">
            {{ $summary['label'] }}
        </x-ui.badge>

    </div>

    <div class="grid gap-6 sm:grid-cols-2">

        <div>

            <p class="cbt-muted text-sm">
                Masa aktif tersisa
            </p>

            <p class="mt-2 text-3xl font-bold tracking-tight">

                {{ $summary['remaining_days'] }}

                <span class="cbt-muted text-sm font-normal">
                    hari
                </span>

            </p>

            <p class="cbt-muted mt-2 text-xs">

                Berlaku sampai:

                {{ $summary['expires_on']
                    ? \Carbon\Carbon::parse(
                        $summary['expires_on']
                    )->format('d/m/Y')
                    : '-' }}

            </p>

            @if ($status === 'active')
                <p class="cbt-muted mt-1 text-xs">
                    Termasuk hari ini.
                </p>
            @endif

        </div>

        <div>

            <p class="cbt-muted text-sm">
                Kuota siswa
            </p>

            <p class="mt-2 text-3xl font-bold tracking-tight">

                {{ number_format($used, 0, ',', '.') }}

                <span class="cbt-muted text-base font-normal">
                    /
                    {{ $limit === null
                        ? '-'
                        : number_format($limit, 0, ',', '.') }}
                </span>

            </p>

            <div
                class="mt-3 h-2 overflow-hidden rounded-full bg-slate-400/20"
                role="progressbar"
                aria-label="Penggunaan kuota siswa"
                aria-valuemin="0"
                aria-valuemax="100"
                aria-valuenow="{{ round($percentage) }}"
            >

                <div
                    class="h-full rounded-full
                           {{ $limit !== null && $used >= $limit
                               ? 'bg-red-500'
                               : 'bg-indigo-500' }}"
                    style="width: {{ $percentage }}%"
                ></div>

            </div>

            <p class="cbt-muted mt-2 text-xs">

                {{ number_format(
                    $summary['available_slots'],
                    0,
                    ',',
                    '.'
                ) }} kuota tersedia

            </p>

        </div>

    </div>

    @if ($status !== 'active')

        <div class="mt-5 rounded-lg bg-amber-500/10 p-3 text-sm
                    text-amber-700">

            <span style="color: var(--cbt-warning)">

                Hubungi operator sistem untuk
                mengaktifkan atau memperpanjang lisensi.

            </span>

        </div>

    @endif

    <div class="mt-5 flex items-center gap-2 border-t pt-4"
         style="border-color: var(--cbt-border)">

        <x-icon name="shield" :size="16" />

        <p class="cbt-muted text-xs">
            Lisensi hanya dapat diubah oleh operator sistem.
        </p>

    </div>

</x-ui.card>