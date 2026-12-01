@extends('layouts.staff')

@section('title', 'Import Siswa - '.auth()->user()->school->displayAppName())
@section('page-title', 'Siswa')

@section('content')

<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">Import Siswa</h1>
            <p class="cbt-muted mt-1 text-sm">
                Tambahkan banyak akun siswa melalui Excel.
            </p>
        </div>

        <a href="{{ route('admin.students.index') }}"
           class="cbt-button cbt-button-secondary">
            Kembali
        </a>
    </div>

    @include('partials.license-summary', [
        'summary' => $license,
    ])

    <div class="grid items-start gap-6 xl:grid-cols-2">

        <x-ui.card title="1. Download dan Isi Template">

            <div class="space-y-4">

                <a href="{{ route('admin.students.import.template') }}"
                   class="cbt-button cbt-button-primary">
                    Download Template Excel
                </a>

                <ol class="cbt-muted list-decimal space-y-2 pl-5 text-sm">
                    <li>Gunakan file template XLSX yang disediakan.</li>
                    <li>Isi NISN sebagai teks dengan tepat 10 digit.</li>
                    <li>Isi jenis kelamin menggunakan L atau P.</li>
                    <li>Gunakan nama kelas sesuai daftar yang tersedia.</li>
                    <li>Maksimal 50 siswa per file, tanpa formula.</li>
                </ol>

                <x-ui.table>
                    <thead>
                        <tr>
                            <th>nisn</th>
                            <th>nama</th>
                            <th>jenis_kelamin</th>
                            <th>kelas</th>
                        </tr>
                    </thead>

                    <tbody>
                        <tr>
                            <td>0012345678</td>
                            <td>Siswa Contoh</td>
                            <td>L</td>
                            <td>10-A</td>
                        </tr>
                    </tbody>
                </x-ui.table>

            </div>

        </x-ui.card>

        <x-ui.card title="2. Upload File Excel">

            @if ($classes->isEmpty())

                <x-ui.empty-state
                    title="Belum ada kelas aktif"
                    description="Siapkan tahun ajaran dan kelas terlebih dahulu."
                    icon="school"
                />

            @elseif (
                $license['status'] !== 'active'
                || $license['available_slots'] < 1
            )

                <x-ui.empty-state
                    title="Import belum dapat dilakukan"
                    description="Periksa masa aktif lisensi dan kuota siswa."
                    icon="shield"
                />

            @else

                <form method="POST"
                      action="{{ route('admin.students.import.preview') }}"
                      enctype="multipart/form-data"
                      class="space-y-5">

                    @csrf

                    <div class="cbt-field">

                        <label for="file" class="cbt-field-label">
                            Pilih File Excel
                        </label>

                        <input id="file"
                               name="file"
                               type="file"
                               accept=".xlsx"
                               class="cbt-input"
                               required>

                        @error('file')
                            <span class="cbt-field-error">{{ $message }}</span>
                        @enderror

                    </div>

                    <p class="cbt-muted text-xs">
                        Format XLSX. Maksimal 2 MB dan 50 siswa.
                        Data belum disimpan saat proses preview.
                    </p>

                    <x-ui.button type="submit">
                        Preview Data
                    </x-ui.button>

                </form>

            @endif

        </x-ui.card>

    </div>

    <x-ui.card title="Daftar Kelas yang Tersedia">

        <div class="flex flex-wrap gap-2">
            @forelse ($classes as $class)
                <x-ui.badge variant="primary">
                    {{ $class->displayName() }}
                </x-ui.badge>
            @empty
                <p class="cbt-muted text-sm">Belum ada kelas.</p>
            @endforelse
        </div>

    </x-ui.card>

</div>

@endsection