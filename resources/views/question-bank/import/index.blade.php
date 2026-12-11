@extends('layouts.staff')
@section('title', 'Import Bank Soal - '.auth()->user()->school->displayAppName())
@section('page-title', 'Import Bank Soal')
@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div><h1 class="text-2xl font-bold tracking-tight">Import Bank Soal</h1><p class="cbt-muted mt-1 text-sm">Unggah dokumen untuk membuat beberapa draft soal sekaligus.</p></div>
        <a href="{{ route($routePrefix.'.index') }}" class="cbt-button cbt-button-secondary">Kembali ke Bank Soal</a>
    </div>
    <div class="grid items-start gap-6 lg:grid-cols-2">
        <x-ui.card title="1. Unduh dan Isi Template">
            <p class="cbt-muted mb-4 text-sm">Pilih Excel untuk mengisi lembar kerja atau Word untuk mengetik naskah ujian.</p>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route($routePrefix.'.import.template', 'xlsx') }}" class="cbt-button cbt-button-secondary">Unduh Excel</a>
                <a href="{{ route($routePrefix.'.import.template', ['format' => 'docx', 'versi' => 'kosong']) }}" class="cbt-button cbt-button-secondary">Unduh Word Kosong</a>
                <a href="{{ route($routePrefix.'.import.template', 'docx') }}" class="cbt-button cbt-button-secondary">Unduh Contoh Word</a>
            </div>
            <div class="mt-4 space-y-2 text-sm">
                <p><strong>Excel.</strong> Isi lembar Bank Soal dan gunakan No yang sama pada Rincian. Petunjuk dan contoh tersedia dalam file.</p>
                <p><strong>Word.</strong> Gunakan contoh sebagai panduan. Ketik nomor soal dan label Jenis Soal pada paragraf tersendiri setelah teks soal. Jika memakai dokumen contoh, hapus penandanya dan ganti semua soal sebelum unggah.</p>
                <p><strong>Gambar.</strong> Tempatkan sudut kiri atas gambar Excel pada sel Soal di kolom C. Di Word, sisipkan sebagai In Line with Text pada paragraf soal. Maksimal 10 gambar dengan total 2 MB.</p>
            </div>
            <details class="mt-4 text-sm">
                <summary class="cursor-pointer font-medium">Template lanjutan</summary>
                <p class="cbt-muted mt-2">Gunakan format lama untuk gambar pada pilihan, pasangan, atau bacaan bersama sesuai posisi yang didukung.</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach (['xlsx' => 'Excel', 'docx' => 'Word'] as $format => $label)
                        <a href="{{ route($routePrefix.'.import.template', ['format' => $format, 'versi' => 'lanjutan']) }}" class="cbt-button cbt-button-secondary">{{ $label }} Lanjutan</a>
                    @endforeach
                </div>
            </details>
        </x-ui.card>
        <x-ui.card title="2. Unggah dan Periksa">
            @if ($subjects->isEmpty())
                <x-ui.empty-state title="Mata pelajaran tidak tersedia" description="Periksa mata pelajaran aktif dan penugasan Anda." icon="book" />
            @else
                <form method="POST" enctype="multipart/form-data" action="{{ route($routePrefix.'.import.preview') }}" class="space-y-4">
                    @csrf
                    <div class="cbt-field">
                        <label for="subject_id" class="cbt-field-label">Mata Pelajaran</label>
                        <select id="subject_id" name="subject_id" class="cbt-input w-full" required>
                            <option value="">Pilih Mata Pelajaran</option>
                            @foreach ($subjects as $subject)<option value="{{ $subject->id }}">{{ $subject->code }} — {{ $subject->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="cbt-field">
                        <label for="file" class="cbt-field-label">File Excel / Word</label>
                        <input id="file" name="file" type="file" accept=".xlsx,.docx" class="cbt-input w-full" required>
                        <p class="cbt-muted text-xs">XLSX atau DOCX, maksimal 5 MB dan 25 soal per file.</p>
                    </div>
                    <div class="flex justify-end"><x-ui.button type="submit">Periksa Dokumen</x-ui.button></div>
                </form>
            @endif
        </x-ui.card>
    </div>
    <x-ui.card title="Riwayat Import">
        @if ($history->isEmpty())
            <x-ui.empty-state title="Belum ada riwayat import" description="Dokumen yang berhasil diimpor akan tercatat di sini." icon="library" />
        @else
            <x-ui.table><thead><tr><th>Tanggal</th><th>Mata Pelajaran</th><th>Format</th><th>Jumlah Soal</th><th>Pengguna</th></tr></thead><tbody>
                @foreach ($history as $row)
                    <tr><td>{{ \Illuminate\Support\Carbon::parse($row->created_at, 'UTC')->setTimezone(auth()->user()->school->timezone)->format('d/m/Y H:i') }}</td>
                        <td>{{ $row->subject_name }}</td><td>{{ strtoupper($row->format) }}</td><td>{{ $row->question_count }}</td><td>{{ $row->actor_name }}</td></tr>
                @endforeach
            </tbody></x-ui.table>
            <x-ui.pagination :paginator="$history" />
        @endif
    </x-ui.card>
</div>
@endsection
