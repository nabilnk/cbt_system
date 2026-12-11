@extends('layouts.staff')

@php
    $editing = $teacher !== null;
    $heading = $editing ? 'Kelola Guru' : 'Tambah Guru';
@endphp

@section('title', $heading.' - '.auth()->user()->school->displayAppName())
@section('page-title', 'User Guru')

@section('content')

<div class="space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">

        <div>
            <h1 class="text-2xl font-bold tracking-tight">
                {{ $heading }}
            </h1>

            <p class="cbt-muted mt-1 text-sm">
                {{ $editing
                    ? 'Kelola akun dan penugasan '.$teacher->name
                    : 'Buat akun Guru untuk mengakses aplikasi CBT.' }}
            </p>
        </div>

        <a
            href="{{ route('admin.teachers.index') }}"
            class="cbt-button cbt-button-secondary"
        >
            Kembali
        </a>

    </div>

    <div class="grid items-start gap-6 {{ $editing ? 'xl:grid-cols-2' : '' }}">

        <!-- Account Information -->

        <x-ui.card title="Informasi Akun Guru">

            <form
                method="POST"
                action="{{ $editing
                    ? route('admin.teachers.update', $teacher->id)
                    : route('admin.teachers.store') }}"
                class="space-y-5"
            >

                @csrf

                @if ($editing)
                    @method('PATCH')
                @endif

                <x-ui.input
                    name="name"
                    label="Nama Lengkap"
                    :value="$teacher?->name"
                    maxlength="255"
                    required
                />

                <x-ui.input
                    name="email"
                    label="Email"
                    type="email"
                    :value="$teacher?->email"
                    maxlength="255"
                    required
                />

                @unless ($editing)

                    <x-ui.input
                        name="password"
                        label="Password"
                        type="password"
                        minlength="12"
                        maxlength="72"
                        autocomplete="new-password"
                        required
                    />

                    <x-ui.input
                        name="password_confirmation"
                        label="Konfirmasi Password"
                        type="password"
                        minlength="12"
                        maxlength="72"
                        autocomplete="new-password"
                        required
                    />

                    <p class="cbt-muted text-xs">
                        Gunakan password minimal 12 karakter.
                        Password tidak dapat dilihat kembali setelah disimpan.
                    </p>

                @endunless

                <div class="cbt-field">

                    <label for="is_active" class="cbt-field-label">
                        Status Akun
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
                                    $editing ? (int) $teacher->is_active : 1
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
                                    $editing ? (int) $teacher->is_active : 1
                                ) === '0'
                            )
                        >
                            Nonaktif
                        </option>

                    </select>

                    @error('is_active')
                        <span class="cbt-field-error">{{ $message }}</span>
                    @enderror

                    <p class="cbt-muted text-xs">
                        Guru nonaktif tidak dapat login atau
                        menggunakan penugasan akademiknya.
                    </p>

                </div>

                <div
                    class="flex justify-end gap-2 border-t pt-5"
                    style="border-color: var(--cbt-border)"
                >

                    <a
                        href="{{ route('admin.teachers.index') }}"
                        class="cbt-button cbt-button-secondary"
                    >
                        Batal
                    </a>

                    <x-ui.button type="submit">
                        {{ $editing
                            ? 'Simpan Perubahan'
                            : 'Simpan Akun Guru' }}
                    </x-ui.button>

                </div>

            </form>

        </x-ui.card>

        <!-- Password Reset -->

        @if ($editing)

            <x-ui.card title="Reset Password Guru">

                <form
                    method="POST"
                    action="{{ route('admin.teachers.password', $teacher->id) }}"
                    class="space-y-5"
                >

                    @csrf
                    @method('PATCH')

                    <div class="rounded-lg bg-amber-500/10 p-3">

                        <p class="text-sm" style="color: var(--cbt-warning)">
                            Reset password akan mengganti password lama
                            dan mencabut session login Guru yang tersimpan.
                        </p>

                    </div>

                    <x-ui.input
                        name="password"
                        label="Password Baru"
                        type="password"
                        minlength="12"
                        maxlength="72"
                        autocomplete="new-password"
                        required
                    />

                    <x-ui.input
                        name="password_confirmation"
                        label="Konfirmasi Password Baru"
                        type="password"
                        minlength="12"
                        maxlength="72"
                        autocomplete="new-password"
                        required
                    />

                    <div class="flex justify-end">

                        <x-ui.button type="submit" variant="danger">
                            Reset Password
                        </x-ui.button>

                    </div>

                </form>

            </x-ui.card>

        @endif

    </div>

    @if ($editing)

        @include('admin.teachers.assignments')
        <x-ui.card title="Penugasan Periode Independen">
            <form method="POST" action="{{ route('admin.teachers.assignments.independent', $teacher) }}" class="space-y-3">
                @csrf
                <label for="independent-period" class="cbt-field-label">Periode</label>
                <select id="independent-period" name="exam_period_id" class="cbt-input" required>
                    <option value="">Pilih periode</option>
                    @foreach($independentPeriods as $period)
                        <option value="{{ $period->id }}">{{ $period->name }} · {{ $period->code }}</option>
                    @endforeach
                </select>
                <label for="independent-subject" class="cbt-field-label">Mata Pelajaran</label>
                <select id="independent-subject" name="subject_id" class="cbt-input" required>
                    <option value="">Pilih mata pelajaran</option>
                    @foreach($subjects as $subject)
                        <option value="{{ $subject->id }}">{{ $subject->name }}</option>
                    @endforeach
                </select>
                <label for="independent-status" class="cbt-field-label">Status</label>
                <select id="independent-status" name="is_active" class="cbt-input">
                    <option value="1">Aktif</option><option value="0">Nonaktif</option>
                </select>
                <x-ui.button type="submit" :disabled="$independentPeriods->isEmpty() || $subjects->isEmpty()">Simpan Penugasan</x-ui.button>
            </form>
            @foreach($independentAssignments as $assignment)
                <p class="cbt-muted mt-2 text-sm">
                    {{ $independentPeriods->find($assignment->exam_period_id)?->name ?? 'Periode tidak aktif' }} ·
                    {{ $subjects->find($assignment->subject_id)?->name ?? 'Mata pelajaran tidak aktif' }} ·
                    {{ $assignment->is_active ? 'Aktif' : 'Nonaktif' }}
                </p>
            @endforeach
        </x-ui.card>

    @endif

</div>

@endsection
