<?php

namespace App\Services\Questions;

use App\Enums\QuestionType;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use ZipArchive;

class QuestionImportTemplate
{
    public function sample(): array
    {
        $rows = [QuestionImportDocument::HEADERS];
        $examples = [
            'Q001'=>[['type','single_choice'],['title','Persamaan Linear'],['prompt','Jika 2x = 10, nilai x adalah...'],['correct','5'],['wrong','4'],['wrong','6']],
            'Q002'=>[['type','multiple_choice'],['title','Bilangan Prima'],['prompt','Pilih semua bilangan prima.'],['method','proportional'],['correct','2'],['correct','3'],['wrong','4']],
            'Q003'=>[['type','categorical'],['title','Operasi Hitung'],['prompt','Tentukan benar atau salah.'],['method','half_credit'],['target','Benar'],['target','Salah'],['item','1 | 2 + 2 = 4'],['item','2 | 5 + 1 = 7']],
            'Q004'=>[['type','matching'],['title','Perangkat Komputer'],['prompt','Pasangkan perangkat dengan fungsinya.'],['method','proportional'],['target','Input teks'],['target','Menampilkan gambar'],['target','Mencetak dokumen'],['item','1 | Keyboard'],['item','2 | Monitor']],
            'Q005'=>[['type','short_answer'],['title','Sinonim'],['prompt','Tuliskan sinonim kata cermat.'],['case_sensitive','0'],['answer','100 | teliti'],['answer','100 | saksama'],['answer','50 | hati-hati']],
            'Q006'=>[['type','essay'],['title','Fakta dan Opini'],['prompt','Jelaskan perbedaan fakta dan opini.'],['guidance','Jelaskan kedua konsep dengan contoh.'],['criterion','30 | Ketepatan konsep'],['criterion','20 | Contoh yang sesuai']],
        ];
        foreach ($examples as $key=>$fields) { foreach ($fields as [$field,$value]) { $rows[]=[$key,$field,$value]; } }
        return $rows;
    }

