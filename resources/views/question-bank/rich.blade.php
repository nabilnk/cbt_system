@extends('layouts.staff')

@section('title', 'Format & Media - '.auth()->user()->school->displayAppName())
@section('page-title', 'Bank Soal')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold tracking-tight">Format & Media</h1>
            <p class="cbt-muted mt-1 text-sm">{{ $version->title }} · {{ $question->type->label() }} · V{{ $version->version_number }}</p>
        </div>
        <a href="{{ route($routePrefix.'.edit', $question->id) }}" class="cbt-button cbt-button-secondary">Kembali ke Soal</a>
    </div>

    @if ($errors->any())
        <x-ui.card title="Periksa kembali isian Anda">
            <ul class="space-y-1 text-sm list-disc pl-5" role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif

    @if (! $ready)
        <x-ui.card>
            <p>Simpan isi soal dan pengaturan jawaban terlebih dahulu.</p>
        </x-ui.card>
    @elseif ($version->isDraft())
        <div class="grid items-start gap-6 xl:grid-cols-3">
            <div class="space-y-6 xl:col-span-2">
                <x-ui.card title="Format Isi Soal">
                    <form method="GET" action="{{ route($routePrefix.'.rich.edit', $question->id) }}" class="flex flex-wrap gap-2 items-end mb-5">
                        <div class="cbt-field flex-1">
                            <label for="rich-field" class="cbt-field-label">Bagian Soal</label>
                            <select id="rich-field" name="field" class="cbt-input w-full">
                                @foreach ($labels as $key => $label)
                                    <option value="{{ $key }}" @selected($key === $field)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-ui.button type="submit" variant="secondary">Pilih</x-ui.button>
                    </form>

                    <form method="POST" action="{{ route($routePrefix.'.rich.update', $question->id) }}" x-data="richEditor" class="space-y-4">
                        @csrf
                        @include('question-bank.partials.revision-token')
                        @method('PATCH')
                        <input type="hidden" name="version_id" value="{{ $version->id }}">
                        <input type="hidden" name="field" value="{{ $field }}">
                        <input type="hidden" name="fingerprint" value="{{ $fingerprint }}">
                        @include('question-bank.partials.rich-toolbar')
                        <div class="cbt-field">
                            <label for="rich-source" class="cbt-field-label">{{ $labels[$field] }}</label>
                            <textarea id="rich-source" x-ref="source" name="source" class="cbt-input w-full resize-y font-mono" rows="10" maxlength="16000" required>{{ old('field') === $field && (string) old('version_id') === (string) $version->id && old('fingerprint') === $fingerprint && is_string(old('source')) ? old('source') : $source }}</textarea>
                        </div>
                        <p class="cbt-muted text-xs">Pilih teks lalu gunakan toolbar. Simpan untuk melihat hasil format. Pada gambar, ganti deskripsi dengan teks alternatif yang netral.</p>
                        <p class="cbt-muted text-xs">Perubahan teks pada editor dasar akan menghapus format lama untuk bagian yang berubah.</p>
                        <div class="flex justify-end"><x-ui.button type="submit">Simpan Format</x-ui.button></div>
                    </form>
                </x-ui.card>

                <x-ui.card title="Stimulus Bersama">
                    <form method="POST" action="{{ route($routePrefix.'.stimulus.update', $question->id) }}" class="space-y-3">
                        @csrf
                        @include('question-bank.partials.revision-token')
                        @method('PATCH')
                        <input type="hidden" name="version_id" value="{{ $version->id }}">
                        <div class="cbt-field">
                            <label for="stimulus-id" class="cbt-field-label">Gunakan Stimulus</label>
                            <select id="stimulus-id" name="stimulus_id" class="cbt-input w-full">
                                <option value="">Tanpa stimulus</option>
                                @foreach ($stimuli as $item)
                                    <option value="{{ $item->id }}" @selected((string) $version->stimulus_id === (string) $item->id)>{{ $item->title ?? 'Stimulus' }} (#{{ $item->id }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex justify-end"><x-ui.button type="submit" variant="secondary">Simpan Pilihan</x-ui.button></div>
                    </form>
                    <details class="mt-5 border-t pt-4" style="border-color: var(--cbt-border)">
                        <summary class="cursor-pointer font-semibold">Buat Stimulus Baru</summary>
                        <form method="POST" action="{{ route($routePrefix.'.stimuli.store', $question->id) }}" x-data="richEditor" class="mt-4 space-y-4">
                            @csrf
                            @include('question-bank.partials.revision-token')
                            <input type="hidden" name="version_id" value="{{ $version->id }}">
                            <x-ui.input name="title" label="Judul Stimulus" maxlength="150" required />
                            @include('question-bank.partials.rich-toolbar')
                            <div class="cbt-field">
                                <label for="stimulus-source" class="cbt-field-label">Isi Stimulus</label>
                                <textarea id="stimulus-source" x-ref="source" name="source" class="cbt-input w-full resize-y font-mono" rows="8" maxlength="16000" required>{{ ! old('field') && is_string(old('source')) ? old('source') : '' }}</textarea>
                            </div>
                            <p class="cbt-muted text-xs">Stimulus yang telah disimpan dapat digunakan oleh beberapa soal. Untuk mengganti isi, buat stimulus baru.</p>
                            <div class="flex justify-end"><x-ui.button type="submit">Buat & Gunakan Stimulus</x-ui.button></div>
                        </form>
                    </details>
                </x-ui.card>
            </div>
            <div class="space-y-6">
                <x-ui.card title="Gambar Soal">
                    <form method="POST" action="{{ route($routePrefix.'.media.store', $question->id) }}" enctype="multipart/form-data" class="space-y-3">
                        @csrf
                        @include('question-bank.partials.revision-token')
                        <input type="hidden" name="version_id" value="{{ $version->id }}">
                        <div class="cbt-field">
                            <label for="question-image" class="cbt-field-label">Unggah gambar</label>
                            <input id="question-image" type="file" name="image" accept="image/png,image/jpeg" class="cbt-input w-full" required>
                        </div>
                        <p class="cbt-muted text-xs">PNG/JPEG · Maks. 2 MB · {{ $mediaFiles->count() }}/20 gambar</p>
                        <x-ui.button type="submit">Unggah</x-ui.button>
                    </form>
                    <div class="mt-4 grid grid-cols-2 gap-3">
                        @foreach ($mediaFiles as $file)
                            <figure class="rounded-lg border p-2" style="border-color: var(--cbt-border)">
                                <img src="{{ route($routePrefix.'.media.show', ['question' => $question->id, 'media' => $file->id]) }}" alt="Gambar #{{ $file->id }}" class="w-full h-24 object-contain" loading="lazy">
                                <figcaption class="cbt-muted text-xs mt-1">Gambar #{{ $file->id }}</figcaption>
                            </figure>
                        @endforeach
                    </div>
                </x-ui.card>
                <x-ui.card title="Panduan Format">
                    <div class="space-y-2 text-sm">
                        <p><strong>Tebal</strong>, <em>miring</em>, <u>garis bawah</u>: gunakan toolbar.</p>
                        <p>Daftar, tabel, rumus, dan gambar diletakkan pada baris tersendiri.</p>
                        <p>Gunakan deskripsi gambar yang menjelaskan visual tanpa membocorkan jawaban.</p>
                    </div>
                </x-ui.card>
            </div>
        </div>
    @else
        <x-ui.card><p>Versi soal ini tidak dapat diedit.</p></x-ui.card>
    @endif

    @if ($ready)
        <x-ui.card title="Pratinjau Konten Tersimpan">
            <div class="space-y-5 cbt-rich-content">
                @if ($stimulusHtml !== null)
                    <section class="rounded-lg border p-4 space-y-2" style="border-color: var(--cbt-border)">
                        <h2 class="font-semibold">{{ $stimulus->title ?? 'Stimulus' }}</h2>
                        {{ $stimulusHtml }}
                    </section>
                @endif
                <section class="space-y-2">
                    <h2 class="cbt-muted text-sm">Pertanyaan</h2>
                    {{ $preview['prompt'] }}
                </section>
                @foreach ($preview as $key => $html)
                    @if ($key !== 'prompt')
                        <section class="rounded-lg border p-3 space-y-2" style="border-color: var(--cbt-border)">
                            <h3 class="cbt-muted text-xs">{{ $labels[$key] }}</h3>
                            {{ $html }}
                        </section>
                    @endif
                @endforeach
            </div>
        </x-ui.card>
    @endif
</div>
@endsection