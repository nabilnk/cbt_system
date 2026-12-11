
@extends('layouts.auth')

@php
    $isStudent = $portal === 'student';

    $portalLabel = $isStudent
        ? 'Portal Siswa'
        : 'Portal Admin & Guru';

    $field = $isStudent ? 'nisn' : 'email';

    $action = $isStudent
        ? route('student.login.store')
        : route('staff.login.store');

    $features = $isStudent
        ? [
            'Ujian aman dan terstruktur',
            'Waktu ujian tersinkronisasi',
            'Hasil sesuai jadwal publikasi',
        ]
        : [
            'Akses sesuai peran pengguna',
            'Manajemen ujian dan bank soal',
            'Laporan nilai dan monitoring',
        ];
@endphp

@section('title', 'Masuk - '.$portalLabel.' - '.$school->displayAppName())

@section('content')

<main
    class="auth-shell {{ $isStudent ? 'auth-student' : 'auth-staff' }}"
    x-data="loginPortal"
    x-bind:data-theme="dark ? 'dark' : 'light'"
>

    <!-- Left Branding Panel -->
    <section class="auth-brand-panel">

        <div class="auth-brand-content">

            <div class="auth-brand">

                <div class="auth-brand-logo">

                    <x-school-logo :school="$school" :size="36" />

                </div>

                <div>
                    <div class="auth-brand-name">
                        {{ $school->displayAppName() }}
                    </div>

                    <div class="auth-brand-school">
                        {{ $school->name }}
                    </div>
                </div>

            </div>

            <h1 class="auth-brand-heading">

                @if ($isStudent)
                    Selamat Datang di
                    <span>Smart Exam Portal</span>
                @else
                    Portal
                    <span>Pengajar</span>
                @endif

            </h1>

            <p class="auth-brand-description">

                @if ($isStudent)
                    Akses ujian sekolah dalam satu portal
                    yang terstruktur, aman, dan mudah digunakan.
                @else
                    Kelola ujian, bank soal, peserta, dan sesi
                    ujian melalui satu sistem yang terintegrasi.
                @endif

            </p>

            <div class="auth-features">

                @foreach ($features as $feature)

                    <div class="auth-feature">

                        <span class="auth-feature-icon">

                            <svg
                                width="16"
                                height="16"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <path d="M20 6L9 17L4 12"/>
                            </svg>

                        </span>

                        <span>{{ $feature }}</span>

                    </div>

                @endforeach

            </div>

        </div>

        <div class="auth-brand-footer">
            Computer Based Test
        </div>

    </section>

    <!-- Right Login Panel -->
    <section class="auth-form-panel">

        <button
            type="button"
            class="auth-theme-button"
            x-on:click="toggleTheme()"
            x-bind:aria-label="dark ? 'Aktifkan mode terang' : 'Aktifkan mode gelap'"
            x-bind:aria-pressed="dark.toString()"
        >

            <svg
                x-show="!dark"
                width="19"
                height="19"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M20.9 13.3A9 9 0 1 1 10.7 3.1A7 7 0 0 0 20.9 13.3Z"/>
            </svg>

            <svg
                x-show="dark"
                x-cloak
                width="19"
                height="19"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.8"
                stroke-linecap="round"
                aria-hidden="true"
            >
                <circle cx="12" cy="12" r="4"/>
                <path d="M12 2V4M12 20V22M2 12H4M20 12H22"/>
                <path d="M5 5L6.5 6.5M17.5 17.5L19 19"/>
                <path d="M19 5L17.5 6.5M6.5 17.5L5 19"/>
            </svg>

        </button>

        <div class="auth-form-wrapper">

            <span class="auth-portal-label">
                <span class="auth-status-dot"></span>
                {{ $portalLabel }}
            </span>

            <h2 class="auth-form-heading">
                Masuk
            </h2>

            <p class="auth-form-description">

                @if ($isStudent)
                    Masukkan NISN dan password
                    untuk melanjutkan.
                @else
                    Masukkan email dan password
                    akun Anda.
                @endif

            </p>

            @if (session('status'))

                <div class="auth-alert auth-alert-success"
                     role="status">
                    {{ session('status') }}
                </div>

            @endif

            @error('auth')

                <div class="auth-alert auth-alert-error"
                     role="alert">
                    {{ $message }}
                </div>

            @enderror

            <form
                method="POST"
                action="{{ $action }}"
                class="auth-form"
                x-on:submit="submitting = true"
                x-on:pageshow.window="submitting = false"
            >

                @csrf

                @if ($isStudent)
                    <div class="auth-field">
                        <label for="identity_type">Masuk dengan</label>
                        <select id="identity_type" name="identity_type" class="auth-input" x-model="identityType"
                            x-init="identityType = @js(old('identity_type') === 'participant_number' ? 'participant_number' : 'nisn')">
                            <option value="nisn">NISN</option>
                            <option value="participant_number">Nomor peserta</option>
                        </select>
                    </div>
                    <div class="auth-field" x-show="identityType === 'participant_number'" x-cloak>
                        <label for="participant_number">Nomor peserta</label>
                        <input id="participant_number" name="participant_number" class="auth-input" maxlength="40"
                            value="{{ is_string(old('participant_number')) ? old('participant_number') : '' }}"
                            :disabled="identityType !== 'participant_number'" :required="identityType === 'participant_number'">
                        @error('participant_number')<span class="auth-field-error">{{ $message }}</span>@enderror
                    </div>
                @endif
                <div class="auth-field" @if ($isStudent) x-show="identityType === 'nisn'" @endif>

                    <label for="{{ $field }}">
                        {{ $isStudent ? 'NISN' : 'Email' }}
                    </label>

                    <div class="auth-input-wrapper">

                        <span class="auth-input-icon">

                            @if ($isStudent)

                                <svg
                                    width="19"
                                    height="19"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <rect x="3" y="5"
                                          width="18" height="14" rx="2"/>
                                    <circle cx="8" cy="11" r="2"/>
                                    <path d="M5 16C5 13 11 13 11 16"/>
                                    <path d="M14 10H18M14 14H18"/>
                                </svg>

                            @else

                                <svg
                                    width="19"
                                    height="19"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <rect x="3" y="5"
                                          width="18" height="14" rx="2"/>
                                    <path d="M3 7L12 13L21 7"/>
                                </svg>

                            @endif

                        </span>

                        <input
                            id="{{ $field }}"
                            name="{{ $field }}"
                            type="{{ $isStudent ? 'text' : 'email' }}"
                            value="{{ is_string(old($field)) ? old($field) : '' }}"
                            class="auth-input {{ $errors->has($field) ? 'auth-input-error' : '' }}"
                            placeholder="{{ $isStudent ? 'Masukkan NISN Anda' : 'nama@sekolah.id' }}"
                            autocomplete="username"
                            autocapitalize="none"
                            spellcheck="false"
                            @if ($isStudent)
                                inputmode="numeric"
                                maxlength="10"
                                pattern="[0-9]{10}"
                                :disabled="identityType !== 'nisn'"
                            @else
                                maxlength="255"
                            @endif
                            aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}"
                            @if ($isStudent) :required="identityType === 'nisn'" @else required @endif
                        >

                    </div>

                    @error($field)
                        <span class="auth-field-error">
                            {{ $message }}
                        </span>
                    @enderror

                </div>

                <!-- Password -->
                <div class="auth-field">

                    <label for="password">
                        Password
                    </label>

                    <div class="auth-input-wrapper">

                        <span class="auth-input-icon">

                            <svg
                                width="19"
                                height="19"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.7"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <rect x="5" y="10"
                                      width="14" height="11" rx="2"/>
                                <path d="M8 10V7A4 4 0 0 1 16 7V10"/>
                                <path d="M12 14V17"/>
                            </svg>

                        </span>

                        <input
                            id="password"
                            name="password"
                            type="password"
                            x-bind:type="showPassword ? 'text' : 'password'"
                            class="auth-input auth-password-input {{ $errors->has('password') ? 'auth-input-error' : '' }}"
                            placeholder="Masukkan password"
                            autocomplete="current-password"
                            maxlength="72"
                            aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                            required
                        >

                        <button
                            type="button"
                            class="auth-password-toggle"
                            x-on:click="showPassword = !showPassword"
                            x-bind:aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                            x-bind:aria-pressed="showPassword.toString()"
                        >

                            <svg
                                x-show="!showPassword"
                                width="19"
                                height="19"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.7"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <path d="M2 12S6 5 12 5S22 12 22 12S18 19 12 19S2 12 2 12Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>

                            <svg
                                x-show="showPassword"
                                x-cloak
                                width="19"
                                height="19"
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.7"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                aria-hidden="true"
                            >
                                <path d="M3 3L21 21"/>
                                <path d="M10 5C17 4 22 12 22 12C21 14 20 15 18 16"/>
                                <path d="M6 6C3 8 2 12 2 12C5 18 11 21 16 18"/>
                            </svg>

                        </button>

                    </div>

                    @error('password')
                        <span class="auth-field-error">
                            {{ $message }}
                        </span>
                    @enderror

                </div>

                <!-- Remember Me: Staff Only -->
                @unless ($isStudent)

                    <label class="auth-remember">

                        <input
                            type="checkbox"
                            name="remember"
                            value="1"
                            @checked(old('remember'))
                        >

                        <span>Ingat saya</span>

                    </label>

                    @error('remember')
                        <span class="auth-field-error">
                            {{ $message }}
                        </span>
                    @enderror

                @endunless

                <!-- Submit -->
                <button
                    type="submit"
                    class="auth-submit"
                    x-bind:disabled="submitting"
                >

                    <svg
                        x-show="!submitting"
                        width="19"
                        height="19"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path d="M14 4H20V20H14"/>
                        <path d="M3 12H15M11 8L15 12L11 16"/>
                    </svg>

                    <span
                        x-text="submitting ? 'Memproses...' : 'Masuk'"
                    >
                        Masuk
                    </span>

                </button>

            </form>

            <!-- Portal Navigation -->
            <div class="auth-portal-switch">

                @if ($isStudent)

                    <span>Admin atau guru?</span>

                    <a href="{{ route('staff.login') }}">
                        Login Admin/Guru
                    </a>

                @else

                    <span>Peserta ujian?</span>

                    <a href="{{ route('login') }}">
                        Portal Siswa
                    </a>

                @endif

            </div>

            <div class="auth-help">
                Hubungi administrator sekolah jika mengalami
                kendala saat masuk.
            </div>

        </div>

        <footer class="auth-form-footer">
            &copy; {{ now()->year }} {{ $school->name }}.
            Hak cipta dilindungi.
        </footer>

    </section>

</main>

@endsection
