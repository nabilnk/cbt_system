@extends('layouts.staff')
@php
    $chosen = old('class_ids', $selectedIds);
    $chosen = is_array($chosen) ? array_map('strval', array_filter($chosen, 'is_scalar')) : [];
    $submit = old('submit_mode', $config['submit_mode']);
    $scoring = old('scoring_mode', $config['scoring_mode']);
    $weight = old('weight_mode', $config['weight_mode'] ?? 'equal');
    $submit = is_string($submit) ? $submit : 'flexible';
    $scoring = is_string($scoring) ? $scoring : 'regular';
    $weight = is_string($weight) ? $weight : 'equal';
    $weights = [];
    foreach ($types as $type) {
        $value = old('type_weights.'.$type->value, $config['type_weights'][$type->value] ?? 0);
        $weights[$type->value] = is_scalar($value) ? (string) $value : '0';
    }
@endphp
@section('title', 'Pengaturan Ujian - '.auth()->user()->school->displayAppName())
@section('page-title', 'Paket Ujian')
@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold">Pengaturan Ujian</h1><p class="cbt-muted text-sm">{{ $version->title }} · V{{ $version->version_number }}</p></div>
        <a class="cbt-button cbt-button-secondary" href="{{ route('admin.exam-packages.edit', $package->id) }}">Kembali ke Paket</a>
    </div>
    @if($errors->any())
        <x-ui.card><div role="alert" class="text-sm text-red-600 dark:text-red-400"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></x-ui.card>
    @endif
    @if($readOnly)
        <x-ui.card><p>Paket tidak dapat diedit pada kondisi saat ini.</p></x-ui.card>
    @elseif($version->exam_config === null)
        <x-ui.card><p class="cbt-muted text-sm">Pengaturan belum disimpan. Periksa semua pilihan sebelum menyimpan.</p></x-ui.card>
    @endif
    <form method="POST" action="{{ route('admin.exam-packages.configuration.update', $package->id) }}"
          class="space-y-6" x-data="{ submitMode: @js($submit), scoringMode: @js($scoring), weightMode: @js($weight), weights: @js($weights), get total() { return Object.values(this.weights).reduce((sum, v) => sum + (Number(v) || 0), 0) } }">
        @csrf @method('PATCH')
        <input type="hidden" name="version_id" value="{{ old('version_id', $version->id) }}">
        <input type="hidden" name="draft_revision" value="{{ old('draft_revision', $version->draft_revision) }}">
        <fieldset @disabled($readOnly) class="space-y-6 min-w-0">
            @if($package->period->isIndependent())
                <x-ui.card title="Peserta Ujian"><p class="cbt-muted text-sm">Peserta periode independen dipilih pada sesi ujian.</p></x-ui.card>
            @else
            <x-ui.card title="Kelas Peserta">
                <p class="cbt-muted text-sm mb-3">Pilih kelas dari tahun ajaran periode ujian. {{ $package->period->name }}</p>
                @if($classes->isEmpty())
                    <p class="cbt-muted">Belum ada kelas pada tahun ajaran ini.</p>
                @endif
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach($classes as $class)
                        <label class="flex items-center gap-3 rounded-lg border p-3" style="border-color:var(--cbt-border)">
                            <input type="checkbox" name="class_ids[]" value="{{ $class->id }}" @checked(in_array((string)$class->id,$chosen,true)) @disabled(!$class->is_active)>
                            <span>{{ $class->displayName() }} @if(!$class->is_active)<span class="cbt-muted text-xs">(Nonaktif)</span>@endif</span>
                        </label>
                    @endforeach
                </div>
                <p class="cbt-muted text-xs mt-3">Kelas nonaktif tidak dapat dipilih untuk penyimpanan baru.</p>
            </x-ui.card>
            @endif
            <x-ui.card title="Waktu dan Navigasi">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input name="duration_minutes" label="Durasi (menit)" type="number" :value="$config['duration_minutes']" min="1" max="480" step="1" required />
                    <div class="cbt-field"><label for="submit_mode" class="cbt-field-label">Aturan Pengumpulan</label>
                        <select id="submit_mode" name="submit_mode" x-model="submitMode" class="cbt-input w-full" required>
                            <option value="flexible">Fleksibel</option><option value="minimum">Waktu Minimum</option><option value="blocking">Waktu Penuh</option>
                        </select>
                    </div>
                    <div x-show="submitMode === 'minimum'" x-cloak class="cbt-field">
                        <label for="minimum_submit_minutes" class="cbt-field-label">Waktu Minimum (menit)</label>
                        <input id="minimum_submit_minutes" name="minimum_submit_minutes" type="number" class="cbt-input w-full" min="1" max="479" step="1" value="{{ old('minimum_submit_minutes',$config['minimum_submit_minutes']) }}" :disabled="submitMode !== 'minimum'" :required="submitMode === 'minimum'">
                    </div>
                    <div class="cbt-field"><label for="navigation_mode" class="cbt-field-label">Navigasi Soal</label>
                        <select id="navigation_mode" name="navigation_mode" class="cbt-input w-full" required>
                            <option value="free" @selected(old('navigation_mode',$config['navigation_mode'])==='free')>Bebas</option>
                            <option value="sequential" @selected(old('navigation_mode',$config['navigation_mode'])==='sequential')>Berurutan tanpa kembali</option>
                        </select>
                    </div>
                </div>
                <p class="cbt-muted text-sm mt-3" x-text="submitMode === 'flexible' ? 'Peserta boleh mengumpulkan sebelum waktu habis.' : (submitMode === 'minimum' ? 'Peserta boleh mengumpulkan setelah mencapai waktu minimum.' : 'Peserta menyelesaikan ujian ketika durasi habis.')"></p>
            </x-ui.card>
            <x-ui.card title="Penilaian">
                <div class="space-y-4">
                    <div class="cbt-field"><label for="scoring_mode" class="cbt-field-label">Metode Penilaian</label>
                        <select id="scoring_mode" name="scoring_mode" x-model="scoringMode" class="cbt-input w-full" required>
                            <option value="regular">Reguler</option><option value="response_based">Berbasis Respons Peserta</option>
                        </select>
                    </div>
                    <div x-show="scoringMode === 'regular'" x-cloak class="cbt-field"><label for="weight_mode" class="cbt-field-label">Pembobotan Reguler</label>
                        <select id="weight_mode" name="weight_mode" x-model="weightMode" class="cbt-input w-full" :disabled="scoringMode !== 'regular'" :required="scoringMode === 'regular'">
                            <option value="equal">Sama Rata</option><option value="by_type">Berdasarkan Jenis Soal</option><option value="per_question">Berdasarkan Masing-masing Soal</option>
                        </select>
                    </div>
                    <div x-show="scoringMode === 'regular' && weightMode === 'by_type'" x-cloak class="space-y-3">
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach($types as $type)
                                <div class="cbt-field"><label for="weight-{{ $type->value }}" class="cbt-field-label">{{ $type->label() }} (%)</label>
                                    <input type="number" min="0" max="100" step="1" id="weight-{{ $type->value }}" name="type_weights[{{ $type->value }}]" x-model="weights.{{ $type->value }}" class="cbt-input w-full" :disabled="scoringMode !== 'regular' || weightMode !== 'by_type'" :required="scoringMode === 'regular' && weightMode === 'by_type'">
                                </div>
                            @endforeach
                        </div>
                        <p class="font-medium">Total Bobot: <span x-text="total"></span>%</p>
                        <p class="cbt-muted text-xs">Total harus 100%. Berikan bobot 0 untuk jenis soal yang tidak digunakan.</p>
                    </div>
                    <p x-show="scoringMode === 'regular' && weightMode === 'per_question'" x-cloak class="cbt-muted text-sm">Bobot ditentukan saat memilih soal paket.</p>
                    <p x-show="scoringMode === 'response_based'" x-cloak class="cbt-muted text-sm">Hasil akhir mengikuti proses penilaian kelompok peserta yang sesuai.</p>
                    <input type="hidden" name="publication_mode" value="cohort" :disabled="scoringMode !== 'response_based'">
                    <div class="cbt-field" x-show="scoringMode === 'regular'" x-cloak>
                        <label class="cbt-field-label" for="publication-mode">Publikasi Hasil</label>
                        <select id="publication-mode" name="publication_mode" class="cbt-input" :disabled="scoringMode !== 'regular'">
                            <option value="manual" @selected(old('publication_mode', $config['publication_mode'] ?? 'manual') === 'manual')>Manual oleh Admin</option>
                            <option value="automatic" @selected(old('publication_mode', $config['publication_mode'] ?? '') === 'automatic')>Otomatis setelah koreksi selesai</option>
                        </select>
                    </div>
                </div>
            </x-ui.card>
            <x-ui.card title="Pengacakan dan Hasil">
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach(['shuffle_questions'=>'Acak Urutan Soal','shuffle_answers'=>'Acak Jawaban','show_result'=>'Izinkan Peserta Melihat Hasil'] as $field=>$label)
                        <div class="cbt-field"><label for="{{ $field }}" class="cbt-field-label">{{ $label }}</label>
                            <select id="{{ $field }}" name="{{ $field }}" class="cbt-input w-full" required>
                                <option value="0" @selected((string)old($field,(int)$config[$field])==='0')>Tidak</option>
                                <option value="1" @selected((string)old($field,(int)$config[$field])==='1')>Ya</option>
                            </select>
                        </div>
                    @endforeach
                </div>
                <p class="cbt-muted text-xs mt-3">Hasil hanya dapat dilihat peserta setelah nilai final tersedia dan dirilis sesuai pengaturan.</p>
            </x-ui.card>
            <x-ui.card title="Keamanan Ujian">
                <x-ui.input name="violation_tolerance" label="Toleransi Pelanggaran" type="number" :value="$config['violation_tolerance']" min="0" max="20" step="1" required />
                <p class="cbt-muted text-sm mt-2">Peserta diblokir setelah jumlah pelanggaran melebihi toleransi. Nilai 0 berarti pelanggaran pertama memicu blokir.</p>
                <div class="mt-4 grid gap-2 sm:grid-cols-2 text-sm">
                    <p>Fullscreen: Wajib</p><p>Perangkat: Komputer/Laptop</p><p>Satu perangkat aktif per peserta</p>
                </div>
            </x-ui.card>
            @unless($readOnly)
                <div class="flex justify-end"><x-ui.button type="submit">Simpan Pengaturan</x-ui.button></div>
            @endunless
        </fieldset>
    </form>
</div>
@endsection
