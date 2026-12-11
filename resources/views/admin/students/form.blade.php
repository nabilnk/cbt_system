@extends('layouts.staff')

@php
    $editing = $student !== null;
    $heading = $editing ? 'Kelola Siswa' : 'Tambah Siswa';
@endphp

@section('title', $heading.' - '.auth()->user()->school->displayAppName())
@section('page-title', 'Siswa')

@section('content')

<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold">{{ $heading }}</h1>
            <p class="cbt-muted mt-1 text-sm">
                Kelola identitas, akun, dan kelas siswa.
            </p>
        </div>

        <a href="{{ route('admin.students.index') }}"
           class="cbt-button cbt-button-secondary">
            Kembali
        </a>
    </div>

    @if (! $editing && $classes->isEmpty())

        <x-ui.card>
            <x-ui.empty-state
                title="Kelas aktif belum tersedia"
                description="Aktifkan tahun ajaran dan buat kelas terlebih dahulu."
                icon="school"
            />

            <div class="mt-4 flex justify-center">
                <a href="{{ route('admin.school-classes.index') }}"
                   class="cbt-button cbt-button-primary">
                    Kelola Kelas
                </a>
            </div>
        </x-ui.card>

    @else

        <x-ui.card title="Informasi Akun Siswa">

            <form method="POST"
                  action="{{ $editing
                      ? route('admin.students.update', $student->id)
                      : route('admin.students.store') }}"
                  class="space-y-5">

                @csrf

                @if ($editing)
                    @method('PATCH')
                @endif

                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.input name="participant_number" label="Nomor Peserta (opsional)" :value="$student?->participant_number" maxlength="40" />

                    <x-ui.input
                        name="nisn"
                        label="NISN"
                        :value="$student?->nisn"
                        inputmode="numeric"
                        maxlength="10"
                        minlength="10"
                        pattern="[0-9]{10}"
                        required
                    />

                    <x-ui.input
                        name="name"
                        label="Nama Lengkap"
                        :value="$student?->name"
                        maxlength="255"
                        required
                    />

                    <div class="cbt-field">
                        <label for="gender" class="cbt-field-label">
                            Jenis Kelamin
                        </label>

                        <select id="gender"
                                name="gender"
                                class="cbt-input"
                                required>

                            <option value="">Pilih Jenis Kelamin</option>

                            <option value="L"
                                @selected(old('gender', $student?->gender) === 'L')>
                                Laki-laki
                            </option>

                            <option value="P"
                                @selected(old('gender', $student?->gender) === 'P')>
                                Perempuan
                            </option>
                        </select>

                        @error('gender')
                            <span class="cbt-field-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="cbt-field">
                        <label for="is_active" class="cbt-field-label">
                            Status Akun
                        </label>

                        <select id="is_active"
                                name="is_active"
                                class="cbt-input"
                                required>

                            <option value="1"
                                @selected((string) old(
                                    'is_active',
                                    $editing ? (int) $student->is_active : 1
                                ) === '1')>
                                Aktif
                            </option>

                            <option value="0"
                                @selected((string) old(
                                    'is_active',
                                    $editing ? (int) $student->is_active : 1
                                ) === '0')>
                                Nonaktif
                            </option>
                        </select>
                    </div>

                    @unless ($editing)

                        <x-ui.input
                            name="password"
                            type="password"
                            label="Password"
                            minlength="12"
                            autocomplete="new-password"
                            required
                        />

                        <x-ui.input
                            name="password_confirmation"
                            type="password"
                            label="Konfirmasi Password"
                            minlength="12"
                            autocomplete="new-password"
                            required
                        />

                    @endunless

                </div>

                @unless ($editing)

                    <div class="cbt-field">
                        <label for="school_class_id" class="cbt-field-label">
                            Kelas
                        </label>

                        <select id="school_class_id"
                                name="school_class_id"
                                class="cbt-input"
                                required>

                            <option value="">Pilih Kelas</option>

                            @foreach ($classes as $class)
                                <option value="{{ $class->id }}"
                                    @selected((string) old('school_class_id')
                                        === (string) $class->id)>
                                    {{ $class->displayName() }}
                                </option>
                            @endforeach
                        </select>

                        @error('school_class_id')
                            <span class="cbt-field-error">{{ $message }}</span>
                        @enderror
                    </div>

                @endunless

                <p class="cbt-muted text-xs">
                    Akun nonaktif tetap menggunakan kuota lisensi siswa.
                </p>

                <div class="flex justify-end">
                    <x-ui.button type="submit">
                        {{ $editing ? 'Simpan Perubahan' : 'Simpan Siswa' }}
                    </x-ui.button>
                </div>

            </form>

        </x-ui.card>

    @endif

    @if ($editing)

        <div class="grid items-start gap-6 xl:grid-cols-2">

            <x-ui.card title="Penempatan Kelas">

                <p class="cbt-muted mb-2 text-sm">Kelas saat ini</p>

                <p class="mb-5 text-lg font-semibold">
                    {{ $currentEnrollment?->schoolClass?->displayName()
                        ?? 'Belum ditempatkan' }}
                </p>

                @if ($classes->isEmpty())

                    <p class="cbt-muted text-sm">
                        Belum ada kelas aktif yang dapat dipilih.
                    </p>

                @else

                    <form method="POST"
                          action="{{ route('admin.students.enrollment', $student->id) }}"
                          class="space-y-4">

                        @csrf

                        <div class="cbt-field">
                            <label for="target_class" class="cbt-field-label">
                                Pilih Kelas Tujuan
                            </label>

                            <select id="target_class"
                                    name="school_class_id"
                                    class="cbt-input"
                                    required>

                                <option value="">Pilih Kelas</option>

                                @foreach ($classes as $class)
                                    <option value="{{ $class->id }}">
                                        {{ $class->displayName() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <p class="cbt-muted text-xs">
                            Perpindahan kelas mempertahankan riwayat sebelumnya.
                        </p>

                        <x-ui.button type="submit">
                            Simpan Penempatan
                        </x-ui.button>

                    </form>

                @endif

            </x-ui.card>

            <x-ui.card title="Reset Password">

                <form method="POST"
                      action="{{ route('admin.students.password', $student->id) }}"
                      class="space-y-4">

                    @csrf
                    @method('PATCH')

                    <x-ui.input
                        name="password"
                        type="password"
                        label="Password Baru"
                        minlength="12"
                        autocomplete="new-password"
                        required
                    />

                    <x-ui.input
                        name="password_confirmation"
                        type="password"
                        label="Konfirmasi Password"
                        minlength="12"
                        autocomplete="new-password"
                        required
                    />

                    <p class="cbt-muted text-xs">
                        Siswa harus login kembali setelah password direset.
                    </p>

                    <x-ui.button type="submit" variant="danger">
                        Reset Password
                    </x-ui.button>

                </form>

            </x-ui.card>

        </div>

        <x-ui.card title="Riwayat Penempatan Kelas">

            @if ($history->isEmpty())

                <x-ui.empty-state
                    title="Belum ada riwayat penempatan"
                    icon="school"
                />

            @else

                <x-ui.table>
                    <thead>
                        <tr>
                            <th>Tahun Ajaran</th>
                            <th>Kelas</th>
                            <th>Mulai</th>
                            <th>Selesai</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach ($history as $item)
                            <tr>
                                <td>{{ $item->academicYear->label }}</td>
                                <td>{{ $item->schoolClass->displayName() }}</td>
                                <td>
                                    {{ $item->started_at
                                        ->setTimezone($student->school->timezone)
                                        ->format('d/m/Y H:i') }}
                                </td>
                                <td>
                                    {{ $item->ended_at
                                        ?->setTimezone($student->school->timezone)
                                        ->format('d/m/Y H:i') ?? '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-ui.table>

                <x-ui.pagination :paginator="$history" />

            @endif

        </x-ui.card>

    @endif

</div>

@endsection