    private function xml(string $text): string { return htmlspecialchars($text,ENT_XML1|ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }

    public function xlsx(?array $rows = null): string
    {
        $workbook = new Spreadsheet(); $sheet = $workbook->getActiveSheet(); $sheet->setTitle('Soal');
        foreach ($rows ?? $this->sample() as $i=>$row) {
            foreach ($row as $j=>$value) { $sheet->setCellValueExplicit([$j+1,$i+1],(string)$value,DataType::TYPE_STRING); }
        }
        $sheet->getStyle('A1:C1')->getFont()->setBold(true);
        $sheet->getStyle('A2:C1000')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle('C1:C'.($sheet->getHighestRow()))->getAlignment()->setWrapText(true);
        $sheet->getColumnDimension('A')->setWidth(14); $sheet->getColumnDimension('B')->setWidth(23); $sheet->getColumnDimension('C')->setWidth(90);
        $sheet->freezePane('A2');
        return $this->writeWorkbook($workbook);
    }

    public function teacherXlsx(?array $questions = null, ?array $details = null): string
    {
        $workbook = new Spreadsheet();
        $bank = $workbook->getActiveSheet()->setTitle('Bank Soal');
        $detail = $workbook->createSheet()->setTitle('Rincian');
        $help = $workbook->createSheet()->setTitle('Petunjuk');
        $examples = $workbook->createSheet()->setTitle('Contoh');
        $exampleDetails = $workbook->createSheet()->setTitle('Contoh Rincian');
        $lists = $workbook->createSheet()->setTitle('Daftar');
        $types = array_map(fn ($type) => $type->label(), QuestionType::cases());
        $this->fillSheet($bank, [TeacherQuestionImport::MAIN, ...($questions ?? [])], 1000);
        $this->fillSheet($detail, [TeacherQuestionImport::DETAIL, ...($details ?? [])], 1000);
        $this->fillSheet($examples, [TeacherQuestionImport::MAIN, ...$this->teacherExamples()], 7);
        $this->fillSheet($exampleDetails, [TeacherQuestionImport::DETAIL, ...$this->teacherDetails()], 19);
        $this->fillSheet($help, [
            ['Cara mengisi'],
            ['1. Isi Bank Soal. Gunakan No unik, jenis soal dan teks soal. Judul boleh dikosongkan.'],
            ['2. Untuk pilihan ganda isi A hingga J sesuai kebutuhan. Kunci tunggal: B. Kunci kompleks: A,C.'],
            ['3. Untuk isian singkat, Kunci menerima satu jawaban bernilai penuh. Tambahkan alternatif pada Rincian jika perlu.'],
            ['4. Rincian menggunakan No yang sama. Urutan Pilihan Pasangan menentukan nomor 1, 2, dan seterusnya.'],
            ['5. Pasangan Benar: nomor pilihan | teks; Alternatif Jawaban: persen | jawaban; Rubrik: poin | kriteria.'],
            ['6. Baca Contoh dan Contoh Rincian. Kedua lembar tersebut tidak ikut diimpor.'],
            ['7. Untuk gambar, pilih Sisipkan Gambar di atas sel. Sudut kiri atas gambar berada di sel C pada baris soal.'],
            ['8. Maksimal 25 soal dan 10 gambar (total 2 MB). Simpan XLSX, unggah dan periksa pratinjau.'],
            ['9. Kode Bacaan ditulis dengan huruf besar. Isi Judul Bacaan dan Bacaan pada soal pertama yang menggunakannya.'],
        ], 10);
        $help->getColumnDimension('A')->setWidth(110);

        $lists->fromArray(array_map(fn ($type) => [$type], $types), null, 'A1');
        $lists->fromArray(array_map(fn ($method) => [$method], array_keys(TeacherQuestionImport::METHODS)), null, 'B1');
        $lists->fromArray(array_map(fn ($letter) => [$letter], range('A', 'J')), null, 'C1');
        foreach (['JenisSoal' => 'A1:A6', 'Penuh' => 'B1', 'Kredit' => 'B1:B3', 'Pilihan' => 'C1:C10', 'Kosong' => 'D1'] as $name => $range) {
            $workbook->addNamedRange(new NamedRange($name, $lists, $range));
        }
        $lists->setSheetState('hidden');
        $this->dropdown($bank, 'B2:B1000', 'JenisSoal');
        $this->dropdown($bank, 'N2:N1000', 'IF($B2="'.$types[0].'",Pilihan,Kosong)', false);
        $this->dropdown($bank, 'O2:O1000', 'IF($B2="'.$types[0].'",Penuh,IF(OR($B2="'.$types[1].'",$B2="'.$types[2].'",$B2="'.$types[3].'"),Kredit,Kosong))');
        $this->dropdown($detail, 'B2:B1000', '"'.implode(',', array_keys(TeacherQuestionImport::FIELDS)).'"');

        $choice = 'AND($B2<>"",$B2<>"'.$types[0].'",$B2<>"'.$types[1].'")';
        foreach (['D2:M1000' => $choice, 'N2:N1000' => 'AND('.$choice.',$B2<>"'.$types[4].'")',
            'O2:O1000' => 'OR($B2="'.$types[4].'",$B2="'.$types[5].'")', 'Q2:Q1000' => 'AND($B2<>"",$B2<>"'.$types[5].'")'] as $range => $formula) {
            $rule = new Conditional();
            $rule->setConditionType(Conditional::CONDITION_EXPRESSION)->addCondition($formula);
            $rule->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE5E7EB');
            $bank->getStyle($range)->setConditionalStyles([$rule]);
        }
        $workbook->setActiveSheetIndex(0);
        return $this->writeWorkbook($workbook);
    }

    private function fillSheet(Worksheet $sheet, array $rows, int $lastRow): void
    {
        foreach ($rows as $i => $row) {
            foreach ($row as $j => $value) {
                if ($value !== '') {
                    $sheet->setCellValueExplicit([$j + 1, $i + 1], (string) $value, DataType::TYPE_STRING);
                }
            }
        }
        $lastColumn = $sheet->getHighestColumn();
        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastColumn}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFDBEAFE');
        $sheet->getStyle("A2:{$lastColumn}$lastRow")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        $sheet->getStyle("A1:{$lastColumn}$lastRow")->getAlignment()->setWrapText(true);
        foreach (range('A', $lastColumn) as $column) {
            $sheet->getColumnDimension($column)->setWidth(['A' => 8, 'B' => 33, 'C' => 55, 'Q' => 36][$column] ?? 18);
        }
        $sheet->freezePane($lastColumn === 'Q' ? 'D2' : 'A2');
        if ($lastColumn !== 'A') {
            $sheet->setAutoFilter("A1:{$lastColumn}$lastRow");
        }
        if ($lastColumn === 'Q') {
            $sheet->getStyle('A1:C1')->getFill()->getStartColor()->setARGB('FFBFDBFE');
        }
    }

