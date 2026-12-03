@php
    $editorState = $objectiveData;

    if (
        (string) old('version_id')
            === (string) $version->id
    ) {
        $editorState['prompt'] = old(
            'prompt',
            $objectiveData['prompt']
        );

        $editorState['method'] = old(
            'method',
            $objectiveData['method']
        );

        $editorState['items'] = old(
            'items',
            $objectiveData['items']
        );

        $editorState['targets'] = old(
            'targets',
            $objectiveData['targets']
        );
    }

    $methods = \App\Enums\QuestionCreditMethod::forType(
        $question->type
    );
@endphp

<div
    x-data="objectiveEditor(@js($editorState))"
    class="space-y-6"
>

    <form
        method="POST"
        action="{{ route(
            $routePrefix.'.objective.update',
            $question->id
        ) }}"
        class="space-y-6"
    >

        @csrf
        @method('PATCH')
        @include('question-bank.partials.revision-token')

        <input
            type="hidden"
            name="version_id"
            value="{{ $version->id }}"
        >

        <!-- QUESTION PROMPT -->

        <x-ui.card title="Isi Pertanyaan">

            <div class="cbt-field">

                <label
                    for="objective-prompt"
                    class="cbt-field-label"
                >
                    Pertanyaan
                </label>

                <textarea
                    id="objective-prompt"
                    name="prompt"
                    x-model="prompt"
                    rows="5"
                    maxlength="10000"
                    class="cbt-input w-full resize-y"
                    placeholder="Masukkan isi pertanyaan..."
                    required
                ></textarea>

                @error('prompt')
                    <span class="cbt-field-error">
                        {{ $message }}
                    </span>
                @enderror

                <p class="cbt-muted text-sm">
                    Pratinjau tampilan soal untuk peserta ujian.
                </p>

            </div>

        </x-ui.card>

        <!-- TARGET ANSWERS -->

        @if (
            in_array($question->type->value, [
                'categorical',
                'matching',
            ], true)
        )

            <x-ui.card
                :title="$question->type->value === 'categorical'
                    ? 'Kategori Jawaban'
                    : 'Daftar Target Pasangan'"
            >

                <p class="cbt-muted mb-4 text-sm">
                    Masukkan kategori atau target jawaban
                    yang dapat dipilih untuk setiap item.
                </p>

                <div class="space-y-3">

                    <template
                        x-for="(target, index) in targets"
                        :key="target.uid"
                    >

                        <div class="flex items-center gap-3">

                            <span
                                class="cbt-muted w-8 text-sm font-semibold"
                                x-text="optionLabel(index)"
                            ></span>

                            <input
                                type="text"
                                :name="'targets[' + index + ']'"
                                :aria-label="'Target ' + optionLabel(index)"
                                x-model="target.content"
                                maxlength="1000"
                                class="cbt-input min-w-0 flex-1"
                                placeholder="Isi kategori atau target"
                                required
                            >

                            <button
                                type="button"
                                class="cbt-icon-button"
                                @click="removeTarget(index)"
                                :disabled="targets.length <= 2"
                                :aria-label="'Hapus target ' + optionLabel(index)"
                            >
                                <x-icon name="close" :size="18" />
                            </button>

                        </div>

                    </template>

                </div>

                <button
                    type="button"
                    class="cbt-button cbt-button-secondary mt-4"
                    @click="addTarget()"
                    :disabled="targets.length >= maxTargets"
                >
                    + Tambah Target
                </button>

            </x-ui.card>

        @endif

        <!-- QUESTION ITEMS -->

        <x-ui.card
            :title="match ($question->type->value) {
                'categorical' => 'Daftar Pernyataan',
                'matching' => 'Daftar Item Pasangan',
                default => 'Pilihan Jawaban',
            }"
        >

            @if ($question->type->value === 'single_choice')

                <p class="cbt-muted mb-4 text-sm">
                    Pilih tepat satu jawaban yang benar.
                </p>

            @elseif ($question->type->value === 'multiple_choice')

                <p class="cbt-muted mb-4 text-sm">
                    Tandai seluruh pilihan yang benar.
                    Minimal harus tersedia satu pilihan salah.
                </p>

            @else

                <p class="cbt-muted mb-4 text-sm">
                    Masukkan setiap item dan pilih
                    kategori atau pasangan yang benar.
                </p>

            @endif

            <div class="space-y-4">

                <template
                    x-for="(item, index) in items"
                    :key="item.uid"
                >

                    <div
                        class="space-y-3 rounded-xl border p-3"
                        style="border-color: var(--cbt-border)"
                    >

                        <div class="flex items-center gap-3">

                            <span
                                class="cbt-muted w-7 text-sm font-bold"
                                x-text="optionLabel(index) + '.'"
                            ></span>

                            @if (
                                in_array($question->type->value, [
                                    'single_choice',
                                    'multiple_choice',
                                ], true)
                            )

                                <input
                                    type="{{ $question->type->value
                                        === 'single_choice'
                                            ? 'radio'
                                            : 'checkbox' }}"
                                    :checked="item.correct"
                                    @change="toggleCorrect(
                                        index,
                                        $event.target.checked
                                    )"
                                    :aria-label="'Tandai jawaban benar ' + optionLabel(index)"
                                    class="h-4 w-4 shrink-0 accent-indigo-600"
                                >

                                <input
                                    type="hidden"
                                    :name="'items[' + index + '][correct]'"
                                    :value="item.correct ? '1' : '0'"
                                >

                            @endif

                            <textarea
                                :name="'items[' + index + '][content]'"
                                :aria-label="'Isi item ' + optionLabel(index)"
                                x-model="item.content"
                                maxlength="2000"
                                rows="2"
                                class="cbt-input min-w-0 flex-1 resize-y"
                                placeholder="Isi pilihan atau pernyataan..."
                                required
                            ></textarea>

                            <button
                                type="button"
                                class="cbt-icon-button"
                                @click="removeItem(index)"
                                :disabled="items.length <= 2"
                                :aria-label="'Hapus item ' + optionLabel(index)"
                            >
                                <x-icon name="close" :size="18" />
                            </button>

                        </div>

                        @if (
                            in_array($question->type->value, [
                                'categorical',
                                'matching',
                            ], true)
                        )

                            <div class="cbt-field">

                                <label
                                    :for="'correct-target-' + item.uid"
                                    class="cbt-field-label"
                                >
                                    Kunci Jawaban
                                </label>

                                <select
                                    :id="'correct-target-' + item.uid"
                                    :name="'items[' + index + '][target]'"
                                    x-model="item.target"
                                    class="cbt-input"
                                    required
                                >

                                    <option value="">
                                        Pilih jawaban benar
                                    </option>

                                    <template
                                        x-for="(target, targetIndex) in targets"
                                        :key="target.uid"
                                    >

                                        <option
                                            :value="String(targetIndex)"
                                            x-text="
                                                optionLabel(targetIndex)
                                                + '. '
                                                + (target.content || 'Belum diisi')
                                            "
                                        ></option>

                                    </template>

                                </select>

                            </div>

                        @else

                            <p
                                x-show="item.correct"
                                x-cloak
                                class="text-xs font-medium text-emerald-500"
                            >
                                Jawaban benar
                            </p>

                        @endif

                    </div>

                </template>

            </div>

            @error('items')
                <p class="cbt-field-error mt-3">
                    {{ $message }}
                </p>
            @enderror

            <button
                type="button"
                class="cbt-button cbt-button-secondary mt-4"
                @click="addItem()"
                :disabled="items.length >= 10"
            >
                + Tambah Item
            </button>

        </x-ui.card>

        <!-- SCORING CONFIGURATION -->

        <x-ui.card title="Konfigurasi Kredit Jawaban">

            <div class="space-y-4">

                <div class="cbt-field">

                    <label
                        for="credit-method"
                        class="cbt-field-label"
                    >
                        Metode Pemberian Kredit
                    </label>

                    <select
                        id="credit-method"
                        name="method"
                        x-model="method"
                        class="cbt-input"
                        required
                    >

                        @foreach ($methods as $creditMethod)

                            <option value="{{ $creditMethod->value }}">
                                {{ $creditMethod->label() }}
                            </option>

                        @endforeach

                    </select>

                    @error('method')

                        <p class="cbt-field-error">
                            {{ $message }}
                        </p>

                    @enderror

                </div>

                <div
                    class="rounded-lg border p-3"
                    style="border-color: var(--cbt-border)"
                >

                    <p
                        x-show="method === 'all_or_nothing'"
                        class="cbt-muted text-sm"
                    >
                        Jawaban sepenuhnya benar memperoleh 1.
                        Jawaban yang tidak sepenuhnya benar memperoleh 0.
                    </p>

                    <p
                        x-show="method === 'proportional'"
                        x-cloak
                        class="cbt-muted text-sm"
                    >
                        Kredit dihitung secara proporsional.
                        Pada PG kompleks, pilihan yang salah
                        mengurangi kredit hingga batas minimum 0.
                    </p>

                    <p
                        x-show="method === 'half_credit'"
                        x-cloak
                        class="cbt-muted text-sm"
                    >
                        Kredit penuh adalah 1. Kredit proporsional
                        minimal 0,5 yang belum penuh menghasilkan 0,5.
                        Kredit di bawah ambang tersebut menghasilkan 0.
                    </p>

                </div>

                @error('version_id')
                    <p class="cbt-field-error">
                        {{ $message }}
                    </p>
                @enderror

                @error('question')
                    <p class="cbt-field-error">
                        {{ $message }}
                    </p>
                @enderror

                <div class="flex flex-wrap justify-end gap-2">

                    <x-ui.button
                        type="button"
                        variant="secondary"
                        @click="previewOpen = !previewOpen"
                    >
                        Preview Soal
                    </x-ui.button>

                    <x-ui.button type="submit">
                        Simpan Isi Soal
                    </x-ui.button>

                </div>

            </div>

        </x-ui.card>

    </form>

    <!-- PREVIEW IS OUTSIDE THE EDIT FORM -->

    <div x-show="previewOpen" x-cloak>

        <x-ui.card title="Preview Tampilan Peserta">

            <div class="space-y-5">

                <p class="cbt-muted text-sm">
                    Pratinjau tampilan soal untuk peserta ujian.
                </p>

                <p
                    class="whitespace-pre-wrap text-base font-medium"
                    x-text="prompt || 'Pertanyaan belum diisi.'"
                ></p>

                @if (
                    in_array($question->type->value, [
                        'single_choice',
                        'multiple_choice',
                    ], true)
                )

                    <template
                        x-for="(item, index) in items"
                        :key="'preview-' + item.uid"
                    >

                        <label
                            class="flex items-center gap-3 rounded-lg border p-3"
                            style="border-color: var(--cbt-border)"
                        >

                            <input
                                type="{{ $question->type->value
                                    === 'single_choice'
                                        ? 'radio'
                                        : 'checkbox' }}"
                                name="objective-preview-answer"
                                class="accent-indigo-600"
                            >

                            <span x-text="optionLabel(index) + '.'"></span>

                            <span
                                class="whitespace-pre-wrap"
                                x-text="item.content || 'Pilihan belum diisi'"
                            ></span>

                        </label>

                    </template>

                @else

                    <template
                        x-for="(item, index) in items"
                        :key="'preview-' + item.uid"
                    >

                        <div
                            class="grid items-center gap-3 rounded-lg border p-3 sm:grid-cols-2"
                            style="border-color: var(--cbt-border)"
                        >

                            <span
                                class="whitespace-pre-wrap"
                                x-text="item.content || 'Item belum diisi'"
                            ></span>

                            <select
                                class="cbt-input"
                                :aria-label="'Jawaban preview item ' + (index + 1)"
                            >

                                <option value="">
                                    Pilih jawaban
                                </option>

                                <template
                                    x-for="target in targets"
                                    :key="'preview-target-' + target.uid"
                                >

                                    <option
                                        :value="target.uid"
                                        x-text="target.content || 'Target belum diisi'"
                                    ></option>

                                </template>

                            </select>

                        </div>

                    </template>

                @endif

                <div class="flex justify-end">

                    <x-ui.button
                        type="button"
                        variant="secondary"
                        @click="previewOpen = false"
                    >
                        Tutup Preview
                    </x-ui.button>

                </div>

            </div>

        </x-ui.card>

    </div>

</div>