@extends('layouts.staff')
@php
    $editing = $period !== null;
    $archived = $editing && $period->isArchived();
    $lockedDates = $editing && $period->packages_count > 0;
@endphp
@section('title', 'Periode Ujian - '.auth()->user()->school->displayAppName())
@section('page-title', 'Periode Ujian')
@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-bold">{{ $editing ? 'Kelola Periode Ujian' : 'Tambah Periode Ujian' }}</h1>
        <a href="{{ route('admin.exam-periods.index') }}" class="cbt-button cbt-button-secondary">Kembali</a>
    </div>
    @if($errors->any())<x-ui.card><div role="alert" class="text-sm text-red-600 dark:text-red-400"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></x-ui.card>@endif
    <x-ui.card title="Informasi Periode">
        @if($editing)
            <div class="mb-5 grid gap-3 sm:grid-cols-2">
                <div><p class="cbt-muted text-xs">Kode</p><p class="font-medium">{{ $period->code }}</p></div>
                <div><p class="cbt-muted text-xs">Kalender</p><p class="font-medium">{{ $period->isIndependent() ? 'Independen' : $period->academicYear->label.' / '.($period->semester->number === 1 ? 'Ganjil' : 'Genap') }}</p></div>
            </div>
        @endif
        @if($archived)
            <div class="space-y-2"><x-ui.badge variant="neutral">Diarsipkan</x-ui.badge><p>{{ $period->name }}</p><p>{{ $period->starts_on->format('d/m/Y') }} – {{ $period->ends_on->format('d/m/Y') }}</p></div>
        @else
            <form method="POST" action="{{ $editing ? route('admin.exam-periods.update',$period->id) : route('admin.exam-periods.store') }}" class="space-y-4"
                @unless($editing) x-data="{ calendar: @js(old('calendar_mode') === 'independent' ? 'independent' : 'academic') }" @endunless>
                @csrf
                @if($editing)
                    @method('PATCH')
                    <input type="hidden" name="revision" value="{{ old('revision',$period->revision) }}">
                @else
                    <div class="cbt-field">
                        <label for="calendar_mode" class="cbt-field-label">Kalender</label>
                        <select id="calendar_mode" name="calendar_mode" class="cbt-input w-full" x-model="calendar">
                            <option value="academic">Kalender akademik</option>
                            <option value="independent">Independen</option>
                        </select>
                    </div>
                    <div class="cbt-field" x-show="calendar === 'academic'"><label for="semester_id" class="cbt-field-label">Tahun Ajaran / Semester</label>
                        <select id="semester_id" name="semester_id" class="cbt-input w-full" :required="calendar === 'academic'" :disabled="calendar !== 'academic'">
                            <option value="">Pilih semester</option>
                            @foreach($semesters as $semester)
                                <option value="{{ $semester->id }}" @selected((string)old('semester_id') === (string)$semester->id)>{{ $years[$semester->academic_year_id] }} / {{ $semester->number === 1 ? 'Ganjil' : 'Genap' }} ({{ $semester->starts_on->format('d/m/Y') }} – {{ $semester->ends_on->format('d/m/Y') }})</option>
                            @endforeach
                        </select>
                    </div>
                    <x-ui.input name="code" label="Kode Periode" maxlength="30" required placeholder="Contoh: PAS-2026" />
                @endif
                <x-ui.input name="name" label="Nama Periode" :value="$period?->name" maxlength="150" required placeholder="Penilaian Akhir Semester" />
                <div class="grid gap-3 sm:grid-cols-2">
                    @if($lockedDates)
                        <div><p class="cbt-muted text-xs">Tanggal Mulai</p><p>{{ $period->starts_on->format('d/m/Y') }}</p><input type="hidden" name="starts_on" value="{{ $period->starts_on->format('Y-m-d') }}"></div>
                        <div><p class="cbt-muted text-xs">Tanggal Selesai</p><p>{{ $period->ends_on->format('d/m/Y') }}</p><input type="hidden" name="ends_on" value="{{ $period->ends_on->format('Y-m-d') }}"></div>
                    @else
                        <x-ui.input name="starts_on" label="Tanggal Mulai" type="date" :value="$period?->starts_on?->format('Y-m-d')" required />
                        <x-ui.input name="ends_on" label="Tanggal Selesai" type="date" :value="$period?->ends_on?->format('Y-m-d')" required />
                    @endif
                </div>
                @if($lockedDates)<p class="cbt-muted text-sm">Tanggal periode terkunci karena sudah memiliki paket ujian.</p>@endif
                <div class="flex justify-end"><x-ui.button type="submit">Simpan Periode</x-ui.button></div>
            </form>
        @endif
    </x-ui.card>
    @if($editing && !$archived)
        <x-ui.card title="Paket Ujian">
            <div class="flex flex-wrap justify-between gap-3 items-center"><p>{{ $period->packages_count }} paket ujian</p><a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-packages.index',['period_id'=>$period->id]) }}">Lihat Paket Ujian</a></div>
        </x-ui.card>
        @if(!$lockedDates)
            <x-ui.card title="Arsipkan Periode">
                <form method="POST" action="{{ route('admin.exam-periods.archive',$period->id) }}" class="space-y-3">
                    @csrf @method('PATCH')
                    <input type="hidden" name="revision" value="{{ $period->revision }}">
                    <p class="cbt-muted text-sm">Periode kosong yang diarsipkan tetap tersimpan dalam riwayat dan tidak dapat digunakan untuk membuat paket baru.</p>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required> Saya yakin ingin mengarsipkan periode ini.</label>
                    <x-ui.button type="submit" variant="danger">Arsipkan Periode</x-ui.button>
                </form>
            </x-ui.card>
        @endif
    @endif
</div>
@endsection
