@php
    $editorState = $writtenData;
    $isShort = $question->type === \App\Enums\QuestionType::ShortAnswer;
    if (is_scalar(old('version_id')) && (string) old('version_id') === (string) $version->id) {
        foreach (['prompt', 'case_sensitive', 'alternatives', 'guidance', 'criteria'] as $field) {
            $editorState[$field] = old($field, $writtenData[$field]);
        }
    }
@endphp

<div x-data="writtenEditor(@js($editorState))" class="space-y-6">
    <form method="POST" action="{{ route($routePrefix.'.written.update', $question->id) }}" class="space-y-6">
        @csrf
        @method('PATCH')
        @include('question-bank.partials.revision-token')
        <input type="hidden" name="version_id" value="{{ $version->id }}">

        <x-ui.card title="Isi Pertanyaan">
            <div class="cbt-field">
                <label for="written-prompt" class="cbt-field-label">Pertanyaan</label>
                <textarea id="written-prompt" name="prompt" x-model="prompt" rows="5"
                    maxlength="10000" class="cbt-input w-full resize-y"
                    placeholder="Masukkan isi pertanyaan..." required></textarea>
                @error('prompt')
                    <span class="cbt-field-error">{{ $message }}</span>
                @enderror
            </div>
        </x-ui.card>

        @if ($isShort)
            <x-ui.card title="Kunci Jawaban">
                <p class="cbt-muted mb-4 text-sm">Masukkan jawaban yang dapat diterima beserta persentase kreditnya.</p>
                <div class="space-y-4">
                    <template x-for="(alternative, index) in alternatives" :key="alternative.uid">
                        <div class="space-y-3 rounded-xl border p-3" style="border-color: var(--cbt-border)">
                            <div class="flex items-center justify-between">
                                <span class="text-sm font-semibold" x-text="'Alternatif ' + (index + 1)"></span>
                                <button type="button" class="cbt-icon-button" @click="removeAlternative(index)"
                                    :disabled="alternatives.length <= 1" :aria-label="'Hapus alternatif ' + (index + 1)">
                                    <x-icon name="close" :size="18" />
                                </button>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-[1fr_120px]">
                                <div class="cbt-field">
                                    <label :for="'answer-' + alternative.uid" class="cbt-field-label">Jawaban</label>
                                    <input type="text" :id="'answer-' + alternative.uid"
                                        :name="'alternatives[' + index + '][text]'" x-model="alternative.text"
                                        maxlength="1000" class="cbt-input w-full" placeholder="Masukkan jawaban" required>
                                </div>
                                <div class="cbt-field">
                                    <label :for="'credit-' + alternative.uid" class="cbt-field-label">Kredit (%)</label>
                                    <input type="number" :id="'credit-' + alternative.uid"
                                        :name="'alternatives[' + index + '][credit_percent]'" x-model="alternative.creditPercent"
                                        min="1" max="100" step="1" class="cbt-input w-full" required>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
                @error('alternatives')
                    <p class="cbt-field-error mt-3">{{ $message }}</p>
                @enderror
                <button type="button" class="cbt-button cbt-button-secondary mt-4"
                    @click="addAlternative()" :disabled="alternatives.length >= 10">+ Tambah Alternatif Jawaban</button>
                <p class="cbt-muted mt-3 text-xs">Minimal satu jawaban harus memiliki kredit 100%.</p>
            </x-ui.card>

            <x-ui.card title="Pengaturan Pencocokan">
                <div class="cbt-field">
                    <label for="case-sensitive" class="cbt-field-label">Huruf Besar dan Kecil</label>
                    <select id="case-sensitive" name="case_sensitive" x-model="caseSensitive" class="cbt-input" required>
                        <option value="0">Abaikan perbedaan huruf besar/kecil</option>
                        <option value="1">Bedakan huruf besar/kecil</option>
                    </select>
                    @error('case_sensitive')
                        <p class="cbt-field-error">{{ $message }}</p>
                    @enderror
                    <p class="cbt-muted text-xs">Spasi berlebih pada jawaban akan diabaikan.</p>
                </div>
            </x-ui.card>
        @else
            <x-ui.card title="Pedoman Jawaban">
                <div class="cbt-field">
                    <label for="essay-guidance" class="cbt-field-label">Pedoman Koreksi (Opsional)</label>
                    <textarea id="essay-guidance" name="guidance" x-model="guidance" rows="5"
                        maxlength="10000" class="cbt-input w-full resize-y"
                        placeholder="Tuliskan konsep atau jawaban yang diharapkan..."></textarea>
                    @error('guidance')
                        <span class="cbt-field-error">{{ $message }}</span>
                    @enderror
                    <p class="cbt-muted text-xs">Pedoman ini digunakan Guru saat mengoreksi jawaban.</p>
                </div>
            </x-ui.card>

            <x-ui.card title="Rubrik Penilaian">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="cbt-muted text-sm">Tentukan kriteria dan poin maksimum.</p>
                    <div class="rounded-lg border px-3 py-2" style="border-color: var(--cbt-border)">
                        <span class="cbt-muted text-xs">Total Poin</span>
                        <span class="ml-2 font-bold" x-text="totalPoints"></span>
                    </div>
                </div>
                <div class="space-y-4">
                    <template x-for="(criterion, index) in criteria" :key="criterion.uid">
                        <div class="space-y-3 rounded-xl border p-3" style="border-color: var(--cbt-border)">
                            <div class="flex items-center justify-between">
                                <span class="text-sm font-semibold" x-text="'Kriteria ' + (index + 1)"></span>
                                <button type="button" class="cbt-icon-button" @click="removeCriterion(index)"
                                    :disabled="criteria.length <= 1" :aria-label="'Hapus kriteria ' + (index + 1)">
                                    <x-icon name="close" :size="18" />
                                </button>
                            </div>
                            <div class="grid items-start gap-3 sm:grid-cols-[1fr_120px]">
                                <div class="cbt-field">
                                    <label :for="'criterion-' + criterion.uid" class="cbt-field-label">Kriteria Penilaian</label>
                                    <textarea :id="'criterion-' + criterion.uid"
                                        :name="'criteria[' + index + '][description]'" x-model="criterion.description"
                                        maxlength="500" rows="2" class="cbt-input w-full resize-y"
                                        placeholder="Contoh: Ketepatan konsep" required></textarea>
                                </div>
                                <div class="cbt-field">
                                    <label :for="'points-' + criterion.uid" class="cbt-field-label">Poin Maks.</label>
                                    <input type="number" :id="'points-' + criterion.uid"
                                        :name="'criteria[' + index + '][max_points]'" x-model="criterion.maxPoints"
                                        min="1" max="100" step="1" class="cbt-input w-full" required>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
                @error('criteria')
                    <p class="cbt-field-error mt-3">{{ $message }}</p>
                @enderror
                <button type="button" class="cbt-button cbt-button-secondary mt-4"
                    @click="addCriterion()" :disabled="criteria.length >= 10">+ Tambah Kriteria</button>
            </x-ui.card>
        @endif

        <x-ui.card>
            @error('version_id')
                <p class="cbt-field-error mb-3">{{ $message }}</p>
            @enderror
            @error('question')
                <p class="cbt-field-error mb-3">{{ $message }}</p>
            @enderror
            <div class="flex flex-wrap justify-end gap-2">
                <x-ui.button type="button" variant="secondary" @click="previewOpen = !previewOpen">Preview Soal</x-ui.button>
                <x-ui.button type="submit">Simpan Isi Soal</x-ui.button>
            </div>
        </x-ui.card>
    </form>

    <div x-show="previewOpen" x-cloak>
        <x-ui.card title="Preview Tampilan Peserta">
            <div class="space-y-5">
                <p class="cbt-muted text-sm">Pratinjau tampilan soal untuk peserta ujian.</p>
                <p class="whitespace-pre-wrap text-base font-medium" x-text="prompt || 'Pertanyaan belum diisi.'"></p>
                <div class="cbt-field">
                    <label for="written-answer-preview" class="cbt-field-label">Jawaban Anda</label>
                    @if ($isShort)
                        <input id="written-answer-preview" type="text" maxlength="1000" class="cbt-input w-full"
                            placeholder="Masukkan jawaban Anda..." autocomplete="off">
                    @else
                        <textarea id="written-answer-preview" rows="8" maxlength="20000" class="cbt-input w-full resize-y"
                            placeholder="Tuliskan jawaban Anda..."></textarea>
                    @endif
                </div>
                <div class="flex justify-end">
                    <x-ui.button type="button" variant="secondary" @click="previewOpen = false">Tutup Preview</x-ui.button>
                </div>
            </div>
        </x-ui.card>
    </div>
</div>