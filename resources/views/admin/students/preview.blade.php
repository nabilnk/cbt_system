@extends('layouts.staff')

@section('title', 'Preview Import Siswa')
@section('page-title', 'Siswa')

@section('content')

@php
    $validCount = collect($rows)
        ->filter(fn ($row) => $row['errors'] === [])
        ->count();

    $invalidCount = count($rows) - $validCount;
@endphp

<div class="space-y-6">

    <div>
        <h1 class="text-2xl font-bold">Preview Import Siswa</h1>

        <p class="cbt-muted mt-1 text-sm">
            Tahun ajaran {{ $yearLabel ?? 'Belum ditentukan' }}.
            Belum ada akun yang dibuat dari preview ini.
        </p>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">

        <x-ui.card>
            <p class="cbt-muted text-sm">Total Data</p>
            <p class="mt-2 text-3xl font-bold">{{ count($rows) }}</p>
        </x-ui.card>

        <x-ui.card>
            <p class="cbt-muted text-sm">Baris Valid</p>
            <p class="mt-2 text-3xl font-bold text-emerald-500">
                {{ $validCount }}
            </p>
        </x-ui.card>

        <x-ui.card>
            <p class="cbt-muted text-sm">Baris Bermasalah</p>
            <p class="mt-2 text-3xl font-bold text-red-500">
                {{ $invalidCount }}
            </p>
        </x-ui.card>

    </div>

    @if ($globalErrors !== [])

        <x-ui.card title="Import Tidak Dapat Dilanjutkan">

            <ul class="list-disc space-y-2 pl-5 text-sm text-red-500">
                @foreach ($globalErrors as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>

        </x-ui.card>

    @endif

    <x-ui.card title="Hasil Validasi">

        <x-ui.table>

            <thead>
                <tr>
                    <th>Baris Excel</th>
                    <th>NISN</th>
                    <th>Nama</th>
                    <th>Gender</th>
                    <th>Kelas</th>
                    <th>Validasi</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($rows as $row)
                    <tr>

                        <td>{{ $row['row'] }}</td>
                        <td>{{ $row['nisn'] }}</td>
                        <td>{{ $row['name'] }}</td>
                        <td>{{ $row['gender'] }}</td>
                        <td>{{ $row['class_name'] }}</td>

                        <td>
                            @if ($row['errors'] === [])

                                <x-ui.badge variant="success">
                                    Valid
                                </x-ui.badge>

                            @else

                                <x-ui.badge variant="danger">
                                    Perlu Perbaikan
                                </x-ui.badge>

                                <ul class="mt-2 list-disc pl-4 text-xs text-red-500">
                                    @foreach ($row['errors'] as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>

                            @endif
                        </td>

                    </tr>
                @endforeach
            </tbody>

        </x-ui.table>

        <div class="mt-5 space-y-4">

            @if ($valid)

                <p class="cbt-muted text-sm">
                    Preview berlaku selama 15 menit.
                    Setelah konfirmasi, simpan file kredensial awal
                    dan distribusikan hanya kepada siswa yang bersangkutan.
                    Password tidak dapat diunduh kembali.
                </p>

            @else

                <p class="text-sm" style="color: var(--cbt-danger)">
                    Perbaiki seluruh kesalahan pada Excel,
                    kemudian lakukan upload ulang.
                </p>

            @endif

            <div class="flex flex-wrap justify-end gap-2">

                <a href="{{ route('admin.students.import.index') }}"
                   class="cbt-button cbt-button-secondary">
                    Upload Ulang
                </a>

                <a href="{{ route('admin.students.index') }}"
                   class="cbt-button cbt-button-secondary">
                    Daftar Siswa
                </a>

                @if ($valid)

                    <form method="POST"
                          action="{{ route('admin.students.import.commit') }}">

                        @csrf

                        <input type="hidden"
                               name="token"
                               value="{{ $token }}">

                        <x-ui.button type="submit">
                            Konfirmasi Import & Unduh Kredensial
                        </x-ui.button>

                    </form>

                @endif

            </div>

        </div>

    </x-ui.card>

</div>

@endsection