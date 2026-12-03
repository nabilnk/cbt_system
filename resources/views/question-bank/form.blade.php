@extends('layouts.staff')

@php
    $editing = $question !== null;

    $readOnly = $editing && ! $version->isDraft();

    $heading = $readOnly
        ? 'Detail Soal'
        : ($editing ? 'Kelola Draft Soal' : 'Buat Draft Soal');
@endphp

@section('title', $heading.' - '.auth()->user()->school->displayAppName())
@section('page-title', 'Bank Soal')

@section('content')

<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>

            <h1 class="text-2xl font-bold tracking-tight">
                {{ $heading }}
            </h1>

            <p class="cbt-muted mt-1 text-sm">
                Kelola informasi dan isi soal.
            </p>

        </div>

        <a
            href="{{ route($routePrefix.'.index') }}"
            class="cbt-button cbt-button-secondary"
        >
            Kembali
        </a>

    </div>

    @if (! $editing && $subjects->isEmpty())

        <x-ui.card>

            <x-ui.empty-state
                title="Tidak ada mata pelajaran yang dapat digunakan"
                description="Hubungi Administrator atau periksa status penugasan akademik."
                icon="book"
            />

        </x-ui.card>

    @else

        <div class="grid items-start gap-6 xl:grid-cols-3">

            <div class="space-y-6 xl:col-span-2">

                <x-ui.card title="Informasi Soal">

                    @if ($readOnly)

                        <div class="space-y-5">

                            <div>

                                <p class="cbt-muted text-sm">
                                    Mata Pelajaran
                                </p>

                                <p class="mt-1 font-medium">
                                    {{ $question->subject->name }}
                                </p>

                            </div>

                            <div>

                                <p class="cbt-muted text-sm">
                                    Jenis Soal
                                </p>

                                <p class="mt-1 font-medium">
                                    {{ $question->type->label() }}
                                </p>

                            </div>

                            <div>

                                <p class="cbt-muted text-sm">
                                    Judul Internal
                                </p>

                                <p class="mt-1 font-medium">
                                    {{ $version->title }}
                                </p>

                            </div>

                            <div>

                                <p class="cbt-muted text-sm">
                                    Kompetensi
                                </p>

                                <p class="mt-1">
                                    {{ $version->competency ?? '-' }}
                                </p>

                            </div>

                            <p class="cbt-muted text-sm">
                                Versi yang telah dipublikasikan
                                tidak dapat diedit.
                            </p>

                        </div>

                    @else

                        <form
                            method="POST"
                            action="{{ $editing
                                ? route($routePrefix.'.update', $question->id)
                                : route($routePrefix.'.store') }}"
                            class="space-y-5"
                        >

                            @csrf

                            @if ($editing)
                                @method('PATCH')
                                @include('question-bank.partials.revision-token')
                            @endif

                            @if ($editing)

                                <div class="grid gap-5 sm:grid-cols-2">

                                    <div>

                                        <p class="cbt-muted text-sm">
                                            Mata Pelajaran
                                        </p>

                                        <p class="mt-1 font-semibold">
                                            {{ $question->subject->name }}
                                        </p>

                                    </div>

                                    <div>

                                        <p class="cbt-muted text-sm">
                                            Jenis Soal
                                        </p>

                                        <p class="mt-1 font-semibold">
                                            {{ $question->type->label() }}
                                        </p>

                                    </div>

                                </div>

                                <p class="cbt-muted text-xs">
                                    Mata pelajaran dan jenis soal
                                    merupakan identitas tetap soal.
                                </p>

                            @else

                                <div class="cbt-field">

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
                                        required
                                    >

                                        <option value="">
                                            Pilih Mata Pelajaran
                                        </option>

                                        @foreach ($subjects as $subject)

                                            <option
                                                value="{{ $subject->id }}"
                                                @selected(
                                                    (string) old('subject_id')
                                                        === (string) $subject->id
                                                )
                                            >
                                                {{ $subject->code }}
                                                — {{ $subject->name }}
                                            </option>

                                        @endforeach

                                    </select>

                                    @error('subject_id')

                                        <span class="cbt-field-error">
                                            {{ $message }}
                                        </span>

                                    @enderror

                                </div>

                                <div class="cbt-field">

                                    <label
                                        for="type"
                                        class="cbt-field-label"
                                    >
                                        Jenis Soal
                                    </label>

                                    <select
                                        id="type"
                                        name="type"
                                        class="cbt-input"
                                        required
                                    >

                                        <option value="">
                                            Pilih Jenis Soal
                                        </option>

                                        @foreach ($types as $questionType)

                                            <option
                                                value="{{ $questionType->value }}"
                                                @selected(
                                                    old('type')
                                                        === $questionType->value
                                                )
                                            >
                                                {{ $questionType->label() }}
                                            </option>

                                        @endforeach

                                    </select>

                                    @error('type')

                                        <span class="cbt-field-error">
                                            {{ $message }}
                                        </span>

                                    @enderror

                                </div>

                            @endif

                            <x-ui.input
                                name="title"
                                label="Judul Internal"
                                :value="$version?->title"
                                placeholder="Contoh: Persamaan Linear 01"
                                maxlength="150"
                                required
                            />

                            <p class="cbt-muted text-xs">
                                Judul internal digunakan untuk
                                mengidentifikasi dan mencari soal.
                                Judul bukan isi pertanyaan ujian.
                            </p>

                            <x-ui.input
                                name="competency"
                                label="Kompetensi / Materi"
                                :value="$version?->competency"
                                placeholder="Contoh: Persamaan linear satu variabel"
                                maxlength="255"
                            />

                            @error('question')

                                <p class="cbt-field-error">
                                    {{ $message }}
                                </p>

                            @enderror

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

                                    {{ $editing
                                        ? 'Simpan Metadata'
                                        : 'Buat Draft Soal' }}

                                </x-ui.button>

                            </div>

                        </form>

                    @endif

                </x-ui.card>
                
                @if ($editing)
                    @include('question-bank.partials.lifecycle')
                @endif

                @if ($editing)
                    <x-ui.card title="Format & Media">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <p class="cbt-muted text-sm">
                                Kelola format teks, gambar, tabel, rumus, dan stimulus soal.
                            </p>
                            <a href="{{ route($routePrefix.'.rich.edit', $question->id) }}"
                            class="cbt-button cbt-button-secondary">
                                {{ $readOnly ? 'Lihat Format & Media' : 'Kelola Format & Media' }}
                            </a>
                        </div>
                    </x-ui.card>
                @endif

                @if ($editing && ! $readOnly)
                    @if ($question->type->usesOptions())
                        @include('question-bank.partials.objective-editor')
                    @else
                        @include('question-bank.partials.written-editor')
                    @endif
                @endif

            </div>

            <div class="space-y-6">

                @if ($editing)

                    <x-ui.card title="Informasi Versi">

                        <div class="space-y-4">

                            <div>
                                <p class="cbt-muted text-xs">ID Soal</p>

                                <p class="mt-1 font-semibold">
                                    #{{ $question->id }}
                                </p>
                            </div>

                            <div>
                                <p class="cbt-muted text-xs">Versi Terbaru</p>

                                <p class="mt-1 font-semibold">
                                    V{{ $version->version_number }}
                                </p>
                            </div>

                            <div>
                                <p class="cbt-muted mb-1 text-xs">Status</p>

                                <x-ui.badge
                                    :variant="$version->isDraft()
                                        ? 'warning'
                                        : 'success'"
                                >
                                    {{ $version->status->label() }}
                                </x-ui.badge>
                            </div>

                            <div>
                                <p class="cbt-muted text-xs">Pembuat</p>

                                <p class="mt-1 font-medium">
                                    {{ $question->creator->name }}
                                </p>
                            </div>

                            <div>
                                <p class="cbt-muted text-xs">
                                    Terakhir Diperbarui
                                </p>

                                <p class="mt-1 text-sm">
                                    {{ $version->updated_at
                                        ->copy()
                                        ->setTimezone(auth()->user()->school->timezone)
                                        ->format('d/m/Y H:i') }}
                                </p>
                            </div>

                        </div>

                    </x-ui.card>

                @else

                    <x-ui.card title="Panduan Jenis Soal">

                        <div class="space-y-4">

                            @foreach ($types as $questionType)

                                <div>

                                    <p class="text-sm font-semibold">
                                        {{ $questionType->label() }}
                                    </p>

                                    <p class="cbt-muted mt-1 text-xs">
                                        {{ $questionType->description() }}
                                    </p>

                                </div>

                            @endforeach

                        </div>

                    </x-ui.card>

                @endif

                <x-ui.card title="Kesiapan Soal">

                    <div class="space-y-3">

                        @if ($editing && $version->prompt !== null)

                            <div class="flex items-center gap-2">
                                <x-icon
                                    name="check"
                                    :size="18"
                                    class="text-emerald-500"
                                />

                                <span class="text-sm">
                                    Isi pertanyaan tersimpan
                                </span>
                            </div>

                            @if ($version->scoring_config !== null)

                                <div class="flex items-center gap-2">
                                    <x-icon
                                        name="check"
                                        :size="18"
                                        class="text-emerald-500"
                                    />

                                    <span class="text-sm">
                                        Konfigurasi jawaban tersimpan
                                    </span>
                                </div>

                            @endif

                        @else

                            <p class="cbt-muted text-sm">
                                Isi pertanyaan dan konfigurasi jawaban
                                belum tersedia.
                            </p>

                        @endif

                        <p class="cbt-muted text-xs">
                            Soal berstatus draft belum dapat digunakan dalam ujian.
                        </p>

                    </div>

                </x-ui.card>

            </div>

        </div>

    @endif

</div>

@endsection