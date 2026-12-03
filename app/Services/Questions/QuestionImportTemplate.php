<?php

namespace App\Services\Questions;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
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
        ob_start();
        try { (new Xlsx($workbook))->save('php://output'); return (string)ob_get_contents(); }
        finally { ob_end_clean(); $workbook->disconnectWorksheets(); }
    }

    public function docx(?array $rows = null): string
    {
        // Minimal standards-based Word table. No macros, external relationships or executable elements.
        $w='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $r='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $xml='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="'.$w.'" xmlns:r="'.$r.'"><w:body><w:tbl>'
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
        $xml.='</w:tbl><w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="900" w:right="900" w:bottom="900" w:left="900"/></w:sectPr></w:body></w:document>';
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