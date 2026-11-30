@extends('layouts.staff')

@php
    $editing = $semester !== null;
    $heading = $editing ? 'Edit Semester' : 'Tambah Semester';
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
                Tahun Ajaran {{ $year->label }}
            </p>

        </div>

        <a
            href="{{ route('admin.academic-years.edit', $year->id) }}"
            class="cbt-button cbt-button-secondary"
        >
            Kembali
        </a>

    </div>

    <x-ui.card title="Informasi Semester">

        <div
            class="mb-5 rounded-lg border p-4"
            style="border-color: var(--cbt-border);
                   background: var(--cbt-surface-alt);"
        >

            <p class="font-medium">
                Periode Tahun Ajaran {{ $year->label }}
            </p>

            <p class="cbt-muted mt-1 text-xs">

                {{ $year->starts_on->format('d/m/Y') }}

                sampai

                {{ $year->ends_on->format('d/m/Y') }}

            </p>

        </div>

        <form
            method="POST"
            action="{{ $editing
                ? route('admin.academic-years.semesters.update', [
                    'year' => $year->id,
                    'semester' => $semester->id,
                ])
                : route('admin.academic-years.semesters.store', $year->id) }}"
            class="space-y-5"
        >

            @csrf

            @if ($editing)
                @method('PATCH')
            @endif

            <div class="cbt-field">

                <label for="number" class="cbt-field-label">
                    Jenis Semester
                </label>

                <select
                    id="number"
                    name="number"
                    class="cbt-input {{ $errors->has('number') ? 'cbt-input-error' : '' }}"
                    required
                >

                    <option value="">Pilih Semester</option>

                    <option
                        value="1"
                        @selected((string) old('number', $semester?->number) === '1')
                    >
                        Ganjil
                    </option>

                    <option
                        value="2"
                        @selected((string) old('number', $semester?->number) === '2')
                    >
                        Genap
                    </option>

                </select>

                @error('number')

                    <span class="cbt-field-error">
                        {{ $message }}
                    </span>

                @enderror

            </div>

            <div class="grid gap-5 sm:grid-cols-2">

                <x-ui.input
                    name="starts_on"
                    label="Tanggal Mulai"
                    type="date"
                    :value="$semester?->starts_on?->toDateString()"
                    :min="$year->starts_on->toDateString()"
                    :max="$year->ends_on->toDateString()"
                    required
                />

                <x-ui.input
                    name="ends_on"
                    label="Tanggal Selesai"
                    type="date"
                    :value="$semester?->ends_on?->toDateString()"
                    :min="$year->starts_on->toDateString()"
                    :max="$year->ends_on->toDateString()"
                    required
                />

            </div>

            <p class="cbt-muted text-sm leading-relaxed">

                Tanggal semester harus berada dalam rentang tahun ajaran.
                Semester Ganjil harus berada sebelum Semester Genap.

            </p>

            <div
                class="flex justify-end gap-2 border-t pt-5"
                style="border-color: var(--cbt-border)"
            >

                <a
                    href="{{ route('admin.academic-years.edit', $year->id) }}"
                    class="cbt-button cbt-button-secondary"
                >
                    Batal
                </a>

                <x-ui.button type="submit">

                    <x-icon name="check" :size="18" />

                    Simpan Semester

                </x-ui.button>

            </div>

        </form>

    </x-ui.card>

</div>

@endsection