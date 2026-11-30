@extends('layouts.staff')

@php
    $editing = $year !== null;
    $heading = $editing
        ? 'Kelola Tahun Ajaran'
        : 'Tambah Tahun Ajaran';
@endphp

@section('title', $heading.' - '.auth()->user()->school->displayAppName())

@section('page-title', 'Tahun Ajaran')

@section('content')

<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-3">

        <div>

            <h1 class="text-2xl font-bold tracking-tight">
                {{ $heading }}
            </h1>

            <p class="cbt-muted mt-1 text-sm">
                Atur tanggal periode akademik sekolah.
            </p>

        </div>

        <a
            href="{{ route('admin.academic-years.index') }}"
            class="cbt-button cbt-button-secondary"
        >
            Kembali
        </a>

    </div>

    <x-ui.card title="Informasi Tahun Ajaran">

        @if ($editing)

            <div class="mb-5 flex items-center gap-3">

                <h2 class="text-xl font-bold">
                    {{ $year->label }}
                </h2>

                <x-ui.badge
                    :variant="$year->is_active ? 'success' : 'neutral'"
                >
                    {{ $year->is_active ? 'Aktif' : 'Nonaktif' }}
                </x-ui.badge>

            </div>

        @endif

        <form
            method="POST"
            action="{{ $editing
                ? route('admin.academic-years.update', $year->id)
                : route('admin.academic-years.store') }}"
            class="space-y-5"
        >

            @csrf

            @if ($editing)
                @method('PATCH')
            @endif

            <div class="grid gap-5 sm:grid-cols-2">

                <x-ui.input
                    name="starts_on"
                    label="Tanggal Mulai"
                    type="date"
                    :value="$year?->starts_on?->toDateString()"
                    required
                />

                <x-ui.input
                    name="ends_on"
                    label="Tanggal Selesai"
                    type="date"
                    :value="$year?->ends_on?->toDateString()"
                    required
                />

            </div>

            <p class="cbt-muted text-sm leading-relaxed">

                Nama tahun ajaran dihasilkan otomatis dari tahun
                tanggal mulai dan tanggal selesai.

                Contoh: 01/07/2026 sampai 30/06/2027
                menghasilkan 2026/2027.

            </p>

            <div
                class="flex justify-end gap-2 border-t pt-5"
                style="border-color: var(--cbt-border)"
            >

                <a
                    href="{{ route('admin.academic-years.index') }}"
                    class="cbt-button cbt-button-secondary"
                >
                    Batal
                </a>

                <x-ui.button type="submit">

                    <x-icon name="check" :size="18" />

                    {{ $editing ? 'Simpan Perubahan' : 'Simpan Tahun Ajaran' }}

                </x-ui.button>

            </div>

        </form>

    </x-ui.card>

    @if ($editing)

        <x-ui.card>

            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">

                <div>

                    <h2 class="font-semibold">
                        Daftar Semester
                    </h2>

                    <p class="cbt-muted mt-1 text-xs">
                        {{ $year->semesters->count() }} dari 2 semester tersedia
                    </p>

                </div>

                @if ($year->semesters->count() < 2)

                    <a
                        href="{{ route('admin.academic-years.semesters.create', $year->id) }}"
                        class="cbt-button cbt-button-primary"
                    >
                        + Tambah Semester
                    </a>

                @endif

            </div>

            @if (! $year->is_active)

                <div class="mb-4 rounded-lg bg-amber-500/10 p-3">

                    <p class="text-sm" style="color: var(--cbt-warning)">
                        Aktifkan tahun ajaran untuk menentukan semester aktif.
                    </p>

                    <div class="mt-3">

                        <x-ui.confirm
                            :action="route('admin.academic-years.activate', $year->id)"
                            method="PATCH"
                            title="Aktifkan tahun ajaran?"
                            message="Periode akademik aktif sebelumnya akan dinonaktifkan."
                            trigger-label="Aktifkan Tahun Ajaran"
                            confirm-label="Ya, aktifkan"
                            trigger-variant="secondary"
                            confirm-variant="primary"
                        />

                    </div>

                </div>

            @endif

            @if ($year->semesters->isEmpty())

                <x-ui.empty-state
                    title="Belum ada semester"
                    description="Tambahkan semester Ganjil dan Genap sesuai kalender sekolah."
                    icon="book"
                />

            @else

                <x-ui.table>

                    <thead>

                        <tr>
                            <th scope="col">Semester</th>
                            <th scope="col">Periode</th>
                            <th scope="col">Status</th>
                            <th scope="col">Aksi</th>
                        </tr>

                    </thead>

                    <tbody>

                        @foreach ($year->semesters as $semester)

                            <tr>

                                <td class="font-semibold">
                                    {{ $semester->label() }}
                                </td>

                                <td class="whitespace-nowrap text-xs">

                                    {{ $semester->starts_on->format('d/m/Y') }}

                                    –

                                    {{ $semester->ends_on->format('d/m/Y') }}

                                </td>

                                <td>

                                    <x-ui.badge
                                        :variant="$semester->is_active
                                            ? 'success'
                                            : 'neutral'"
                                    >
                                        {{ $semester->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </x-ui.badge>

                                </td>

                                <td>

                                    <div class="flex flex-wrap items-center gap-2">

                                        <a
                                            href="{{ route('admin.academic-years.semesters.edit', [
                                                'year' => $year->id,
                                                'semester' => $semester->id,
                                            ]) }}"
                                            class="cbt-button cbt-button-secondary"
                                        >
                                            Edit
                                        </a>

                                        @unless ($semester->is_active)

                                            @if ($year->is_active)

                                                <x-ui.confirm
                                                    :action="route('admin.academic-years.semesters.activate', [
                                                        'year' => $year->id,
                                                        'semester' => $semester->id,
                                                    ])"
                                                    method="PATCH"
                                                    title="Aktifkan semester?"
                                                    message="Semester aktif sebelumnya akan dinonaktifkan."
                                                    trigger-label="Aktifkan"
                                                    confirm-label="Ya, aktifkan"
                                                    trigger-variant="secondary"
                                                    confirm-variant="primary"
                                                />

                                            @endif

                                            @if ($semester->teacher_assignments_count === 0)

                                            <x-ui.confirm
                                                :action="route('admin.academic-years.semesters.destroy', [
                                                    'year' => $year->id,
                                                    'semester' => $semester->id,
                                                ])"
                                                title="Hapus semester?"
                                                message="Data semester ini akan dihapus."
                                            />

                                            @endif

                                        @endunless

                                    </div>

                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </x-ui.table>

            @endif

        </x-ui.card>

    @endif

</div>

@endsection