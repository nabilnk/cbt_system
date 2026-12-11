<?php

namespace App\Services\Questions;

use App\Enums\QuestionType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Compile the template into the exact existing editor contracts. */
class QuestionImportCompiler
{
    public const MAX_QUESTIONS = 25;

    public function __construct(
        private readonly RichDocumentService $documents,
        private readonly ObjectiveQuestionService $objective,
        private readonly WrittenQuestionService $written,
        private readonly QuestionMediaService $media
    ) {}

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }

    private function label(string $field): string
    {
        $labels = array_flip(TeacherQuestionImport::FIELDS) + [
            'type' => 'Jenis Soal', 'title' => 'Judul', 'prompt' => 'Soal', 'method' => 'Penilaian',
            'guidance' => 'Pedoman Koreksi', 'correct' => 'Pilihan dengan Kunci', 'wrong' => 'Pilihan lainnya',
        ];
        return $labels[$field] ?? 'rincian tambahan';
    }

    public function group(array $rows): array
    {
        $groups = []; $last = null;
        foreach ($rows as $number => $row) {
            [$key, $field, $value] = array_map('trim', $row['cells']);
            $images = $row['images'];
            if ($key === '' && $field === '' && $value === '' && $images === []) { continue; }
            if (! preg_match('/\A[A-Z][A-Z0-9_-]{0,19}\z/', $key)
                || ! preg_match('/\A[a-z_]{1,30}\z/', $field)
                || mb_strlen($value) > 16000 || ($value === '' && $images === [])) {
                $location = $row['location'] ?? "Baris $number";
                $this->invalid("$location: periksa nomor, bagian, dan isi. Isi maksimal 16.000 karakter per bagian.");
            }
            if ($key !== $last && isset($groups[$key])) { $this->invalid("Baris $number: setiap blok soal harus berurutan."); }
            $groups[$key][] = ['row'=>$number, 'field'=>$field, 'value'=>$value, 'images'=>$images,
                'location'=>$row['location'] ?? "Baris $number"];
            $last = $key;
            if (count($groups) > self::MAX_QUESTIONS || count($groups[$key]) > 40) {
                $this->invalid('Maksimal 25 soal per file dan 40 baris per soal.');
            }
        }
        if ($groups === []) { $this->invalid('Dokumen tidak memiliki soal.'); }
        return $groups;
    }

    private function one(array $fields, string $name, bool $required = false, string $default = ''): string
    {
        $entries = $fields[$name] ?? [];
        if (count($entries) > 1 || ($required && count($entries) !== 1)) {
            $this->invalid($this->label($name).' harus diisi tepat satu kali.');
        }
        if (($entries[0]['images'] ?? []) !== []) { $this->invalid($this->label($name).' hanya menerima teks.'); }
        return $entries[0]['value'] ?? $default;
    }

    private function singleRow(array $fields, string $name): array
    {
        if (count($fields[$name] ?? []) !== 1) { $this->invalid($this->label($name).' harus diisi tepat satu kali.'); }
        return $fields[$name][0];
    }

    private function split(string $value): array
    {
        $parts = array_map('trim', explode('|', $value, 2));
        if (count($parts) !== 2 || ! preg_match('/\A[0-9]{1,3}\z/', $parts[0])) {
            $this->invalid('Gunakan format angka | isi.');
        }
        return [(int)$parts[0], $parts[1]];
    }

    /** Images are validated using the same GD encoder as regular media uploads. */
    public function withImage(string $encoded, callable $callback): mixed
    {
        $bytes = base64_decode($encoded, true);
        if ($bytes === false || $bytes === '' || strlen($bytes) > 2*1024*1024) {
            $this->invalid('Data gambar tidak valid.');
        }
        $path = tempnam(sys_get_temp_dir(), 'cbtqi_');
        if ($path === false) { throw new RuntimeException('Unable to create temporary image.'); }
        try {
            if (file_put_contents($path, $bytes) !== strlen($bytes)) { throw new RuntimeException('Unable to write temporary image.'); }
            return $callback(new UploadedFile($path, 'import-image.png', null, null, true));
        } finally { @unlink($path); }
    }

    /** No user-supplied database image IDs are accepted. Images are appended as blocks. */
    private function richField(array $row, string $key, string $text, bool $target = false): array
    {
        $text = trim($text);
        if (preg_match('/^\s*::image/m', str_replace("\r", "\n", $text))) {
            $this->invalid('Sisipkan gambar dari dokumen; jangan menulis ID gambar.');
        }
        $images = [];
        foreach ($row['images'] as $index => $bytes) {
            $this->withImage($bytes, fn ($file) => $this->media->validateImportImage($file));
            $images[] = ['bytes'=>$bytes, 'alt'=>"Gambar $key baris {$row['row']}-".($index+1)];
        }
        $source = $this->source(['text'=>$text, 'images'=>$images], array_map(fn ($i)=>999999999999990+$i, array_keys($images)));
        $plain = $this->documents->parse($source)['plain'];
        if ($target) { $plain = str_replace("\n", ' ', $plain); }
        return ['text'=>$text, 'images'=>$images, 'plain'=>$plain];
    }

    public function source(array $field, array $ids): string
    {
        if (count($ids) !== count($field['images'])) { throw new \LogicException('Image mapping mismatch.'); }
        $parts = [$field['text']];
        foreach ($field['images'] as $index=>$image) { $parts[] = '::image '.$ids[$index].' '.$image['alt']; }
        return trim(implode("\n", $parts));
    }

    public function compile(string $key, array $rows): array
    {
        $fields = [];
        foreach ($rows as $row) { $fields[$row['field']][] = $row; }
        $type = QuestionType::tryFrom($this->one($fields, 'type', true));
        if ($type === null) { $this->invalid('Jenis soal tidak valid.'); }
        $allowed = ['type','title','competency','prompt','stimulus_key','stimulus_title','stimulus'];
        $allowed = array_merge($allowed, match($type) {
            QuestionType::SingleChoice, QuestionType::MultipleChoice => ['method','correct','wrong'],
            QuestionType::Categorical, QuestionType::Matching => ['method','item','target'],
            QuestionType::ShortAnswer => ['case_sensitive','answer'],
            QuestionType::Essay => ['guidance','criterion'],
        });
        foreach (array_diff(array_keys($fields), $allowed) as $name) {
            $this->invalid($this->label($name).' tidak sesuai jenis soal. Periksa jenis soal atau hapus bagian tersebut.');
        }
        $metadata = Validator::make([
            'type'=>$type->value,
            'title'=>$this->one($fields, 'title', true),
            'competency'=>$this->one($fields, 'competency') ?: null,
        ], ['type'=>['required'], 'title'=>['required','string','max:150'], 'competency'=>['nullable','string','max:255']], [
            'title.required'=>'Isi Judul soal.',
            'title.max'=>'Judul maksimal 150 karakter.',
            'competency.max'=>'Kompetensi maksimal 255 karakter.',
        ])->validate();
        $prompt = $this->singleRow($fields, 'prompt');
        $rich = ['prompt'=>$this->richField($prompt, $key, $prompt['value'])];
        $payload = ['version_id'=>1, 'prompt'=>$rich['prompt']['plain']];
        if ($type->usesOptions()) {
            $payload['method'] = $this->one($fields, 'method', false, 'all_or_nothing');
            $payload['items'] = [];
            if (in_array($type, [QuestionType::SingleChoice,QuestionType::MultipleChoice], true)) {
                foreach ($rows as $row) {
                    if (! in_array($row['field'], ['correct','wrong'], true)) { continue; }
                    $name = sprintf('item_%02d', count($payload['items'])+1);
                    $rich[$name] = $this->richField($row, $key, $row['value']);
                    $payload['items'][] = ['content'=>$rich[$name]['plain'], 'correct'=>$row['field']==='correct'?'1':'0'];
                }
            } else {
                foreach ($fields['item'] ?? [] as $row) {
                    [$target, $text] = $this->split($row['value']);
                    $name = sprintf('item_%02d', count($payload['items'])+1);
                    $rich[$name] = $this->richField($row, $key, $text);
                    $payload['items'][] = ['content'=>$rich[$name]['plain'], 'target'=>$target-1];
                }
                $payload['targets'] = [];
                foreach ($fields['target'] ?? [] as $row) {
                    $name = sprintf('target_%02d', count($payload['targets'])+1);
                    $rich[$name] = $this->richField($row, $key, $row['value'], true);
                    $payload['targets'][] = $rich[$name]['plain'];
                }
            }
            $this->objective->validateForImport($type, $payload);
        } elseif ($type === QuestionType::ShortAnswer) {
            $payload['case_sensitive'] = $this->one($fields,'case_sensitive',false,'0');
            $payload['alternatives'] = [];
            foreach ($fields['answer'] ?? [] as $row) {
                if ($row['images'] !== []) { $this->invalid('Alternatif jawaban tidak boleh berisi gambar.'); }
                [$percent,$text] = $this->split($row['value']);
                $payload['alternatives'][] = ['text'=>$text,'credit_percent'=>$percent];
            }
            $this->written->validateForImport($type, $payload);
        } else {
            $payload['guidance'] = $this->one($fields,'guidance');
            $payload['criteria'] = [];
            foreach ($fields['criterion'] ?? [] as $row) {
                if ($row['images'] !== []) { $this->invalid('Kriteria tidak boleh berisi gambar.'); }
                [$points,$text] = $this->split($row['value']);
                $payload['criteria'][] = ['description'=>$text,'max_points'=>$points];
            }
            $this->written->validateForImport($type, $payload);
        }
        $stimulusKey = $this->one($fields, 'stimulus_key');
        $stimulusTitle = $this->one($fields, 'stimulus_title');
        $stimulus = null;
        if ($stimulusKey !== '' && ! preg_match('/\A[A-Z][A-Z0-9_-]{0,19}\z/', $stimulusKey)) { $this->invalid('Kode stimulus tidak valid.'); }
        if (isset($fields['stimulus'])) {
            if ($stimulusKey === '' || $stimulusTitle === '' || mb_strlen($stimulusTitle)>150) { $this->invalid('Isi Kode Bacaan dan Judul Bacaan (maksimal 150 karakter) bersama isi Bacaan.'); }
            $row = $this->singleRow($fields, 'stimulus');
            $stimulus = $this->richField($row,$key,$row['value']);
        } elseif ($stimulusTitle !== '') { $this->invalid('Isi Judul Bacaan hanya pada soal yang memuat isi Bacaan.'); }
        return compact('key','metadata','payload','rich','stimulusKey','stimulusTitle','stimulus');
    }

    /** Safe staff preview: no raw image bytes and no unescaped HTML. */
    public function summary(array $record): array
    {
        $payload = $record['payload']; unset($payload['version_id'], $payload['prompt']);
        return ['key'=>$record['key'], 'title'=>$record['metadata']['title'], 'type'=>$record['metadata']['type'],
            'prompt'=>$record['rich']['prompt']['plain'], 'configuration'=>$payload,
            'images'=>array_sum(array_map(fn ($f)=>count($f['images']), $record['rich']))+count($record['stimulus']['images']??[]),
            'stimulus'=>$record['stimulusKey'], 'stimulusText'=>$record['stimulus']['plain']??''];
    }
}
