@extends('layouts.staff')

@php
    $isClass = $kind === 'class';

    $heading = $isClass
        ? 'Kelas'
        : 'Mata Pelajaran';

    $routePrefix = $isClass
        ? 'admin.school-classes'
        : 'admin.subjects';
@endphp

@section('title', $heading.' - '.auth()->user()->school->displayAppName())

@section('page-title', $heading)

@section('content')

<div class="space-y-6">

    <!-- Page Heading -->

    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>

            <h1 class="text-2xl font-bold tracking-tight">
                {{ $heading }}
            </h1>

            <p class="cbt-muted mt-1 text-sm">

                {{ $isClass
                    ? 'Kelola rombongan belajar berdasarkan tahun ajaran.'
                    : 'Kelola master mata pelajaran sekolah.' }}

            </p>

        </div>

        <a
            href="{{ route($routePrefix.'.create') }}"
            class="cbt-button cbt-button-primary"
        >
            + Tambah {{ $heading }}
        </a>

    </div>

    <x-ui.card :title="'Daftar '.$heading">

        <!-- Search and Filter -->

        <form
            method="GET"
            action="{{ route($routePrefix.'.index') }}"
            class="mb-5 flex flex-wrap items-end gap-3"
        >

            <div class="min-w-[180px] flex-1">

                <x-ui.input
                    name="q"
                    label="Pencarian"
                    :value="$search"
                    :placeholder="$isClass
                        ? 'Contoh: 10-A atau RPL'
                        : 'Cari kode atau nama mapel'"
                    maxlength="80"
                />

            </div>

            @if ($isClass)

                <div class="cbt-field min-w-[160px]">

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
                    >

                        <option value="">
                            Semua Tahun Ajaran
                        </option>

                        @foreach ($years as $year)

                            <option
                                value="{{ $year->id }}"
                                @selected($yearId === $year->id)
                            >
                                {{ $year->label }}

                                {{ $year->is_active ? '(Aktif)' : '' }}
                            </option>

                        @endforeach

                    </select>

                </div>

            @endif

            <div class="cbt-field">

                <label
                    for="status"
                    class="cbt-field-label"
                >
                    Status
                </label>

                <select
                    id="status"
                    name="status"
                    class="cbt-input"
                >

                    <option value="">Semua Status</option>

                    <option
                        value="active"
                        @selected($status === 'active')
                    >
                        Aktif
                    </option>

                    <option
                        value="inactive"
                        @selected($status === 'inactive')
                    >
                        Nonaktif
                    </option>

                </select>

            </div>

            <x-ui.button type="submit">
                Cari
            </x-ui.button>

            <a
                href="{{ route($routePrefix.'.index') }}"
                class="cbt-button cbt-button-secondary"
            >
                Reset
            </a>

        </form>

        <!-- Total Data -->

        <p class="cbt-muted mb-4 text-xs">
            Total {{ $records->total() }} data
        </p>

        <!-- Data Table -->

        @if ($records->isEmpty())

            <x-ui.empty-state
                :title="'Belum ada '.$heading"
                description="Tambahkan data baru atau sesuaikan filter pencarian."
                :icon="$isClass ? 'school' : 'book'"
            />

        @else

            <x-ui.table>

                <thead>

                    <tr>
                        <th scope="col">No.</th>

                        @if ($isClass)

                            <th scope="col">Nama Kelas</th>
                            <th scope="col">Tingkat</th>
                            <th scope="col">Tahun Ajaran</th>

                        @else

                            <th scope="col">Kode</th>
                            <th scope="col">Mata Pelajaran</th>

                        @endif

                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>

                </thead>

                <tbody>

                    @foreach ($records as $record)

                        <tr>

                            <td>
                                {{ $records->firstItem() + $loop->index }}
                            </td>

                            @if ($isClass)

                                <td class="font-semibold">
                                    {{ $record->displayName() }}
                                </td>

                                <td>
                                    {{ $record->grade }}
                                </td>

                                <td class="whitespace-nowrap">

                                    <div class="flex items-center gap-2">

                                        {{ $record->academicYear->label }}

                                        @if ($record->academicYear->is_active)

                                            <x-ui.badge variant="primary">
                                                Berjalan
                                            </x-ui.badge>

                                        @endif

                                    </div>

                                </td>

                            @else

                                <td>
                                    <span class="font-mono font-semibold">
                                        {{ $record->code }}
                                    </span>
                                </td>

                                <td class="font-medium">
                                    {{ $record->name }}
                                </td>

                            @endif

                            <td>

                                <x-ui.badge
                                    :variant="$record->is_active
                                        ? 'success'
                                        : 'neutral'"
                                >
                                    {{ $record->is_active
                                        ? 'Aktif'
                                        : 'Nonaktif' }}
                                </x-ui.badge>

                            </td>

                            <td>

                                <div class="flex flex-wrap items-center gap-2">

                                    <a
                                        href="{{ route($routePrefix.'.edit', $record->id) }}"
                                        class="cbt-button cbt-button-secondary"
                                    >
                                        Edit
                                    </a>

                                        @if (
                                            ! $record->is_active
                                            && $record->teacher_assignments_count === 0
                                            && (
                                                $isClass
                                                    ? $record->student_enrollments_count === 0
                                                    : (
                                                        $record->questions_count === 0
                                                        && $record->question_stimuli_count === 0
                                                    )
                                            )
                                        )

                                        <x-ui.confirm
                                            :action="route($routePrefix.'.destroy', $record->id)"
                                            :title="'Hapus '.$heading.'?'"
                                            message="Data yang dihapus tidak dapat dikembalikan."
                                        />

                                    @endif

                                </div>

                            </td>

                        </tr>

                    @endforeach

                </tbody>

            </x-ui.table>

            <x-ui.pagination :paginator="$records" />

        @endif

    </x-ui.card>

</div>

@endsection