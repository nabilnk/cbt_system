@extends('layouts.staff')
@section('title', 'Peserta Independen')
@section('page-title', 'Peserta Independen')
@section('content')
    <div class="space-y-6">
        <x-ui.card :title="$student ? 'Kelola Peserta Independen' : 'Tambah Peserta Independen'">
            <form method="POST" action="{{ $student ? route('admin.students.update', $student) : route('admin.students.store') }}" class="space-y-4">
                @csrf
                @if($student)
                    @method('PATCH')
                @else
                    <input type="hidden" name="account_context" value="independent">
                @endif
                <x-ui.input name="name" label="Nama Lengkap" :value="$student?->name" maxlength="255" required />
                <x-ui.input name="participant_number" label="Nomor Peserta" :value="$student?->participant_number" maxlength="40" required />
                @if($student)
                    <label for="is_active" class="cbt-field-label">Status Akun</label>
                    <select id="is_active" name="is_active" class="cbt-input">
                        <option value="1" @selected((bool) old('is_active', $student->is_active))>Aktif</option>
                        <option value="0" @selected(!(bool) old('is_active', $student->is_active))>Nonaktif</option>
                    </select>
                @endif
                <x-ui.button type="submit">Simpan Peserta</x-ui.button>
                <a href="{{ route('admin.students.index') }}" class="cbt-button cbt-button-secondary">Kembali</a>
            </form>
        </x-ui.card>
        @if($student)
            <x-ui.card title="Reset Kata Sandi">
                <form method="POST" action="{{ route('admin.students.password', $student) }}" class="space-y-4">
                    @csrf @method('PATCH')
                    <x-ui.input name="password" label="Kata Sandi Baru" type="password" minlength="12" autocomplete="new-password" required />
                    <x-ui.input name="password_confirmation" label="Ulangi Kata Sandi" type="password" minlength="12" autocomplete="new-password" required />
                    <x-ui.button type="submit">Reset Kata Sandi</x-ui.button>
                </form>
            </x-ui.card>
        @endif
    </div>
@endsection
