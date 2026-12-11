<?php

namespace App\Services\Questions;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/** Read only the supported, bounded OOXML template subset. Never extract a ZIP to disk. */
class QuestionImportDocument
{
    public const HEADERS = ['question', 'field', 'value'];
    private const MAX_ROWS = 1000;
    private const MAX_IMAGE_BYTES = 2 * 1024 * 1024;
    private const S = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const A = 'http://schemas.openxmlformats.org/drawingml/2006/main';
    private const XDR = 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing';
    private const WP = 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing';
    private const PR = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private ZipArchive $zip;
    private array $entries = [];
    private int $imageBytes = 0;
    private int $imageCount = 0;

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }

    private function nodes(DOMNode $node, string $query): array
    {
        $xpath = new DOMXPath($node instanceof DOMDocument ? $node : $node->ownerDocument);
        foreach (['s'=>self::S, 'w'=>self::W, 'r'=>self::R, 'a'=>self::A,
            'xdr'=>self::XDR, 'wp'=>self::WP, 'pr'=>self::PR] as $prefix=>$uri) {
            $xpath->registerNamespace($prefix, $uri);
        }
        $list = $xpath->query($query, $node instanceof DOMDocument ? null : $node);
        if ($list === false) { throw new \LogicException('Invalid internal XPath.'); }
        return iterator_to_array($list, false);
    }

    private function bytes(string $name): string
    {
        if (! isset($this->entries[$name])) { $this->invalid('Bagian dokumen tidak ditemukan.'); }
        $data = $this->zip->getFromName($name, $this->entries[$name] + 1);
        if (! is_string($data) || strlen($data) !== $this->entries[$name]) {
            $this->invalid('Bagian dokumen tidak dapat dibaca.');
        }
        return $data;
    }

    private function xml(string $name): DOMDocument
    {
        $raw = $this->bytes($name);
        if (strlen($raw) > 4 * 1024 * 1024 || ! mb_check_encoding($raw, 'UTF-8')
            || str_contains($raw, "\0") || preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $raw)) {
            $this->invalid('XML dokumen tidak didukung.');
        }
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $ok = $doc->loadXML($raw, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (! $ok || $doc->doctype !== null) { $this->invalid('XML dokumen tidak valid.'); }
        return $doc;
    }

    private function inspect(): void
    {
        if ($this->zip->numFiles > 500) { $this->invalid('Arsip memiliki terlalu banyak bagian.'); }
        $total = 0;
        $seen = [];
        for ($i = 0; $i < $this->zip->numFiles; $i++) {
            $stat = $this->zip->statIndex($i);
            if ($stat === false) { $this->invalid('Arsip tidak valid.'); }
            $name = $stat['name'];
            $lower = strtolower($name);
            if (! preg_match('~\A[A-Za-z0-9_./\[\]-]+\z~', $name)
                || str_starts_with($name, '/') || preg_match('~(?:^|/)\.\.?(/|$)~', $name)
                || isset($seen[$lower]) || preg_match('~(?:vbaproject|activex|embeddings/|externallinks/|customui/|altchunk|xl/richdata/|xl/charts/)~i', $name)
                || ($stat['encryption_method'] ?? 0) !== 0) {
                $this->invalid('Arsip mengandung bagian yang tidak diizinkan.');
            }
            $seen[$lower] = true;
            $size = (int) $stat['size'];
            $total += $size;
            if ($size < 0 || $size > 4 * 1024 * 1024 || $total > 20 * 1024 * 1024) {
                $this->invalid('Ukuran isi arsip melebihi batas.');
            }
            if (! str_ends_with($name, '/')) { $this->entries[$name] = $size; }
        }
        foreach (array_keys($this->entries) as $name) {
            if (str_ends_with(strtolower($name), '.rels')) {
                foreach ($this->nodes($this->xml($name), '/pr:Relationships/pr:Relationship') as $rel) {
                    if (strcasecmp($rel->getAttribute('TargetMode'), 'External') === 0) {
                        $this->invalid('Tautan eksternal tidak diperbolehkan.');
                    }
                }
            }
        }
    }

    private function relationships(string $part): array
    {
        $name = dirname($part).'/_rels/'.basename($part).'.rels';
        if (! isset($this->entries[$name])) { return []; }
        $result = [];
        foreach ($this->nodes($this->xml($name), '/pr:Relationships/pr:Relationship') as $rel) {
            $id = $rel->getAttribute('Id');
            if ($id === '' || isset($result[$id])) { $this->invalid('Relasi dokumen tidak valid.'); }
            $result[$id] = [$rel->getAttribute('Type'), $rel->getAttribute('Target')];
        }
        return $result;
    }

    private function target(string $part, array $rels, string $id, string $type, string $prefix): string
    {
        [$kind, $target] = $rels[$id] ?? ['', ''];
        if ($kind !== self::R.'/'.$type || ! preg_match('~\A[A-Za-z0-9_./-]+\z~', $target)) {
            $this->invalid('Referensi bagian dokumen tidak didukung.');
        }
        $segments = [];
        $path = str_starts_with($target, '/') ? ltrim($target, '/') : dirname($part).'/'.$target;
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') { continue; }
            if ($segment === '..') {
                if ($segments === []) { $this->invalid('Referensi dokumen tidak valid.'); }
                array_pop($segments);
            } else { $segments[] = $segment; }
        }
        $name = implode('/', $segments);
        if (! str_starts_with($name, $prefix) || ! isset($this->entries[$name])) {
            $this->invalid('Referensi dokumen tidak tersedia.');
        }
        return $name;
    }

    private function image(string $part, array $rels, DOMElement $blip, string $prefix): string
    {
        if ($blip->hasAttributeNS(self::R, 'link')) { $this->invalid('Gambar tertaut tidak didukung.'); }
        $name = $this->target($part, $rels, $blip->getAttributeNS(self::R, 'embed'), 'image', $prefix);
        $data = $this->bytes($name);
        $this->imageBytes += strlen($data);
        if (++$this->imageCount > 10 || $this->imageBytes > self::MAX_IMAGE_BYTES || $data === '') {
            $this->invalid('Maksimal 10 gambar dengan total 2 MB per dokumen.');
        }
        return base64_encode($data);
    }

    private function text(DOMNode $node, string $path): string
    {
        return implode('', array_map(fn ($n) => $n->textContent, $this->nodes($node, $path)));
    }

    private function xlsx(): array
    {
        $part = 'xl/workbook.xml';
        $doc = $this->xml($part);
        $sheets = $this->nodes($doc, '/s:workbook/s:sheets/s:sheet');
        $rels = $this->relationships($part);
        if (count($sheets) === 1) {
            return $this->worksheet($this->sheetPart($sheets[0], $rels), self::HEADERS);
        }
        $named = [];
        foreach ($sheets as $sheet) {
            $name = $sheet->getAttribute('name');
            if (isset($named[$name]) || ! in_array($name, ['Bank Soal', 'Rincian', 'Petunjuk', 'Contoh', 'Contoh Rincian', 'Daftar'], true)) {
                $this->invalid('Gunakan lembar dari template Excel. Nama lembar tambahan atau format campuran tidak didukung.');
            }
            $named[$name] = $sheet;
        }
        if (! isset($named['Bank Soal'], $named['Rincian'])) {
            $this->invalid('Template Excel memerlukan lembar Bank Soal dan Rincian.');
        }
        $main = $this->worksheet($this->sheetPart($named['Bank Soal'], $rels), TeacherQuestionImport::MAIN, true, true);
        $details = $this->worksheet($this->sheetPart($named['Rincian'], $rels), TeacherQuestionImport::DETAIL, true, false);
        return (new TeacherQuestionImport())->convert($main, $details);
    }

    private function sheetPart(DOMElement $sheet, array $rels): string
    {
        if (in_array($sheet->getAttribute('state'), ['hidden', 'veryHidden'], true)) {
            $this->invalid('Tampilkan kembali lembar yang berisi data soal.');
        }
        return $this->target('xl/workbook.xml', $rels, $sheet->getAttributeNS(self::R, 'id'), 'worksheet', 'xl/worksheets/');
    }

    private function worksheet(string $sheetPart, array $headers, bool $teacher = false, bool $allowImages = true): array
    {
        $sheet = $this->xml($sheetPart);
        if ($this->nodes($sheet, '//s:f|//s:mergeCell|//s:hyperlink|//s:oleObject|//s:legacyDrawing')) {
            $this->invalid('Formula, merge cell, hyperlink dan objek lama tidak didukung.');
        }
        $shared = [];
        if (isset($this->entries['xl/sharedStrings.xml'])) {
            foreach ($this->nodes($this->xml('xl/sharedStrings.xml'), '/s:sst/s:si') as $si) {
                $shared[] = $this->text($si, './s:t|./s:r/s:t');
            }
        }
        $rows = [];
        foreach ($this->nodes($sheet, '/s:worksheet/s:sheetData/s:row') as $row) {
            $n = (int) $row->getAttribute('r');
            if ($n < 1 || $n > self::MAX_ROWS || isset($rows[$n])) { $this->invalid('Nomor baris Excel tidak valid atau melebihi batas.'); }
            $cells = array_fill(0, count($headers), ''); $used = [];
            foreach ($this->nodes($row, './s:c') as $cell) {
                if (! preg_match('/\A([A-Z])([1-9][0-9]*)\z/', $cell->getAttribute('r'), $m) || (int)$m[2] !== $n || ord($m[1]) - 65 >= count($headers)) {
                    $this->invalid('Gunakan hanya kolom dari template di lembar data.');
                }
                $col = ord($m[1]) - 65;
                if (isset($used[$col])) { $this->invalid('Sel Excel duplikat.'); }
                $used[$col] = true;
                $type = $cell->getAttribute('t');
                $raw = $this->text($cell, './s:v');
                if ($type === 's') {
                    if (! ctype_digit($raw) || ! array_key_exists((int)$raw, $shared)) { $this->invalid('Shared string Excel tidak valid.'); }
                    $cells[$col] = $shared[(int)$raw];
                } elseif ($type === 'inlineStr') {
                    $cells[$col] = $this->text($cell, './s:is/s:t|./s:is/s:r/s:t');
                } elseif ($raw === '' && $type !== 'e') {
                    $cells[$col] = '';
                } elseif ($teacher && in_array($type, ['', 'n'], true) && is_numeric($raw)) {
                    $cells[$col] = $raw;
                } else {
                    $this->invalid("Baris $n: seluruh sel harus berformat Text, bukan angka atau formula.");
                }
            }
            $rows[$n] = ['cells'=>$cells, 'images'=>[]];
        }
        $drawings = $this->nodes($sheet, '/s:worksheet/s:drawing');
        if (count($drawings) > 1 || (! $allowImages && $drawings !== [])) { $this->invalid('Drawing Excel tidak didukung.'); }
        foreach ($drawings as $drawing) {
            $p = $this->target($sheetPart, $this->relationships($sheetPart), $drawing->getAttributeNS(self::R, 'id'), 'drawing', 'xl/drawings/');
            $d = $this->xml($p); $rels = $this->relationships($p);
            $anchors = $this->nodes($d, '/xdr:wsDr/*');
            foreach ($anchors as $anchor) {
                if (! in_array($anchor->localName, ['oneCellAnchor','twoCellAnchor'], true)
                    || count($this->nodes($anchor, './xdr:pic')) !== 1
                    || $this->nodes($anchor, './xdr:sp|./xdr:grpSp|./xdr:graphicFrame|./xdr:cxnSp')) {
                    $this->invalid('Excel hanya mendukung gambar biasa yang ditambatkan ke sel.');
                }
                $col = $this->text($anchor, './xdr:from/xdr:col');
                $row = $this->text($anchor, './xdr:from/xdr:row');
                $blips = $this->nodes($anchor, './xdr:pic//a:blip');
                if ($col !== '2' || ! ctype_digit($row) || (int)$row >= self::MAX_ROWS
                    || ! isset($rows[(int)$row+1]) || (int)$row === 0 || count($blips) !== 1) {
                    $this->invalid('Gambar Excel harus dimulai pada sel C di baris data.');
                }
                $rows[(int)$row+1]['images'][] = $this->image($p, $rels, $blips[0], 'xl/media/');
            }
        }
        ksort($rows);
        return $this->removeHeader($rows, $headers);
    }

    private function docx(): array
    {
        $part = 'word/document.xml';
        $doc = $this->xml($part); $rels = $this->relationships($part);
        if ($this->nodes($doc, '/w:document/w:body/*[not(self::w:tbl or self::w:p or self::w:sectPr)]')) { $this->invalid('Gunakan hanya satu tabel utama.'); }
        if ($this->nodes($doc, '//w:altChunk|//w:object|//w:pict|//w:ins|//w:del|//w:fldSimple|//w:fldChar|//w:hyperlink|//w:tbl//w:tbl|//w:gridSpan|//w:vMerge|//w:sdt|//*[local-name()="AlternateContent"]|//*[local-name()="oMath"]')) {
            $this->invalid('Gunakan tabel biasa tanpa merge, perubahan terlacak, field, objek, atau rumus Word asli.');
        }
        $tables = $this->nodes($doc, '/w:document/w:body/w:tbl');
        $paragraphs = $this->nodes($doc, '/w:document/w:body/w:p');
        $first = $paragraphs[0] ?? null;
        if ($first !== null && trim($this->text($first, './/w:t')) === TeacherQuestionImport::WORD) {
            if ($tables !== [] || $this->nodes($doc, '//w:pPr/w:numPr') || $this->nodes($first, './/w:drawing')) {
                $this->invalid('Naskah Word menggunakan paragraf dan nomor yang diketik. Hapus tabel dan penomoran otomatis.');
            }
            array_shift($paragraphs);
            $lines = [];
            foreach ($paragraphs as $index => $paragraph) {
                if ($index >= self::MAX_ROWS - 1) { $this->invalid('Terlalu banyak paragraf Word.'); }
                if (trim($this->paragraphText($paragraph)) === 'CONTOH — HAPUS BARIS INI DAN GANTI ISI SOAL SEBELUM UNGGAH') {
                    $this->invalid('Hapus baris penanda CONTOH dan ganti isi contoh dengan soal Anda sebelum mengunggah.');
                }
                $images = [];
                foreach ($this->nodes($paragraph, './/w:drawing') as $drawing) {
                    $blips = $this->nodes($drawing, './wp:inline//a:blip');
                    if (count($blips) !== 1 || $this->nodes($drawing, './wp:anchor')) {
                        $this->invalid('Gunakan gambar Word dengan posisi In Line with Text.');
                    }
                    $images[] = $this->image($part, $rels, $blips[0], 'word/media/');
                }
                $lines[$index + 2] = ['text' => $this->paragraphText($paragraph), 'images' => $images];
            }
            return (new TeacherQuestionImport())->word($lines);
        }
        if (count($tables) !== 1) { $this->invalid('Word harus berisi tepat satu tabel utama.'); }
        $outside = $this->nodes($doc, '/w:document/w:body/w:p//w:t|/w:document/w:body/w:p//w:drawing');
        foreach ($outside as $node) { if (trim($node->textContent) !== '' || $node->localName === 'drawing') { $this->invalid('Letakkan seluruh isi soal di dalam tabel.'); } }
        $rows = [];
        foreach ($this->nodes($tables[0], './w:tr') as $index=>$row) {
            if ($index >= self::MAX_ROWS) { $this->invalid('Terlalu banyak baris Word.'); }
            $cells = $this->nodes($row, './w:tc');
            if (count($cells) !== 3) { $this->invalid('Setiap baris tabel Word harus memiliki 3 kolom.'); }
            $texts = []; $images = [];
            foreach ($cells as $i=>$cell) {
                $paragraphs = [];
                foreach ($this->nodes($cell, './w:p') as $paragraph) {
                    $paragraphs[] = $this->paragraphText($paragraph);
                }
                $texts[] = implode("\n", $paragraphs);
                foreach ($this->nodes($cell, './/w:drawing') as $drawing) {
                    $blips = $this->nodes($drawing, './wp:inline//a:blip');
                    if ($i !== 2 || $index === 0 || count($blips) !== 1 || $this->nodes($drawing, './wp:anchor')) {
                        $this->invalid('Gunakan gambar In Line with Text hanya pada kolom value.');
                    }
                    $images[] = $this->image($part, $rels, $blips[0], 'word/media/');
                }
            }
            $rows[$index+1] = ['cells'=>$texts, 'images'=>$images];
        }
        return $this->removeHeader($rows, self::HEADERS);
    }

    private function paragraphText(DOMNode $paragraph): string
    {
        $text = '';
        foreach ($this->nodes($paragraph, './/w:t|.//w:tab|.//w:br|.//w:cr') as $node) {
            $text .= match ($node->localName) { 'tab' => "\t", 'br', 'cr' => "\n", default => $node->textContent };
        }
        return $text;
    }

    private function removeHeader(array $rows, array $headers): array
    {
        if (($rows[1]['cells'] ?? null) !== $headers || ($rows[1]['images'] ?? []) !== []) {
            $this->invalid('Header tidak sesuai template. Unduh ulang template untuk format yang dipilih.');
        }
        unset($rows[1]);
        return $rows;
    }

    public function read(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (! $file->isValid() || ! in_array($ext, ['xlsx','docx'], true) || $file->getSize() > 5*1024*1024) {
            $this->invalid('Gunakan file XLSX atau DOCX maksimal 5 MB.');
        }
        $this->entries = []; $this->imageBytes = 0; $this->imageCount = 0;
        $this->zip = new ZipArchive();
        if ($this->zip->open($file->getRealPath(), ZipArchive::RDONLY) !== true) { $this->invalid('File Office tidak dapat dibaca.'); }
        try {
            $this->inspect();
            if (! isset($this->entries['[Content_Types].xml'])) { $this->invalid('File bukan dokumen Office yang valid.'); }
            $ct = $this->bytes('[Content_Types].xml');
            if (stripos($ct, 'macroEnabled') !== false) { $this->invalid('Dokumen macro tidak didukung.'); }
            $rows = $ext === 'xlsx' ? $this->xlsx() : $this->docx();
        } finally { $this->zip->close(); }
        return $rows;
    }
}
