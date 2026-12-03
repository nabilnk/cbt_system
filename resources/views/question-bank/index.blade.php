@extends('layouts.staff')

@section('title', 'Bank Soal - '.auth()->user()->school->displayAppName())
@section('page-title', 'Bank Soal')

@section('content')

<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>
            <h1 class="text-2xl font-bold tracking-tight">
                Bank Soal
            </h1>

            <p class="cbt-muted mt-1 text-sm">
                Kelola koleksi soal dan riwayat versi soal.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route($routePrefix.'.import.index') }}" class="cbt-button cbt-button-secondary">
                Import Soal
            </a>
            @if ($subjects->contains('is_active', true))
                <a href="{{ route($routePrefix.'.create') }}" class="cbt-button cbt-button-primary">
                    + Buat Draft Soal
                </a>
            @endif
        </div>

    </div>

    @if ($subjects->isEmpty())

        <x-ui.card>
            <x-ui.empty-state
                title="Mata pelajaran belum tersedia"
                description="Pastikan mata pelajaran dan hak akses akademik Anda telah tersedia."
                icon="book"
            />
        </x-ui.card>

    @endif

    <x-ui.card title="Daftar Soal">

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
                    placeholder="Cari judul atau kompetensi"
                    maxlength="150"
                />

            </div>

            <div class="cbt-field min-w-[160px]">

                <label
                    for="subject_id"
                    class="cbt-field-label"
                >
                    Mata Pelajaran
                </label>

                <select
                    id="subject_id"
                    name="subject_id"
                    class="cbt-input"
                >

                    <option value="">Semua Mata Pelajaran</option>

                    @foreach ($subjects as $subject)

                        <option
                            value="{{ $subject->id }}"
                            @selected(
                                (string) $subjectId
                                    === (string) $subject->id
                            )
                        >
                            {{ $subject->name }}
                            {{ $subject->is_active ? '' : '(Nonaktif)' }}
                        </option>

                    @endforeach

                </select>

            </div>

            <div class="cbt-field min-w-[160px]">

                <label for="type" class="cbt-field-label">
                    Jenis Soal
                </label>

                <select
                    id="type"
                    name="type"
                    class="cbt-input"
                >

                    <option value="">Semua Jenis</option>

                    @foreach ($types as $questionType)

                        <option
                            value="{{ $questionType->value }}"
                            @selected($type === $questionType->value)
                        >
                            {{ $questionType->label() }}
                        </option>

                    @endforeach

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

        <p class="cbt-muted mb-4 text-xs">
            Total {{ $records->total() }} soal
        </p>

        @if ($records->isEmpty())

            <x-ui.empty-state
                title="Belum ada soal"
                description="Buat draft soal baru atau sesuaikan filter pencarian."
                icon="library"
            />

        @else

            <x-ui.table>

                <thead>
                    <tr>
                        <th scope="col">No.</th>
                        <th scope="col">Judul Soal</th>
                        <th scope="col">Mata Pelajaran</th>
                        <th scope="col">Jenis Soal</th>
                        <th scope="col">Pembuat</th>
                        <th scope="col">Versi</th>
                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    @foreach ($records as $record)

                        @php
                            $latest = $record->latestVersion;
                        @endphp

                        <tr>

                            <td>
                                {{ $records->firstItem() + $loop->index }}
                            </td>

                            <td>

                                <p class="font-semibold">
                                    {{ $latest?->title ?? 'Versi tidak tersedia' }}
                                </p>

                                <p class="cbt-muted mt-1 text-xs">
                                    {{ $latest?->competency ?? 'Kompetensi belum diisi' }}
                                </p>

                            </td>

                            <td>

                                <p>{{ $record->subject->name }}</p>

                                @unless ($record->subject->is_active)

                                    <x-ui.badge variant="neutral">
                                        Nonaktif
                                    </x-ui.badge>

                                @endunless

                            </td>

                            <td>
                                {{ $record->type->label() }}
                            </td>

                            <td>
                                {{ $record->creator->name }}
                            </td>

                            <td>
                                {{ $latest ? 'V'.$latest->version_number : '-' }}
                            </td>

                            <td>

                                @if ($latest)

                                    <x-ui.badge
                                        :variant="$latest->isDraft()
                                            ? 'warning'
                                            : 'success'"
                                    >
                                        {{ $latest->status->label() }}
                                    </x-ui.badge>

                                @else

                                    <x-ui.badge variant="danger">
                                        Tidak lengkap
                                    </x-ui.badge>

                                @endif

                            </td>

                            <td>

                                @if ($latest)

                                    <a
                                        href="{{ route(
                                            $routePrefix.'.edit',
                                            $record->id
                                        ) }}"
                                        class="cbt-button cbt-button-secondary"
                                    >
                                        {{ $latest->isDraft()
                                            ? 'Kelola'
                                            : 'Lihat' }}
                                    </a>

                                @endif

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