@extends('layouts.staff')
@section('title','Publikasi Hasil - '.auth()->user()->school->displayAppName())
@section('page-title','Publikasi Hasil')
@section('content')
<div class="space-y-6 min-w-0">
    <div><h1 class="text-2xl font-bold">Publikasi Hasil</h1>
        <p class="cbt-muted text-sm">Kelola penghitungan nilai, publikasi hasil, dan riwayat hasil ujian.</p></div>
    @if($errors->any())
        <div role="alert" class="rounded-lg border border-red-500 p-3 text-sm">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
    @endif
    @include('results.partials.scope-selector')
    @if($chosen)
        <x-ui.card title="Ujian terpilih">
            <p class="font-semibold">{{ $chosen['period_name'] }} / {{ $chosen['package_name'] }} / Versi {{ $chosen['version_number'] }}</p>
            <p class="cbt-muted text-sm mb-4">Aksi berikut berlaku untuk ujian terpilih di atas. Terapkan pilihan terlebih dahulu jika ingin mengganti ujian.</p>
            <form method="POST" action="{{ route('results.publication.preview') }}" class="flex flex-wrap gap-2">
                @csrf
                @foreach(['period','package','version'] as $field)<input type="hidden" name="{{ $field }}" value="{{ $chosen[$field] }}">@endforeach
                @unless(($publicationMode ?? 'manual') === 'automatic')
                    <button class="cbt-button cbt-button-primary" type="submit">Periksa kesiapan</button>
                @endunless
                <button class="cbt-button cbt-button-secondary" type="submit" formaction="{{ route('results.publication.history') }}">Riwayat publikasi</button>
                <a class="cbt-button cbt-button-secondary" href="{{ route('results.report', array_intersect_key($chosen,array_flip(['period','package','version']))) }}">Laporan nilai</a>
            </form>
        </x-ui.card>
        @if(($publicationMode ?? 'manual') === 'cohort')
            <x-ui.card title="Kelompok Penilaian">
                @if($cohortClosed)
                    <p>Kelompok ditutup. Hasil tersedia setelah semua ujian dan koreksi selesai.</p>
                @else
                    <form method="POST" action="{{ route('results.publication.close') }}" class="space-y-3">
                        @csrf
                        @foreach(['period','package','version'] as $field)<input type="hidden" name="{{ $field }}" value="{{ $chosen[$field] }}">@endforeach
                        <label class="flex items-center gap-2"><input type="checkbox" name="confirm" value="1" required> Saya sudah memeriksa daftar peserta kelompok.</label>
                        <x-ui.button type="submit">Tutup Kelompok</x-ui.button>
                    </form>
                @endif
            </x-ui.card>
        @endif
        @if($preview)
            <x-ui.card title="Ringkasan kesiapan">
                <p class="text-3xl font-bold tabular-nums">{{ $preview['count'] }}</p>
                <p class="cbt-muted text-sm">Hasil peserta siap diperiksa untuk publikasi.</p>
                @if($preview['previous_id'] && !$preview['changed'])
                    <p role="status" class="mt-4">Hasil ini sudah dipublikasikan dan tidak berubah.</p>
                @else
                    <form method="POST" action="{{ route('results.publication.publish') }}" class="space-y-4 mt-4">
                        @csrf
                        @foreach(['period','package','version'] as $field)<input type="hidden" name="{{ $field }}" value="{{ $scope[$field] }}">@endforeach
                        <input type="hidden" name="fingerprint" value="{{ $preview['fingerprint'] }}">
                        @if($preview['changed'])
                            <input type="hidden" name="previous_id" value="{{ $preview['previous_id'] }}">
                            <label class="block">Alasan publikasi ulang<textarea class="cbt-input mt-1" name="reason" required minlength="5" maxlength="500"></textarea></label>
                        @endif
                        <label class="flex items-start gap-2"><input type="checkbox" name="confirm" value="1" required> Saya mengonfirmasi publikasi hasil ujian ini.</label>
                        <p class="cbt-muted text-sm">Hasil dapat dilihat peserta jika pengaturan ujian mengizinkan.</p>
                        <button class="cbt-button cbt-button-primary" type="submit">{{ $preview['changed'] ? 'Publikasikan ulang' : 'Publikasikan hasil' }}</button>
                    </form>
                @endif
            </x-ui.card>
        @endif
        @unless(($publicationMode ?? 'manual') === 'automatic')
        <x-ui.card title="Hitung ulang nilai">
            <p class="cbt-muted text-sm mb-4">Hitung nilai setelah seluruh sesi terkait selesai dan jawaban telah dikoreksi. Penghitungan tidak otomatis memublikasikan hasil. Periksa kesiapan kembali setelah selesai.</p>
            <form method="POST" action="{{ route('results.publication.recalculate') }}" class="space-y-4">
                @csrf
                @foreach(['period','package','version'] as $field)<input type="hidden" name="{{ $field }}" value="{{ $chosen[$field] }}">@endforeach
                <label class="flex items-start gap-2"><input type="checkbox" name="confirm" value="1" required> Saya mengonfirmasi penghitungan ulang untuk ujian terpilih.</label>
                <button class="cbt-button cbt-button-secondary" type="submit">Hitung ulang</button>
            </form>
        </x-ui.card>
        @endunless
    @else
        <p class="cbt-muted text-sm">Lengkapi dan terapkan pilihan ujian untuk menampilkan aksi.</p>
    @endif
</div>
@endsection