    private function dropdown(Worksheet $sheet, string $range, string $formula, bool $strict = true): void
    {
        $validation = new DataValidation();
        $validation->setType(DataValidation::TYPE_LIST)->setFormula1($formula)->setAllowBlank(true)
            ->setShowDropDown(true)->setShowErrorMessage($strict)->setErrorStyle(DataValidation::STYLE_STOP)
            ->setErrorTitle('Pilihan tidak tersedia')->setError('Pilih nilai yang tersedia pada daftar.');
        $sheet->setDataValidation($range, $validation);
    }

    public function teacherExamples(): array
    {
        $t = array_map(fn ($type) => $type->label(), QuestionType::cases());
        return [
            ['1', $t[0], 'Jika 2x = 10, nilai x adalah...', '5', '4', '6', '', '', '', '', '', '', '', 'A', '', 'Persamaan Linear'],
            ['2', $t[1], 'Pilih semua bilangan prima.', '2', '3', '4', '', '', '', '', '', '', '', 'A,B', 'Proporsional', 'Bilangan Prima'],
            ['3', $t[2], 'Tentukan benar atau salah.', '', '', '', '', '', '', '', '', '', '', '', 'Kredit Setengah', 'Operasi Hitung'],
            ['4', $t[3], 'Pasangkan perangkat dengan fungsinya.', '', '', '', '', '', '', '', '', '', '', '', 'Proporsional', 'Perangkat Komputer'],
            ['5', $t[4], 'Tuliskan sinonim kata cermat.', '', '', '', '', '', '', '', '', '', '', 'teliti', '', 'Sinonim'],
            ['6', $t[5], 'Jelaskan perbedaan fakta dan opini.', '', '', '', '', '', '', '', '', '', '', '', '', 'Fakta dan Opini', 'Jelaskan kedua konsep dengan contoh.'],
        ];
    }

    public function teacherDetails(): array
    {
        return [
            ['3', 'Pilihan Pasangan', 'Benar'], ['3', 'Pilihan Pasangan', 'Salah'],
            ['3', 'Pasangan Benar', '1 | 2 + 2 = 4'], ['3', 'Pasangan Benar', '2 | 5 + 1 = 7'],
            ['4', 'Pilihan Pasangan', 'Input teks'], ['4', 'Pilihan Pasangan', 'Menampilkan gambar'],
            ['4', 'Pilihan Pasangan', 'Mencetak dokumen'], ['4', 'Pasangan Benar', '1 | Keyboard'],
            ['4', 'Pasangan Benar', '2 | Monitor'], ['5', 'Alternatif Jawaban', '100 | saksama'],
            ['5', 'Alternatif Jawaban', '50 | hati-hati'], ['6', 'Rubrik', '30 | Ketepatan konsep'],
            ['6', 'Rubrik', '20 | Contoh yang sesuai'],
        ];
    }

    public function teacherDocx(?array $lines = null): string
    {
        $lines ??= ['CONTOH — HAPUS BARIS INI DAN GANTI ISI SOAL SEBELUM UNGGAH', ...$this->wordExamples()];
        $body = $this->paragraph(TeacherQuestionImport::WORD, true);
        foreach ($lines as $line) {
            $body .= $this->paragraph($line);
        }
        return $this->packageWord($body);
    }

