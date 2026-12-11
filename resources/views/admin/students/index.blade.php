@extends('layouts.staff')

@section('title', 'Siswa - '.auth()->user()->school->displayAppName())
@section('page-title', 'Siswa')

@section('content')

<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Siswa</h1>
            <p class="cbt-muted mt-1 text-sm">
                Kelola akun peserta ujian dan penempatan kelas.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.students.create', ['independent' => 1]) }}" class="cbt-button cbt-button-secondary">Tambah Peserta Independen</a>
            <a
                href="{{ route('admin.students.import.index') }}"
                class="cbt-button cbt-button-secondary"
            >
                Import Excel
            </a>

            <a
                href="{{ route('admin.students.create') }}"
                class="cbt-button cbt-button-primary"
            >
                + Tambah Siswa
            </a>
        </div>
    </div>

    @include('partials.license-summary', [
        'summary' => $license,
    ])

    <x-ui.card title="Daftar Siswa">

        <form method="GET"
              action="{{ route('admin.students.index') }}"
              class="mb-5 flex flex-wrap items-end gap-3">

            <div class="min-w-[180px] flex-1">
                <x-ui.input
                    name="q"
                    label="Pencarian"
                    :value="$search"
                    placeholder="Cari NISN atau nama siswa"
                    maxlength="255"
                />
            </div>

            <div class="cbt-field">
                <label for="school_class_id" class="cbt-field-label">
                    Kelas
                </label>

                <select id="school_class_id"
                        name="school_class_id"
                        class="cbt-input">

                    <option value="">Semua Kelas</option>

                    @foreach ($classes as $class)
                        <option value="{{ $class->id }}"
                                @selected((int) $classId === (int) $class->id)>
                            {{ $class->displayName() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="cbt-field">
                <label for="status" class="cbt-field-label">
                    Status
                </label>

                <select id="status" name="status" class="cbt-input">
                    <option value="">Semua Status</option>
                    <option value="active" @selected($status === 'active')>
                        Aktif
                    </option>
                    <option value="inactive" @selected($status === 'inactive')>
                        Nonaktif
                    </option>
                </select>
            </div>

            <x-ui.button type="submit">Cari</x-ui.button>

            <a href="{{ route('admin.students.index') }}"
               class="cbt-button cbt-button-secondary">
                Reset
            </a>

        </form>

        <p class="cbt-muted mb-4 text-xs">
            Total {{ $students->total() }} siswa
        </p>

        @if ($students->isEmpty())

            <x-ui.empty-state
                title="Belum ada siswa"
                description="Tambahkan siswa secara manual atau melalui import Excel."
                icon="users"
            />

        @else

            <x-ui.table>
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>NISN</th>
                        <th>Nama Siswa</th>
                        <th>Jenis Kelamin</th>
                        <th>Kelas</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($students as $student)
                        <tr>
                            <td>
                                {{ $students->firstItem() + $loop->index }}
                            </td>

                            <td class="font-mono">{{ $student->nisn ?? $student->participant_number }}</td>

                            <td class="font-semibold">{{ $student->name }}</td>

                            <td>{{ $student->genderLabel() }}</td>

                            <td>
                                {{ $student->enrollments->first()
                                    ?->schoolClass?->displayName() ?? '-' }}
                            </td>

                            <td>
                                <x-ui.badge
                                    :variant="$student->is_active ? 'success' : 'neutral'"
                                >
                                    {{ $student->is_active ? 'Aktif' : 'Nonaktif' }}
                                </x-ui.badge>
                            </td>

                            <td>
                                <a href="{{ route('admin.students.edit', $student->id) }}"
                                   class="cbt-button cbt-button-secondary">
                                    Kelola
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>

            <x-ui.pagination :paginator="$students" />

        @endif

    </x-ui.card>

</div>

@endsection
