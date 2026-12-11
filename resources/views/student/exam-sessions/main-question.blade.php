            @php($q = $record['question'])
            <x-ui.card title="Soal {{ $record['position'] }} — {{ $q['type_label'] }}">
                @if($q['stimulus_html'] !== null)
                    <div class="cbt-rich-content mb-4 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                        {!! $q['stimulus_html'] !!}</div>
                @endif
                <div class="cbt-rich-content mb-4 break-words">{!! $q['prompt_html'] !!}</div>
                <form method="POST"
                    action="{{ route('student.exam-sessions.main.answer', [$record['session_id'], $record['position']]) }}"
                    class="space-y-3" x-ref="answerForm" @submit="submit($event)" @input="changed()">
                    @csrf
                    <input type="hidden" name="attempt_id" value="{{ $record['attempt_id'] }}">
                    <input type="hidden" name="revision" value="{{ $record['revision'] }}" :value="revision">
                    <fieldset class="space-y-3" :disabled="locked()">
                        @if(in_array($q['type'], ['single_choice', 'multiple_choice'], true))
                            <p class="cbt-muted text-sm">
                                {{ $q['type'] === 'single_choice' ? 'Pilih satu jawaban.' : 'Pilih satu atau lebih jawaban.' }}
                            </p>
                            @foreach($q['items'] as $o)
                                <label
                                    class="flex items-start gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                                    <input class="mt-1" type="{{ $q['type'] === 'single_choice' ? 'radio' : 'checkbox' }}"
                                        name="{{ $q['type'] === 'single_choice' ? 'answer' : 'answer[]' }}" value="{{ $o['key'] }}"
                                        @checked(in_array($o['key'], (array) $q['answer'], true))>
                                    <span class="cbt-rich-content min-w-0 break-words">{!! $o['html'] !!}</span>
                                </label>
                            @endforeach
                            @if($q['type'] === 'single_choice')
                                <label class="flex items-center gap-3 text-sm"><input type="radio" name="answer" value=""
                                        @checked($q['answer'] === null)> Kosongkan jawaban</label>
                            @endif
                        @elseif(in_array($q['type'], ['categorical', 'matching'], true))
                            <p class="cbt-muted text-sm">
                                {{ $q['type'] === 'matching' ? 'Pasangkan setiap item dengan target yang berbeda.' : 'Pilih kategori setiap item. Kategori boleh digunakan kembali.' }}
                            </p>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach($q['targets'] as $target)
                                    <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700"><span
                                            class="cbt-muted text-xs">Target {{ $loop->iteration }}</span>
                                        <div class="cbt-rich-content">{!! $target['html'] !!}</div>
                                    </div>
                                @endforeach
                            </div>
                            @foreach($q['items'] as $o)
                                <div class="space-y-2 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                                    <label class="cbt-rich-content block"
                                        for="main-{{ $q['id'] }}-{{ $o['key'] }}">{!! $o['html'] !!}</label>
                                    <select class="cbt-input" id="main-{{ $q['id'] }}-{{ $o['key'] }}"
                                        name="answer[{{ $o['key'] }}]">
                                        <option value="">Belum dipilih</option>
                                        @foreach($q['targets'] as $target)
                                            <option value="{{ $target['key'] }}"
                                                @selected(($q['answer'][$o['key']] ?? null) === $target['key'])>Target
                                                {{ $loop->iteration }} — {{ $target['text'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endforeach
                        @else
                            <label class="cbt-field-label"
                                for="main-text-{{ $q['id'] }}">{{ $q['type'] === 'short_answer' ? 'Tulis jawaban singkat.' : 'Tulis jawaban uraian.' }}</label>
                            <textarea class="cbt-input" id="main-text-{{ $q['id'] }}" name="answer"
                                rows="{{ $q['type'] === 'short_answer' ? 3 : 8 }}"
                                maxlength="{{ $q['type'] === 'short_answer' ? 1000 : 20000 }}">{{ $q['answer'] }}</textarea>
                        @endif
                        <label x-show="ready" style="display:none" class="flex items-center gap-2 text-sm">
                            <input type="checkbox" x-ref="flag" @checked($q['flagged'])> Tandai ragu-ragu
                        </label>
                    </fieldset>
                    <div class="flex flex-wrap gap-2">
                        <button name="action" value="save" type="submit" class="cbt-button cbt-button-secondary"
                            :disabled="locked()">Simpan Jawaban</button>
                    </div>
                    @if($q['answer'] !== null)
                    <p x-show="!ready" class="cbt-muted text-xs">Jawaban tersimpan.</p>@endif
                </form>
            </x-ui.card>