    public function wordExamples(): array
    {
        $lines = [];
        foreach ($this->teacherExamples() as $row) {
            $lines[] = "$row[0]. $row[2]";
            $lines[] = "Jenis Soal: $row[1]";
            foreach (range('A', 'J') as $i => $letter) {
                if ($row[$i + 3] !== '') {
                    $lines[] = "$letter. ".$row[$i + 3];
                }
            }
            foreach ([13 => 'Kunci', 14 => 'Penilaian', 15 => 'Judul', 16 => 'Pedoman Koreksi'] as $i => $label) {
                if (($row[$i] ?? '') !== '') {
                    $lines[] = "$label: ".$row[$i];
                }
            }
            foreach ($this->teacherDetails() as [$number, $label, $value]) {
                if ($number === $row[0]) {
                    $lines[] = "$label: $value";
                }
            }
            $lines[] = '';
        }
        return $lines;
    }

    private function paragraph(string $text, bool $bold = false): string
    {
        return '<w:p><w:r>'.($bold ? '<w:rPr><w:b/></w:rPr>' : '')
            .'<w:t xml:space="preserve">'.$this->xml($text).'</w:t></w:r></w:p>';
    }

    private function writeWorkbook(Spreadsheet $workbook): string
    {
        ob_start();
        try { (new Xlsx($workbook))->save('php://output'); return (string)ob_get_contents(); }
        finally { ob_end_clean(); $workbook->disconnectWorksheets(); }
    }

    public function docx(?array $rows = null): string
    {
        // Minimal standards-based Word table. No macros, external relationships or executable elements.
        $xml='<w:tbl>'
            .'<w:tblPr><w:tblW w:w="0" w:type="auto"/><w:tblBorders><w:top w:val="single" w:sz="4"/><w:left w:val="single" w:sz="4"/><w:bottom w:val="single" w:sz="4"/><w:right w:val="single" w:sz="4"/><w:insideH w:val="single" w:sz="4"/><w:insideV w:val="single" w:sz="4"/></w:tblBorders></w:tblPr>'
            .'<w:tblGrid><w:gridCol w:w="1400"/><w:gridCol w:w="2000"/><w:gridCol w:w="5800"/></w:tblGrid>';
        foreach ($rows ?? $this->sample() as $i=>$row) {
            $xml.='<w:tr>'.($i===0?'<w:trPr><w:tblHeader/></w:trPr>':'');
            foreach ($row as $j=>$value) {
                $xml.='<w:tc><w:tcPr><w:tcW w:w="'.[1400,2000,5800][$j].'" w:type="dxa"/></w:tcPr>';
                foreach (explode("\n",str_replace(["\r\n","\r"],"\n",(string)$value)) as $line) {
                    $xml.='<w:p><w:r>'.($i===0?'<w:rPr><w:b/></w:rPr>':'').'<w:t xml:space="preserve">'.$this->xml($line).'</w:t></w:r></w:p>';
                }
                $xml.='</w:tc>';
            }
            $xml.='</w:tr>';
        }
        return $this->packageWord($xml.'</w:tbl>');
    }

    private function packageWord(string $body): string
    {
        $w = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $r = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="'.$w.'" xmlns:r="'.$r.'"><w:body>'
            .$body.'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="900" w:right="900" w:bottom="900" w:left="900"/></w:sectPr></w:body></w:document>';
        $path=tempnam(sys_get_temp_dir(),'cbt_docx_');
        if ($path===false) { throw new RuntimeException('Unable to create Word template.'); }
        try {
            $zip=new ZipArchive();
            if ($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true) { throw new RuntimeException('Unable to open Word template.'); }
            $zip->addFromString('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
            $zip->addFromString('_rels/.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$r.'/officeDocument" Target="word/document.xml"/></Relationships>');
            $zip->addFromString('word/document.xml',$xml);
            if (! $zip->close()) { throw new RuntimeException('Unable to finish Word template.'); }
            $bytes=file_get_contents($path);
            if ($bytes===false) { throw new RuntimeException('Unable to read Word template.'); }
            return $bytes;
        } finally { @unlink($path); }
    }
}
