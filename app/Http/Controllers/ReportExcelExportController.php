<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Exams\{ResultPublicationAccess, ResultPublicationService, AnswerAnalysisReportService};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use LogicException;

final class ReportExcelExportController extends Controller
{
    public function __construct(private ResultPublicationAccess $access,
        private ResultPublicationService $results, private AnswerAnalysisReportService $analysis) {}

    private function scope(Request $request): array
    {
        $this->access->requireRole($request->user(), 'admin');
        return $request->validate([
            'period' => ['required', 'integer', 'min:1'],
            'package' => ['required', 'integer', 'min:1'],
            'version' => ['required', 'integer', 'min:1'],
        ]);
    }

    public function results(Request $request)
    {
        $s = $this->scope($request);
        try {
            $r = $this->results->report($request->user(), (int)$s['period'], (int)$s['package'], (int)$s['version']);
        } catch (ValidationException|LogicException $e) {
            abort(409, 'Laporan belum tersedia.');
        }
        $rows = [];
        foreach ($r['rows'] as $i => $row) {
            $rows[] = [$i+1, $row['name'], (float)$row['score']];
        }
        return $this->download('Laporan Nilai', $s, [
            ['Revisi publikasi', (int)$r['revision']],
            ['Dipublikasikan (UTC)', (string)$r['published_at']],
            ['Jumlah peserta', count($rows)],
        ], ['No.', 'Nama peserta', 'Nilai'], $rows, ['C'=>'0.00'], 'laporan-nilai');
    }

    public function analysis(Request $request)
    {
        $s = $this->scope($request);
        try {
            $r = $this->analysis->report($request->user(), (int)$s['period'], (int)$s['package'], (int)$s['version']);
        } catch (ValidationException|LogicException $e) {
            abort(409, 'Analisis belum tersedia.');
        }
        abort_unless($r['ready'], 409, 'Analisis belum tersedia.');
        $rows = [];
        foreach ($r['rows'] as $row) {
            $rows[] = [$row['item'], $row['full'], $row['partial'], $row['zero'], $row['blank'],
                (float)$row['mean_percent']/100, (float)$row['difficulty_percent']/100,
                (float)$row['sd'], $row['correlation'] === null ? null : (float)$row['correlation'], $row['note']];
        }
        return $this->download('Analisis Jawaban', $s, [
            ['Jumlah peserta', $r['participants']], ['Jumlah butir', count($rows)],
            ['Keterangan', 'Analisis saat permintaan; ID butir bukan urutan soal.'],
            ['Daya pembeda', 'Sel kosong berarti belum dapat dihitung.'],
        ], ['ID Butir','Penuh','Sebagian','Nol','Kosong','Capaian rata-rata','Kesulitan','Standar deviasi','Daya pembeda','Keterangan'],
            $rows, ['F'=>'0.00%','G'=>'0.00%','H'=>'0.0000','I'=>'0.0000'], 'analisis-jawaban');
    }

    private function put(Worksheet $sheet, int $line, array $values): void
    {
        foreach ($values as $i => $value) {
            if ($value === null) continue;
            $cell = chr(65+$i).$line;
            $sheet->setCellValueExplicit($cell, $value,
                is_int($value) || is_float($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
        }
    }

    private function download(string $title, array $scope, array $meta, array $headers, array $rows, array $formats, string $prefix)
    {
        $book = new Spreadsheet();
        try {
            $sheet = $book->getActiveSheet();
            $sheet->setTitle($title);
            $line = 1;
            foreach (array_merge([[$title], ['ID Periode', (int)$scope['period']],
                ['ID Paket', (int)$scope['package']], ['ID Versi', (int)$scope['version']],
                ['Diekspor (UTC)', now('UTC')->format('Y-m-d H:i:s')]], $meta) as $row) {
                $this->put($sheet, $line++, $row);
            }
            $head = $line+1;
            $this->put($sheet, $head, $headers);
            $line = $head+1;
            foreach ($rows as $row) $this->put($sheet, $line++, $row);
            $last = chr(64+count($headers));
            $sheet->getStyle("A{$head}:{$last}{$head}")->getFont()->setBold(true);
            $sheet->freezePane('A'.($head+1));
            if ($rows) {
                $sheet->setAutoFilter("A{$head}:{$last}".($line-1));
                foreach ($formats as $col => $format) {
                    $sheet->getStyle($col.($head+1).':'.$col.($line-1))->getNumberFormat()->setFormatCode($format);
                }
            }
            for ($i=0; $i<count($headers); $i++) $sheet->getColumnDimension(chr(65+$i))->setWidth($i===1 ? 48 : 22);
            if ($last === 'J') $sheet->getColumnDimension('J')->setWidth(48);
            $filename = $prefix.'-v'.(int)$scope['version'].'.xlsx';
            // Generate before sending headers; temporary file outside public web root.
            $path = tempnam(storage_path('app'), 'report-');
            if ($path === false) throw new \RuntimeException('Cannot allocate report file.');
            try {
                (new Xlsx($book))->save($path);
                return response()->download($path, $filename, [
                    'Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff',
                ])->deleteFileAfterSend(true);
            } catch (\Throwable $e) {
                if (is_file($path)) unlink($path);
                throw $e;
            }
        } finally {
            $book->disconnectWorksheets();
        }
    }
}