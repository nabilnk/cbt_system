<?php

namespace App\Services\Questions;

use App\Enums\QuestionCreditMethod;
use App\Enums\QuestionType;
use Illuminate\Validation\ValidationException;

/** Translate the teacher templates into the existing import rows. */
class TeacherQuestionImport
{
    public const MAIN = ['No', 'Jenis Soal', 'Soal', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J',
        'Kunci', 'Penilaian', 'Judul', 'Pedoman Koreksi'];
    public const DETAIL = ['No', 'Bagian', 'Isi'];
    public const WORD = 'Naskah Bank Soal CBT';
    public const METHODS = ['Benar Penuh' => 'all_or_nothing', 'Proporsional' => 'proportional', 'Kredit Setengah' => 'half_credit'];
    public const FIELDS = [
        'Kompetensi' => 'competency', 'Pilihan Pasangan' => 'target', 'Pasangan Benar' => 'item',
        'Alternatif Jawaban' => 'answer', 'Rubrik' => 'criterion', 'Bedakan Huruf Besar Kecil' => 'case_sensitive',
        'Kode Bacaan' => 'stimulus_key', 'Judul Bacaan' => 'stimulus_title', 'Bacaan' => 'stimulus',
    ];

    public static function invalid(string $location, string $message): never
    {
        throw ValidationException::withMessages(['file' => "$location — $message"]);
    }

    private function key(string $number, string $location): string
    {
        if (! preg_match('/\A[1-9][0-9]{0,8}\z/', $number)) {
            self::invalid($location, 'Isi No dengan bilangan bulat positif tanpa nol di depan.');
        }
        return 'Q'.$number;
    }

    private function row(string $key, string $field, string $value, string $location, array $images = []): array
    {
        return ['cells' => [$key, $field, $value], 'images' => $images, 'location' => $location];
    }

    public function convert(array $main, array $details, string $section = 'Bank Soal', string $detailSection = 'Rincian'): array
    {
        $types = [];
        foreach (QuestionType::cases() as $type) {
            $types[$type->label()] = $type;
        }
        $groups = [];
        foreach ($main as $line => $row) {
            $cells = array_map(fn ($value) => preg_replace('/\A\s+|\s+\z/u', '', $value), $row['cells']);
            if (! array_filter($cells, fn ($value) => $value !== '') && $row['images'] === []) {
                continue;
            }
            [$number, $label, $prompt] = $cells;
            $location = "$section, baris $line";
            $key = $this->key($number, $location);
            $location .= ", soal $number";
            if (isset($groups[$key])) {
                self::invalid($location, 'No sudah dipakai. Beri setiap soal nomor unik.');
            }
            if ($prompt === '' && $row['images'] === []) {
                self::invalid($location, 'Isi teks soal atau sisipkan gambar pada paragraf atau sel soal.');
            }
            $type = $types[$label] ?? self::invalid($location, 'Pilih Jenis Soal sesuai template.');
            $group = [
                $this->row($key, 'type', $type->value, $location),
                $this->row($key, 'title', $cells[15] === '' ? "Soal $number" : $cells[15], $location),
                $this->row($key, 'prompt', $prompt, $location, $row['images']),
            ];
            $choice = in_array($type, [QuestionType::SingleChoice, QuestionType::MultipleChoice], true);
            $options = array_filter(array_combine(range('A', 'J'), array_slice($cells, 3, 10)), fn ($value) => $value !== '');
            if ($choice) {
                $keys = preg_split('/\s*,\s*/u', mb_strtoupper($cells[13]));
                if (count(array_unique($keys)) !== count($keys) || array_diff($keys, array_keys($options))
                    || ($type === QuestionType::SingleChoice && count($keys) !== 1)) {
                    self::invalid($location, 'Isi Kunci dengan huruf pilihan yang terisi, misalnya B atau A,C.');
                }
                if (array_keys($options) !== array_slice(range('A', 'J'), 0, count($options))) {
                    self::invalid($location, 'Isi pilihan berurutan dari A tanpa melewati kolom.');
                }
                foreach ($options as $letter => $value) {
                    $group[] = $this->row($key, in_array($letter, $keys, true) ? 'correct' : 'wrong', $value, $location);
                }
            } elseif ($options || ($cells[13] !== '' && $type !== QuestionType::ShortAnswer)) {
                self::invalid($location, 'Kosongkan kolom pilihan dan Kunci untuk jenis soal ini.');
            } elseif ($cells[13] !== '') {
                $group[] = $this->row($key, 'answer', '100 | '.$cells[13], $location);
            }
            if ($cells[14] !== '') {
                $method = QuestionCreditMethod::tryFrom(self::METHODS[$cells[14]] ?? '');
                if (! in_array($method, QuestionCreditMethod::forType($type), true)) {
                    self::invalid($location, 'Pilih Penilaian sesuai jenis soal atau kosongkan.');
                }
                $group[] = $this->row($key, 'method', $method->value, $location);
            }
            if ($cells[16] !== '') {
                if ($type !== QuestionType::Essay) {
                    self::invalid($location, 'Pedoman Koreksi hanya untuk Uraian.');
                }
                $group[] = $this->row($key, 'guidance', $cells[16], $location);
            }
            $groups[$key] = $group;
        }
        foreach ($details as $line => $row) {
            [$number, $label, $value] = array_map(fn ($text) => preg_replace('/\A\s+|\s+\z/u', '', $text), $row['cells']);
            if ($number === '' && $label === '' && $value === '' && $row['images'] === []) {
                continue;
            }
            $location = "$detailSection, baris $line";
            $key = $this->key($number, $location);
            $location .= ", soal $number";
            if (! isset($groups[$key])) {
                self::invalid($location, 'No belum ada pada daftar soal. Cocokkan nomor referensinya.');
            }
            $field = self::FIELDS[$label] ?? self::invalid($location, 'Pilih Bagian sesuai petunjuk.');
            if ($field === 'case_sensitive') {
                $value = match (mb_strtolower($value)) {
                    'ya' => '1', 'tidak' => '0',
                    default => self::invalid($location, 'Isi Ya atau Tidak.'),
                };
            }
            if ($value === '') {
                self::invalid($location, 'Isi rincian ini atau hapus barisnya.');
            }
            $groups[$key][] = $this->row($key, $field, $value, $location);
        }
        return array_merge([], ...array_values($groups));
    }

