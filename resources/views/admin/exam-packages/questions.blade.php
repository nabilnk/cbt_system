@extends('layouts.staff')
@section('title', 'Daftar Soal - '.auth()->user()->school->displayAppName())
@section('page-title', 'Daftar Soal')
@section('content')
<x-ui.read-only-detail title="Detail Versi Soal">
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold">Daftar Soal</h1><p class="cbt-muted text-sm">{{ $version->title }} · {{ $package->subject->name }} · V{{ $version->version_number }}</p></div>
        <a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-packages.edit',$package->id) }}">Kembali ke Paket</a>
    </div>
    @if($errors->any())
        <x-ui.card><div role="alert" class="text-sm text-red-600 dark:text-red-400">
            <p>Perubahan belum disimpan. Daftar di bawah menampilkan data terakhir yang tersimpan.</p>
            <ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div></x-ui.card>
    @endif
    @if($issues !== [])
        <x-ui.card title="Pemeriksaan Komposisi Tersimpan">
            <ul class="list-disc pl-5 text-sm text-amber-700 dark:text-amber-300">@foreach($issues as $issue)<li>{{ $issue }}</li>@endforeach</ul>
        </x-ui.card>
    @endif
    @if($readOnly || !$configured)
        <x-ui.card title="Soal Terpilih">
            @if(!$configured)
                <p class="cbt-muted text-sm mb-3">Simpan pengaturan ujian dan kelas peserta sebelum memilih soal.</p>
                <a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-packages.configuration.edit',$package->id) }}">Pengaturan Ujian</a>
            @endif
            @forelse($selected as $row)
                <div class="py-2 flex flex-wrap justify-between gap-2"><span>{{ $loop->iteration }}. {{ $row['title'] }} (V{{ $row['version_number'] }}) · {{ $row['type_label'] }}@if($weightMode === 'per_question') · {{ $row['weight_points'] }} poin @endif</span><a class="cbt-button cbt-button-secondary" href="{{ $row['detail_url'] }}" data-read-only-detail>Lihat</a></div>
            @empty
                <p class="cbt-muted text-sm">Belum ada soal yang dipilih.</p>
            @endforelse
        </x-ui.card>
    @else
        @php
            $seed = ['selected'=>$selected,'endpoint'=>route('admin.exam-packages.questions.catalog',$package->id),'limit'=>\App\Services\Exams\ExamQuestionService::MAX_QUESTIONS];
        @endphp
        <div x-data="examQuestions(@js($seed))" x-cloak class="space-y-6">
            <x-ui.card title="Bank Soal Publikasi">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="cbt-field"><label for="question-search" class="cbt-field-label">Cari Judul atau Kompetensi</label><input id="question-search" x-model="q" maxlength="150" :disabled="busy" @keydown.enter.prevent="load(1)" class="cbt-input w-full" placeholder="Cari soal..." /></div>
                    <div class="cbt-field"><label for="question-type" class="cbt-field-label">Jenis Soal</label><select id="question-type" x-model="type" :disabled="busy" class="cbt-input w-full"><option value="">Semua Jenis</option>@foreach($types as $type)<option value="{{ $type->value }}">{{ $type->label() }}</option>@endforeach</select></div>
                </div>
                <div class="mt-3 flex flex-wrap items-end gap-2">
                    <button type="button" class="cbt-button cbt-button-secondary" @click="load(1)" :disabled="busy">Cari</button>
                    <button type="button" class="cbt-button cbt-button-secondary" @click="addPage()" :disabled="busy || items.length === 0 || selected.length >= limit">Pilih Semua di Halaman Ini</button>
                    <div class="cbt-field"><label for="random-count" class="cbt-field-label">Jumlah Acak</label><input id="random-count" type="number" x-model.number="randomCount" min="1" max="200" :disabled="busy" class="cbt-input w-28" /></div>
                    <button type="button" class="cbt-button cbt-button-secondary" @click="random()" :disabled="busy || selected.length >= limit">Tambah Acak</button>
                </div>
                <p class="cbt-muted text-xs mt-3">Pemilihan acak menggunakan seluruh hasil filter, bukan hanya halaman ini. Soal yang sudah dipilih tidak diulang.</p>
                <p role="status" class="text-sm mt-3" x-text="message"></p>
                <p class="cbt-muted text-sm mt-3" x-show="busy">Memuat soal...</p>
                <p class="cbt-muted text-sm mt-3" x-show="!busy && items.length === 0">Tidak ada soal publikasi yang sesuai.</p>
                <div class="mt-3 space-y-2">
                    <template x-for="row in items" :key="row.version_id">
                        <div class="rounded-lg border p-3 flex flex-wrap justify-between items-center gap-3" style="border-color: var(--cbt-border)">
                            <div class="min-w-0 flex-1"><p class="font-medium break-words" x-text="row.title"></p><p class="cbt-muted text-xs" x-text="row.type_label + ' · V' + row.version_number"></p><p class="cbt-muted text-xs break-words" x-text="row.competency"></p></div>
                            <a :href="row.detail_url" target="_blank" rel="noopener" class="cbt-button cbt-button-secondary" data-read-only-detail>Lihat</a>
                            <button type="button" class="cbt-button cbt-button-secondary" @click="add(row)" :disabled="busy || has(row) || selected.length >= limit" x-text="has(row) ? 'Sudah Dipilih' : 'Tambah'"></button>
                        </div>
                    </template>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 mt-4">
                    <p class="cbt-muted text-sm" x-text="total + ' soal · Halaman ' + page + '/' + lastPage"></p>
                    <div class="flex gap-2"><button type="button" class="cbt-button cbt-button-secondary" @click="load(page-1)" :disabled="busy || page <= 1">Sebelumnya</button><button type="button" class="cbt-button cbt-button-secondary" @click="load(page+1)" :disabled="busy || page >= lastPage">Berikutnya</button></div>
                </div>
            </x-ui.card>
            <form method="POST" action="{{ route('admin.exam-packages.questions.update',$package->id) }}" @submit="if (busy) $event.preventDefault()">
                @csrf
                @method('PATCH')
                <input type="hidden" name="version_id" value="{{ $version->id }}">
                <input type="hidden" name="draft_revision" value="{{ $version->draft_revision }}">
                <input type="hidden" name="selection" :value="selectionJson">
                <x-ui.card title="Soal Terpilih">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                        <p class="font-medium" x-text="selected.length + '/' + limit + ' soal'"></p>
                        @if($weightMode === 'per_question')<p class="text-sm" x-text="'Total bobot: ' + totalPoints + ' poin'"></p>@endif
                        <button type="button" class="cbt-button cbt-button-secondary" :disabled="busy || selected.length===0" @click="if (window.confirm('Kosongkan daftar soal?')) selected = []">Kosongkan Daftar</button>
                    </div>
                    @if($weightMode === 'per_question')<p class="cbt-muted text-sm mb-3">Bobot berupa poin relatif. Nilai akhir mengikuti proporsi terhadap total bobot soal.</p>@endif
                    <p x-show="selected.length === 0" class="cbt-muted text-sm">Belum ada soal yang dipilih.</p>
                    <div class="space-y-2">
                        <template x-for="(row,index) in selected" :key="row.version_id">
                            <div class="rounded-lg border p-3 flex flex-wrap items-center gap-2" style="border-color: var(--cbt-border)">
                                <span class="font-semibold" x-text="index+1"></span>
                                <div class="flex-1 min-w-[140px]"><p class="font-medium break-words" x-text="row.title"></p><p class="cbt-muted text-xs" x-text="row.type_label + ' · V' + row.version_number"></p></div>
                                @if($weightMode === 'per_question')
                                    <div class="cbt-field"><label :for="'weight-'+row.version_id" class="cbt-field-label">Bobot</label><input :id="'weight-'+row.version_id" type="number" x-model.number="row.weight_points" min="1" max="1000" step="1" required class="cbt-input w-24"></div>
                                @endif
                                <a :href="row.detail_url" target="_blank" rel="noopener" class="cbt-button cbt-button-secondary" data-read-only-detail>Lihat</a>
                                <button type="button" class="cbt-button cbt-button-secondary" @click="move(index,-1)" :disabled="busy || index===0" :aria-label="'Naikkan soal '+(index+1)">↑</button>
                                <button type="button" class="cbt-button cbt-button-secondary" @click="move(index,1)" :disabled="busy || index===selected.length-1" :aria-label="'Turunkan soal '+(index+1)">↓</button>
                                <button type="button" class="cbt-button cbt-button-secondary" @click="remove(index)" :disabled="busy">Hapus</button>
                            </div>
                        </template>
                    </div>
                    <div class="mt-5 flex justify-end"><button type="submit" :disabled="busy" class="cbt-button cbt-button-primary">Simpan Daftar Soal</button></div>
                </x-ui.card>
            </form>
            <p class="cbt-muted text-xs">Versi soal yang sudah dipilih tidak berubah otomatis. Untuk mengganti versi, hapus soal terpilih lalu tambahkan versi publikasi yang diinginkan.</p>
        </div>
        <noscript><p class="cbt-muted text-sm">Aktifkan JavaScript untuk mengelola daftar soal.</p></noscript>
    @endif
</div>
</x-ui.read-only-detail>
@endsection
