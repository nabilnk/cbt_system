@extends('layouts.staff')

@php
    $isClass = $kind === 'class';
    $editing = $record !== null;

    $heading = $isClass
        ? 'Kelas'
        : 'Mata Pelajaran';

    $pageHeading = ($editing ? 'Edit ' : 'Tambah ').$heading;

    $routePrefix = $isClass
        ? 'admin.school-classes'
        : 'admin.subjects';

    $missingYears = $isClass
        && ! $editing
        && $years->isEmpty();
@endphp

@section('title', $pageHeading.' - '.auth()->user()->school->displayAppName())

@section('page-title', $heading)

@section('content')

<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>

            <h1 class="text-2xl font-bold tracking-tight">
                {{ $pageHeading }}
            </h1>

            <p class="cbt-muted mt-1 text-sm">
                Lengkapi informasi {{ strtolower($heading) }}.
            </p>

        </div>

        <a
            href="{{ route($routePrefix.'.index') }}"
            class="cbt-button cbt-button-secondary"
        >
            Kembali
        </a>

    </div>

    <x-ui.card :title="'Informasi '.$heading">

        @if ($missingYears)

            <div class="space-y-4">

                <x-ui.empty-state
                    title="Tahun ajaran belum tersedia"
                    description="Buat tahun ajaran terlebih dahulu sebelum menambahkan kelas."
                    icon="calendar"
                />

                <div class="flex justify-center">

                    <a
                        href="{{ route('admin.academic-years.create') }}"
                        class="cbt-button cbt-button-primary"
                    >
                        Tambah Tahun Ajaran
                    </a>

                </div>

            </div>

        @else

            <form
                method="POST"
                action="{{ $editing
                    ? route($routePrefix.'.update', $record->id)
                    : route($routePrefix.'.store') }}"
                class="space-y-6"
            >

                @csrf

                @if ($editing)
                    @method('PATCH')
                @endif

                @if ($isClass)

                    <!-- Academic Year -->

                    @if ($editing)

                        <div class="cbt-field">

                            <label class="cbt-field-label">
                                Tahun Ajaran
                            </label>

                            <div
                                class="rounded-lg border p-3 font-medium"
                                style="border-color: var(--cbt-border);
                                       background: var(--cbt-surface-alt);"
                            >

                                {{ $record->academicYear->label }}

                            </div>

                            <p class="cbt-muted text-xs">
                                Tahun ajaran kelas tidak dapat dipindahkan.
                            </p>

                        </div>

                    @else

                        <div class="cbt-field">

                            <label
                                for="academic_year_id"
                                class="cbt-field-label"
                            >
                                Tahun Ajaran
                            </label>

                            <select
                                id="academic_year_id"
                                name="academic_year_id"
                                class="cbt-input"
                                required
                            >

                                <option value="">
                                    Pilih Tahun Ajaran
                                </option>

                                @foreach ($years as $year)

                                    <option
                                        value="{{ $year->id }}"
                                        @selected(
                                            (string) old(
                                                'academic_year_id',
                                                $defaultYearId
                                            ) === (string) $year->id
                                        )
                                    >

                                        {{ $year->label }}

                                        {{ $year->is_active ? '(Aktif)' : '' }}

                                    </option>

                                @endforeach

                            </select>

                            @error('academic_year_id')

                                <span class="cbt-field-error">
                                    {{ $message }}
                                </span>

                            @enderror

                        </div>

                    @endif

                    <div class="grid gap-5 sm:grid-cols-2">

                        <!-- Grade -->

                        <div class="cbt-field">

                            <label
                                for="grade"
                                class="cbt-field-label"
                            >
                                Tingkat Kelas
                            </label>

                            <select
                                id="grade"
                                name="grade"
                                class="cbt-input"
                                required
                            >

                                <option value="">
                                    Pilih Tingkat
                                </option>

                                @foreach (range(1, 12) as $grade)

                                    <option
                                        value="{{ $grade }}"
                                        @selected(
                                            (string) old(
                                                'grade',
                                                $record?->grade
                                            ) === (string) $grade
                                        )
                                    >
                                        Kelas {{ $grade }}
                                    </option>

                                @endforeach

                            </select>

                            @error('grade')

                                <span class="cbt-field-error">
                                    {{ $message }}
                                </span>

                            @enderror

                        </div>

                        <!-- Class Name -->

                        <x-ui.input
                            name="name"
                            label="Nama Rombongan Belajar"
                            :value="$record?->name"
                            placeholder="Contoh: A atau RPL 1"
                            maxlength="40"
                            required
                        />

                    </div>

                    <p class="cbt-muted text-xs leading-relaxed">
                        Contoh: tingkat 10 dan nama A akan
                        ditampilkan sebagai kelas 10-A.
                    </p>

                @else

                    <!-- Subject Code -->

                    <x-ui.input
                        name="code"
                        label="Kode Mata Pelajaran"
                        :value="$record?->code"
                        placeholder="Contoh: MTK"
                        maxlength="30"
                        required
                    />

                    <!-- Subject Name -->

                    <x-ui.input
                        name="name"
                        label="Nama Mata Pelajaran"
                        :value="$record?->name"
                        placeholder="Contoh: Matematika"
                        maxlength="150"
                        required
                    />

                @endif

                <!-- Status -->

                <div class="cbt-field">

                    <label
                        for="is_active"
                        class="cbt-field-label"
                    >
                        Status
                    </label>

                    <select
                        id="is_active"
                        name="is_active"
                        class="cbt-input"
                        required
                    >

                        <option
                            value="1"
                            @selected(
                                (string) old(
                                    'is_active',
                                    $editing
                                        ? (int) $record->is_active
                                        : 1
                                ) === '1'
                            )
                        >
                            Aktif
                        </option>

                        <option
                            value="0"
                            @selected(
                                (string) old(
                                    'is_active',
                                    $editing
                                        ? (int) $record->is_active
                                        : 1
                                ) === '0'
                            )
                        >
                            Nonaktif
                        </option>

                    </select>

                    @error('is_active')

                        <span class="cbt-field-error">
                            {{ $message }}
                        </span>

                    @enderror

                    <p class="cbt-muted text-xs">
                        Data nonaktif tetap tersimpan,
                        tetapi tidak digunakan untuk penugasan baru.
                    </p>

                </div>

                <div
                    class="flex justify-end gap-2 border-t pt-5"
                    style="border-color: var(--cbt-border)"
                >

                    <a
                        href="{{ route($routePrefix.'.index') }}"
                        class="cbt-button cbt-button-secondary"
                    >
                        Batal
                    </a>

                    <x-ui.button type="submit">

                        <x-icon name="check" :size="18" />

                        {{ $editing
                            ? 'Simpan Perubahan'
                            : 'Simpan '.$heading }}

                    </x-ui.button>

                </div>

            </form>

        @endif

    </x-ui.card>

</div>

@endsection