    public function word(array $paragraphs): array
    {
        $main = $details = $seen = [];
        $start = null;
        $labels = ['Jenis Soal' => 1, 'Kunci' => 13, 'Penilaian' => 14, 'Judul' => 15, 'Pedoman Koreksi' => 16];
        foreach ($paragraphs as $line => $paragraph) {
            $text = trim($paragraph['text']);
            $location = "Word, paragraf $line";
            if (preg_match('/\A([1-9][0-9]{0,8})\.\s*(.*)\z/su', $text, $match)) {
                $start = $line;
                $main[$start] = ['cells' => array_fill(0, count(self::MAIN), ''), 'images' => $paragraph['images']];
                $main[$start]['cells'][0] = $match[1];
                $main[$start]['cells'][2] = $match[2];
                continue;
            }
            if ($text === '' && $paragraph['images'] === []) {
                continue;
            }
            if ($start === null) {
                self::invalid($location, 'Mulai soal dengan nomor yang diketik, misalnya 1. Teks soal.');
            }
            if (preg_match('/\A([A-J])\.\h*(.+)\z/su', $text, $match)) {
                $column = ord($match[1]) - ord('A') + 3;
                $value = $match[2];
            } elseif (preg_match('/\A([^:\n]+):\h*(.*)\z/su', $text, $match)) {
                $label = trim($match[1]);
                $value = $match[2];
                if (isset(self::FIELDS[$label]) && $paragraph['images'] === []) {
                    $details[$line] = ['cells' => [$main[$start]['cells'][0], $label, $value], 'images' => []];
                    continue;
                }
                if ($label === 'Lanjutan Soal') {
                    $main[$start]['cells'][2] .= "\n".$value;
                    array_push($main[$start]['images'], ...$paragraph['images']);
                    continue;
                }
                $column = $labels[$label] ?? self::invalid($location, 'Gunakan label sesuai template Word.');
            } else {
                self::invalid($location, 'Gunakan label Lanjutan Soal untuk menambah paragraf atau gambar.');
            }
            if (isset($seen[$start][$column]) || $paragraph['images'] !== [] || trim($value) === '') {
                self::invalid($location, 'Isi bagian ini sekali dengan teks. Letakkan gambar pada paragraf soal.');
            }
            $seen[$start][$column] = true;
            $main[$start]['cells'][$column] = $value;
        }
        return $this->convert($main, $details, 'Word, naskah', 'Word, rincian');
    }
}
