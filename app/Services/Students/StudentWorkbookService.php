<?php

namespace App\Services\Students;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Throwable;
use ZipArchive;

class StudentWorkbookService
{
    public const MAX_ROWS = 50;

    public const HEADERS = [
        'nisn',
        'nama',
        'jenis_kelamin',
        'kelas',
    ];

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages([
            'file' => $message,
        ]);
    }

    private function inspectArchive(string $path): void
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            $this->invalid('File bukan workbook XLSX yang valid.');
        }

        try {
            if ($zip->numFiles > 500) {
                $this->invalid('Struktur workbook terlalu kompleks.');
            }

            $total = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);

                if ($entry === false) {
                    $this->invalid('Workbook tidak dapat diperiksa.');
                }

                $total += (int) $entry['size'];

                if ($total > 16 * 1024 * 1024) {
                    $this->invalid('Ukuran workbook setelah ekstraksi terlalu besar.');
                }

                $name = strtolower($entry['name']);

                if (
                    str_contains($name, 'vbaproject.bin')
                    || str_starts_with($name, 'xl/externallinks/')
                    || str_starts_with($name, 'xl/embeddings/')
                    || str_starts_with($name, 'xl/drawings/')
                ) {
                    $this->invalid(
                        'Workbook tidak boleh mengandung macro, '
                        . 'external link, gambar, atau embedded object.'
                    );
                }
            }
        } finally {
            $zip->close();
        }
    }

    public function read(string $path): array
    {
        $this->inspectArchive($path);

        $reader = new XlsxReader();

        $reader->setReadDataOnly(true);

        try {
            $info = $reader->listWorksheetInfo($path);

            if (
                count($info) !== 1
                || $info[0]['totalRows'] > self::MAX_ROWS + 1
                || $info[0]['totalColumns'] > 4
            ) {
                $this->invalid(
                    'Gunakan satu worksheet, empat kolom, '
                    . 'dan maksimal 50 baris siswa.'
                );
            }

            $workbook = $reader->load($path);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->invalid(
                'Workbook tidak dapat dibaca. Gunakan template yang tersedia.'
            );
        }

        try {
            $sheet = $workbook->getSheet(0);

            foreach (self::HEADERS as $index => $header) {
                $cell = $sheet->getCell(
                    [$index + 1, 1]
                );

                if (
                    $cell->getDataType() === DataType::TYPE_FORMULA
                    || $cell->getValue() !== $header
                ) {
                    $this->invalid(
                        'Header Excel tidak sesuai dengan template.'
                    );
                }
            }

            $rows = [];

            for (
                $row = 2;
                $row <= $info[0]['totalRows'];
                $row++
            ) {
                $values = [];
                $errors = [];

                for ($column = 1; $column <= 4; $column++) {
                    $cell = $sheet->getCell([$column, $row]);
                    $value = $cell->getValue();

                    if (
                        $cell->getDataType() === DataType::TYPE_FORMULA
                    ) {
                        $errors[] = 'Formula Excel tidak diperbolehkan.';
                        $values[] = '';

                        continue;
                    }

                    if ($value !== null && !is_string($value)) {
                        $errors[] = $column === 1
                            ? 'Sel harus berupa teks, terutama NISN. '
                            . 'Pastikan NISN terdiri dari 10 digit.'
                            : 'Sel harus berupa teks.';

                        $values[] = is_int($value) || is_float($value)
                            ? (string) $value
                            : '';

                        continue;
                    }

                    $text = trim($value ?? '');

                    if (mb_strlen($text) > 300) {
                        $errors[] = 'Isi sel terlalu panjang.';

                        $text = mb_substr($text, 0, 300);
                    }

                    $values[] = $text;
                }

                if (
                    $errors === []
                    && count(array_filter(
                        $values,
                        fn($value) => $value !== ''
                    )) === 0
                ) {
                    continue;
                }

                $rows[] = [
                    'row' => $row,
                    'nisn' => $values[0],
                    'name' => $values[1],
                    'gender' => strtoupper($values[2]),
                    'class_name' => strtoupper($values[3]),
                    'errors' => array_values(array_unique($errors)),
                ];
            }

            if ($rows === []) {
                $this->invalid('File tidak memiliki data siswa.');
            }

            return $rows;
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    public function template(): string
    {
        return $this->workbook(
            self::HEADERS,
            [],
            'Import Siswa'
        );
    }

    public function credentials(
        #[\SensitiveParameter] array $rows
    ): string {
        return $this->workbook(
            ['nisn', 'nama', 'kelas', 'password'],
            $rows,
            'Kredensial Awal'
        );
    }

    private function workbook(
        array $headers,
        #[\SensitiveParameter] array $rows,
        string $title
    ): string {
        $workbook = new Spreadsheet();
        $sheet = $workbook->getActiveSheet();

        $sheet->setTitle($title);

        foreach ($headers as $index => $header) {
            $sheet->setCellValueExplicit(
                [$index + 1, 1],
                $header,
                DataType::TYPE_STRING
            );
        }

        foreach ($rows as $index => $row) {
            foreach (array_values($row) as $column => $value) {
                $sheet->setCellValueExplicit(
                    [$column + 1, $index + 2],
                    (string) $value,
                    DataType::TYPE_STRING
                );
            }
        }

        $sheet->getStyle('A1:D1')
            ->getFont()
            ->setBold(true);

        $sheet->getStyle('A2:A51')
            ->getNumberFormat()
            ->setFormatCode(NumberFormat::FORMAT_TEXT);

        $sheet->getColumnDimension('A')->setWidth(18);
        $sheet->getColumnDimension('B')->setWidth(36);
        $sheet->getColumnDimension('C')->setWidth(20);
        $sheet->getColumnDimension('D')->setWidth(26);

        $sheet->freezePane('A2');

        ob_start();

        try {
            (new XlsxWriter($workbook))
                ->save('php://output');

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
            $workbook->disconnectWorksheets();
        }
    }
}