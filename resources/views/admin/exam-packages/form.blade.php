@extends('layouts.staff')
@php
    $editing = $package !== null;
    $readOnly = $editing && (!$version->isDraft() || $package->period->isArchived() || !$package->subject->is_active);
@endphp
@section('title', 'Paket Ujian - ' . auth()->user()->school->displayAppName())
@section('page-title', 'Paket Ujian')
@section('content')
    <div class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">{{ $editing ? 'Kelola Paket Ujian' : 'Buat Paket Ujian' }}</h1><a
                href="{{ route('admin.exam-packages.index') }}" class="cbt-button cbt-button-secondary">Kembali</a>
        </div>
        @if($errors->any())<x-ui.card>
            <div role="alert" class="text-sm text-red-600 dark:text-red-400">
                <ul class="list-disc pl-5">@foreach($errors->all() as $error)
                <li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        </x-ui.card>@endif
        <x-ui.card title="Informasi Ujian">
            @if($editing)
                <div class="grid gap-3 sm:grid-cols-2 mb-5">
                    <div>
                        <p class="cbt-muted text-xs">Periode</p>
                        <p>{{ $package->period->name }}</p>
                    </div>
                    <div>
                        <p class="cbt-muted text-xs">Mata Pelajaran</p>
                        <p>{{ $package->subject->name }}</p>
                    </div>
                    <div>
                        <p class="cbt-muted text-xs">Versi</p>
                        <p>V{{ $version->version_number }}</p>
                    </div>
                    <div>
                        <p class="cbt-muted text-xs">Status</p><x-ui.badge :variant="$version->isDraft() ? 'warning' : 'success'">{{ $version->isDraft() ? 'Draft' : 'Dipublikasikan' }}</x-ui.badge>
                    </div>
                </div>
            @endif
            @if($readOnly)
                <p class="font-semibold">{{ $version->title }}</p>
                <p class="whitespace-pre-wrap">{{ $version->description }}</p>
                <p class="cbt-muted text-sm mt-3">Paket tidak dapat diedit pada kondisi saat ini.</p>
            @elseif(!$editing && ($periods->isEmpty() || $subjects->isEmpty()))
                <x-ui.empty-state title="Data belum tersedia"
                    description="Tambahkan periode ujian dan mata pelajaran aktif sebelum membuat paket." icon="clipboard" />
                <a href="{{ route('admin.exam-periods.create') }}" class="cbt-button cbt-button-secondary">Tambah Periode</a>
            @else
                <form method="POST"
                    action="{{ $editing ? route('admin.exam-packages.update', $package->id) : route('admin.exam-packages.store') }}"
                    class="space-y-4">
                    @csrf
                    @if($editing)
                        @method('PATCH')
                        <input type="hidden" name="version_id" value="{{ old('version_id', $version->id) }}">
                        <input type="hidden" name="draft_revision" value="{{ old('draft_revision', $version->draft_revision) }}">
                    @else
                        <div class="cbt-field"><label for="exam_period_id" class="cbt-field-label">Periode Ujian</label><select
                                id="exam_period_id" name="exam_period_id" class="cbt-input w-full" required>
                                <option value="">Pilih periode</option>@foreach($periods as $period)
                                    <option value="{{ $period->id }}" @selected((string) old('exam_period_id') === (string) $period->id)>
                                        {{ $period->name }} ({{ $period->code }})
                                </option>@endforeach
                            </select></div>
                        <div class="cbt-field"><label for="subject_id" class="cbt-field-label">Mata Pelajaran</label><select
                                id="subject_id" name="subject_id" class="cbt-input w-full" required>
                                <option value="">Pilih mata pelajaran</option>@foreach($subjects as $subject)
                                    <option value="{{ $subject->id }}" @selected((string) old('subject_id') === (string) $subject->id)>
                                        {{ $subject->name }}
                                </option>@endforeach
                            </select></div>
                    @endif
                    <x-ui.input name="title" label="Nama Ujian" :value="$version?->title" maxlength="150" required
                        placeholder="Contoh: PAS Matematika Kelas X" />
                    <div class="cbt-field"><label for="description" class="cbt-field-label">Deskripsi
                            (Opsional)</label><textarea id="description" name="description" class="cbt-input w-full resize-y"
                            rows="5" maxlength="5000">{{ old('description', $version?->description) }}</textarea></div>
                    <div class="flex justify-end"><x-ui.button type="submit">Simpan Paket</x-ui.button></div>
                </form>
            @endif
        </x-ui.card>
        @if($editing)
            <x-ui.card title="Pengaturan Ujian">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="font-medium">
                            {{ $version->exam_config === null ? 'Belum dikonfigurasi' : 'Pengaturan tersimpan' }}
                        </p>
                        @if($version->exam_config !== null)
                            <p class="cbt-muted text-sm">{{ $version->exam_config['duration_minutes'] }} menit ·
                                {{ $version->targetClasses()->count() }} kelas
                            </p>
                        @endif
                    </div>
                    <a class="cbt-button cbt-button-secondary"
                        href="{{ route('admin.exam-packages.configuration.edit', $package->id) }}">{{ $readOnly ? 'Lihat Pengaturan' : 'Kelola Pengaturan' }}</a>
                </div>
            </x-ui.card>
        @endif

        @if($editing)
            <x-ui.card title="Daftar Soal">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="font-medium">{{ $version->questionAssignments()->count() }} soal dipilih</p>
                        @if($version->exam_config === null)
                            <p class="cbt-muted text-sm">Simpan pengaturan ujian sebelum menyusun soal.</p>
                        @endif
                    </div>
                    <a class="cbt-button cbt-button-secondary"
                        href="{{ route('admin.exam-packages.questions.edit', $package->id) }}">{{ $readOnly ? 'Lihat Daftar Soal' : 'Kelola Daftar Soal' }}</a>
                </div>
            </x-ui.card>
        @endif

        @if($editing)
            <x-ui.card title="Latihan Ujian">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        @if($version->practice_config !== null)
                            <p class="font-medium">{{ $version->practiceAssignments()->count() }} soal ·
                                {{ $version->practice_config['duration_minutes'] }} menit
                            </p>
                            <p class="cbt-muted text-sm">{{ $version->practice_config['required'] ? 'Latihan wajib sebelum ujian utama.' : 'Latihan nonaktif.' }}</p>
                        @else
                            <p class="cbt-muted text-sm">Pengaturan latihan belum disimpan.</p>
                        @endif
                    </div>
                    <a class="cbt-button cbt-button-secondary"
                        href="{{ route('admin.exam-packages.practice.edit', $package->id) }}">{{ $readOnly ? 'Lihat Latihan' : 'Kelola Latihan' }}</a>
                </div>
            </x-ui.card>
        @endif

        @if($editing)
            <x-ui.card title="Publikasi dan Riwayat Versi">
                <div class="space-y-3">
                    <a class="cbt-button cbt-button-secondary"
                        href="{{ route('admin.exam-packages.versions.index', $package->id) }}">Riwayat Versi</a>
                    @if(!$package->period->isArchived() && $package->subject->is_active)
                        @if($version->isDraft())
                            <p class="cbt-muted text-sm">Periksa pengaturan ujian, soal utama, latihan, dan kelas sebelum publikasi.
                                Paket yang dipublikasikan tidak dapat diubah.</p>
                            <form method="POST" action="{{ route('admin.exam-packages.publish', $package->id) }}" class="space-y-3">
                                @csrf
                                <input type="hidden" name="version_id" value="{{ $version->id }}">
                                <input type="hidden" name="draft_revision" value="{{ $version->draft_revision }}">
                                <label class="flex items-center gap-2"><input type="checkbox" name="confirm" value="1" required> Saya
                                    telah memeriksa kelengkapan paket.</label>
                                <x-ui.button type="submit">Publikasikan Paket</x-ui.button>
                            </form>
                        @elseif($version->status === 'published' && $version->published_at !== null)
                            <p class="cbt-muted text-sm">Untuk melakukan perubahan, buat draft revisi baru. Sesi yang menggunakan versi
                                ini tetap menggunakan versi sebelumnya.</p>
                            <form method="POST" action="{{ route('admin.exam-packages.revise', $package->id) }}" class="space-y-3">
                                @csrf
                                <input type="hidden" name="version_id" value="{{ $version->id }}">
                                <input type="hidden" name="draft_revision" value="{{ $version->draft_revision }}">
                                <label class="flex items-center gap-2"><input type="checkbox" name="confirm" value="1" required> Buat
                                    draft revisi dari versi ini.</label>
                                <x-ui.button type="submit">Buat Revisi</x-ui.button>
                            </form>
                        @endif
                    @endif
                </div>
            </x-ui.card>
        @endif

        @if($editing && $version->isDraft())
        <p class="cbt-muted text-sm">Paket berstatus draft belum dapat digunakan dalam ujian.</p>@endif
    </div>
@endsection