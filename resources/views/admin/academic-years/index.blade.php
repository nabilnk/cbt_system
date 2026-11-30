@extends('layouts.staff')

@section('title', 'Tahun Ajaran - '.auth()->user()->school->displayAppName())

@section('page-title', 'Tahun Ajaran')

@section('content')

<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>

            <h1 class="text-2xl font-bold tracking-tight">
                Tahun Ajaran
            </h1>

            <p class="cbt-muted mt-1 text-sm">
                Kelola tahun ajaran dan semester sekolah.
            </p>

        </div>

        <a
            href="{{ route('admin.academic-years.create') }}"
            class="cbt-button cbt-button-primary"
        >
            + Tambah Tahun Ajaran
        </a>

    </div>

    <!-- Active Academic Period -->

    <div class="grid gap-4 sm:grid-cols-2">

        <x-ui.card>

            <div class="flex items-center gap-4">

                <div class="rounded-xl bg-indigo-500/10 p-3">

                    <x-icon
                        name="calendar"
                        class="text-indigo-500"
                        :size="26"
                    />

                </div>

                <div>

                    <p class="cbt-muted text-sm">
                        Tahun Ajaran Aktif
                    </p>

                    <p class="mt-1 text-xl font-bold">
                        {{ $current['year']?->label ?? 'Belum ditentukan' }}
                    </p>

                </div>

            </div>

        </x-ui.card>

        <x-ui.card>

            <div class="flex items-center gap-4">

                <div class="rounded-xl bg-emerald-500/10 p-3">

                    <x-icon
                        name="book"
                        class="text-emerald-500"
                        :size="26"
                    />

                </div>

                <div>

                    <p class="cbt-muted text-sm">
                        Semester Aktif
                    </p>

                    <p class="mt-1 text-xl font-bold">
                        {{ $current['semester']?->label() ?? 'Belum ditentukan' }}
                    </p>

                </div>

            </div>

        </x-ui.card>

    </div>

    <x-ui.card title="Daftar Tahun Ajaran">

        <!-- Search and Filter -->

        <form
            action="{{ route('admin.academic-years.index') }}"
            method="GET"
            class="mb-5 flex flex-wrap items-end gap-3"
        >

            <div class="min-w-[180px] flex-1">

                <x-ui.input
                    name="q"
                    label="Pencarian"
                    :value="$search"
                    placeholder="Contoh: 2026/2027"
                    maxlength="30"
                />

            </div>

            <div class="cbt-field">

                <label for="status" class="cbt-field-label">
                    Status
                </label>

                <select
                    id="status"
                    name="status"
                    class="cbt-input"
                >

                    <option value="">
                        Semua Status
                    </option>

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
                href="{{ route('admin.academic-years.index') }}"
                class="cbt-button cbt-button-secondary"
            >
                Reset
            </a>

        </form>

        @if ($years->isEmpty())

            <x-ui.empty-state
                title="Belum ada tahun ajaran"
                description="Tambahkan tahun ajaran atau sesuaikan filter pencarian."
                icon="calendar"
            />

        @else

            <x-ui.table>

                <thead>

                    <tr>
                        <th scope="col">No.</th>
                        <th scope="col">Tahun Ajaran</th>
                        <th scope="col">Periode</th>
                        <th scope="col">Semester</th>
                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>

                </thead>

                <tbody>

                    @foreach ($years as $year)

                        <tr>

                            <td>
                                {{ $years->firstItem() + $loop->index }}
                            </td>

                            <td class="whitespace-nowrap font-semibold">
                                {{ $year->label }}
                            </td>

                            <td class="whitespace-nowrap text-xs">

                                {{ $year->starts_on->format('d/m/Y') }}

                                –

                                {{ $year->ends_on->format('d/m/Y') }}

                            </td>

                            <td>
                                {{ $year->semesters_count }} / 2
                            </td>

                            <td>

                                <x-ui.badge
                                    :variant="$year->is_active
                                        ? 'success'
                                        : 'neutral'"
                                >
                                    {{ $year->is_active ? 'Aktif' : 'Nonaktif' }}
                                </x-ui.badge>

                            </td>

                            <td>

                                <div class="flex flex-wrap items-center gap-2">

                                    <a
                                        href="{{ route('admin.academic-years.edit', $year->id) }}"
                                        class="cbt-button cbt-button-secondary"
                                    >
                                        Kelola
                                    </a>

                                    @unless ($year->is_active)

                                        <x-ui.confirm
                                            :action="route('admin.academic-years.activate', $year->id)"
                                            method="PATCH"
                                            title="Aktifkan tahun ajaran?"
                                            message="Tahun ajaran dan semester aktif sebelumnya akan dinonaktifkan."
                                            trigger-label="Aktifkan"
                                            confirm-label="Ya, aktifkan"
                                            trigger-variant="secondary"
                                            confirm-variant="primary"
                                        />

                                        @if (
                                            $year->semesters_count === 0
                                            && $year->school_classes_count === 0
                                        )

                                            <x-ui.confirm
                                                :action="route('admin.academic-years.destroy', $year->id)"
                                                title="Hapus tahun ajaran?"
                                                message="Data tahun ajaran ini akan dihapus."
                                            />

                                        @endif

                                    @endunless

                                </div>

                            </td>

                        </tr>

                    @endforeach

                </tbody>

            </x-ui.table>

            <x-ui.pagination :paginator="$years" />

        @endif

    </x-ui.card>

</div>

@endsection