
@extends('layouts.staff')

@section('title', 'Pengaturan - '.$school->displayAppName())

@section('page-title', 'Pengaturan')

@section('content')

<div class="space-y-6">

    <div>

        <h1 class="text-2xl font-bold tracking-tight">
            Pengaturan Sekolah
        </h1>

        <p class="cbt-muted mt-1 text-sm">
            Kelola identitas, branding, dan informasi lisensi aplikasi.
        </p>

    </div>

    <div class="grid items-start gap-6 xl:grid-cols-3">

        <!-- Identity Settings -->

        <div class="xl:col-span-2">

            <x-ui.card title="Identitas dan Branding">

                <form
                    action="{{ route('admin.settings.update') }}"
                    method="POST"
                    enctype="multipart/form-data"
                    class="space-y-6"
                >

                    @csrf
                    @method('PATCH')

                    <!-- Current Logo -->

                    <div class="space-y-3">

                        <label class="cbt-field-label">
                            Logo Sekolah
                        </label>

                        <div class="flex flex-wrap items-center gap-5">

                            <div
                                class="grid h-24 w-24 shrink-0
                                       place-items-center rounded-xl border"
                                style="border-color: var(--cbt-border);
                                       background: var(--cbt-surface-alt);"
                            >

                                <x-school-logo
                                    :school="$school"
                                    :size="68"
                                />

                            </div>

                            <div class="min-w-0 flex-1 space-y-2">

                                <label
                                    for="logo"
                                    class="cbt-field-label"
                                >
                                    Unggah logo baru
                                </label>

                                <input
                                    type="file"
                                    id="logo"
                                    name="logo"
                                    accept="image/png,image/jpeg,image/webp"
                                    class="block w-full text-sm
                                           file:mr-3 file:rounded-lg
                                           file:border-0 file:bg-indigo-500/10
                                           file:px-4 file:py-2
                                           file:font-medium file:text-indigo-500"
                                >

                                <p class="cbt-muted text-xs leading-relaxed">
                                    PNG, JPG, JPEG, atau WebP.
                                    Maksimal 2 MB dan 2000 × 2000 piksel.
                                </p>

                                @error('logo')

                                    <p class="cbt-field-error">
                                        {{ $message }}
                                    </p>

                                @enderror

                                @if ($school->logo_path)

                                    <label
                                        class="flex items-center gap-2 text-sm"
                                    >

                                        <input
                                            type="checkbox"
                                            name="remove_logo"
                                            value="1"
                                            @checked(old('remove_logo'))
                                            class="accent-indigo-600"
                                        >

                                        <span style="color: var(--cbt-danger)">
                                            Hapus logo saat ini
                                        </span>

                                    </label>

                                @endif

                            </div>

                        </div>

                    </div>

                    <div
                        class="border-t"
                        style="border-color: var(--cbt-border)"
                    ></div>

                    <!-- School Name -->

                    <x-ui.input
                        name="name"
                        label="Nama Sekolah"
                        :value="$school->name"
                        maxlength="255"
                        required
                    />

                    <!-- App Name -->

                    <x-ui.input
                        name="app_name"
                        label="Nama Aplikasi"
                        :value="$school->displayAppName()"
                        maxlength="80"
                        required
                    />

                    <p class="cbt-muted text-xs leading-relaxed">

                        Nama sekolah, nama aplikasi, dan logo akan
                        digunakan pada halaman login dan layout utama.

                    </p>

                    <div
                        class="flex justify-end border-t pt-5"
                        style="border-color: var(--cbt-border)"
                    >

                        <x-ui.button type="submit">

                            <x-icon name="check" :size="18" />

                            Simpan Perubahan

                        </x-ui.button>

                    </div>

                </form>

            </x-ui.card>

        </div>

        <!-- Read-only School Information -->

        <x-ui.card title="Informasi Sekolah">

            <dl class="space-y-5">

                <div>

                    <dt class="cbt-muted text-xs">
                        Kode Sekolah
                    </dt>

                    <dd class="mt-1 break-all font-semibold">
                        {{ $school->code }}
                    </dd>

                </div>

                <div>

                    <dt class="cbt-muted text-xs">
                        Zona Waktu
                    </dt>

                    <dd class="mt-1 font-semibold">
                        {{ $school->timezone }}
                    </dd>

                </div>

                <div>

                    <dt class="cbt-muted text-xs">
                        Status Sekolah
                    </dt>

                    <dd class="mt-2">

                        <x-ui.badge
                            :variant="$school->is_active
                                ? 'success'
                                : 'danger'"
                        >

                            {{ $school->is_active
                                ? 'Aktif'
                                : 'Nonaktif' }}

                        </x-ui.badge>

                    </dd>

                </div>

            </dl>

            <p
                class="cbt-muted mt-5 border-t pt-4 text-xs leading-relaxed"
                style="border-color: var(--cbt-border)"
            >

                Informasi ini dikelola oleh operator sistem
                dan tidak dapat diubah melalui pengaturan sekolah.

            </p>

        </x-ui.card>

    </div>

    <!-- License Information -->

    @include('partials.license-summary', [
        'summary' => $licenseSummary,
    ])

</div>

@endsection
