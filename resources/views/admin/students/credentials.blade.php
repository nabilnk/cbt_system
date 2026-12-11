@extends('layouts.staff')
@section('title', 'Akun peserta dibuat')
@section('page-title', 'Akun Peserta')
@section('content')
    <x-ui.card title="Akun peserta dibuat">
        <p>{{ $student->name }} · {{ $student->participant_number ?? $student->nisn }}</p>
        <p class="cbt-muted mt-2">Serahkan kata sandi awal ini kepada peserta secara privat. Gunakan reset kata sandi bila salinan hilang.</p>
        <p class="my-3 break-all font-mono">{{ $password }}</p>
        <a class="cbt-button cbt-button-secondary" href="{{ route('admin.students.edit', $student->id) }}">Kelola akun</a>
    </x-ui.card>
@endsection
