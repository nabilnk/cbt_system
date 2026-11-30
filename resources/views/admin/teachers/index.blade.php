@extends('layouts.staff')

@section('title', 'User Guru - '.auth()->user()->school->displayAppName())
@section('page-title', 'User Guru')

@section('content')

<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>
            <h1 class="text-2xl font-bold tracking-tight">
                User Guru
            </h1>

            <p class="cbt-muted mt-1 text-sm">
                Kelola akun dan penugasan akademik Guru.
            </p>
        </div>

        <a
            href="{{ route('admin.teachers.create') }}"
            class="cbt-button cbt-button-primary"
        >
            + Tambah Guru
        </a>

    </div>

    <x-ui.card title="Daftar Guru">

        <form
            method="GET"
            action="{{ route('admin.teachers.index') }}"
            class="mb-5 flex flex-wrap items-end gap-3"
        >

            <div class="min-w-[180px] flex-1">
                <x-ui.input
                    name="q"
                    label="Pencarian"
                    :value="$search"
                    placeholder="Cari nama atau email Guru"
                    maxlength="150"
                />
            </div>

            <div class="cbt-field">
                <label for="status" class="cbt-field-label">
                    Status
                </label>

                <select id="status" name="status" class="cbt-input">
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
                href="{{ route('admin.teachers.index') }}"
                class="cbt-button cbt-button-secondary"
            >
                Reset
            </a>

        </form>

        <p class="cbt-muted mb-4 text-xs">
            Total {{ $teachers->total() }} akun Guru
        </p>

        @if ($teachers->isEmpty())

            <x-ui.empty-state
                title="Belum ada Guru"
                description="Tambahkan akun Guru atau sesuaikan pencarian."
                icon="users"
            />

        @else

            <x-ui.table>

                <thead>
                    <tr>
                        <th scope="col">No.</th>
                        <th scope="col">Nama Guru</th>
                        <th scope="col">Email</th>
                        <th scope="col">Penugasan</th>
                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    @foreach ($teachers as $teacher)

                        <tr>

                            <td>
                                {{ $teachers->firstItem() + $loop->index }}
                            </td>

                            <td class="font-semibold">
                                {{ $teacher->name }}
                            </td>

                            <td>
                                {{ $teacher->email }}
                            </td>

                            <td>
                                {{ $teacher->teaching_assignments_count }}
                            </td>

                            <td>
                                <x-ui.badge
                                    :variant="$teacher->is_active
                                        ? 'success'
                                        : 'neutral'"
                                >
                                    {{ $teacher->is_active
                                        ? 'Aktif'
                                        : 'Nonaktif' }}
                                </x-ui.badge>
                            </td>

                            <td>
                                <a
                                    href="{{ route('admin.teachers.edit', $teacher->id) }}"
                                    class="cbt-button cbt-button-secondary"
                                >
                                    Kelola
                                </a>
                            </td>

                        </tr>

                    @endforeach

                </tbody>

            </x-ui.table>

            <x-ui.pagination :paginator="$teachers" />

        @endif

    </x-ui.card>

</div>

@endsection