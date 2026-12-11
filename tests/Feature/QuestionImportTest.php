<?php

namespace Tests\Feature;

use App\Models\QuestionMedia;
use App\Models\QuestionVersion;
use App\Models\School;
use App\Models\User;
use App\Services\Academic\AcademicCalendarService;
use App\Services\Academic\MasterCatalogService;
use App\Services\Questions\QuestionCreditService;
use App\Services\Questions\QuestionImportCompiler;
use App\Services\Questions\QuestionImportDocument;
use App\Services\Questions\QuestionImportTemplate;
use App\Services\Teachers\TeacherAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use ZipArchive;

class QuestionImportTest extends TestCase
{
    use RefreshDatabase;
    private School $school;
    private User $admin;
    private User $teacher;
    private int $subjectId;
    private QuestionImportTemplate $templates;
    private string $sessionId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('question_media');
        $this->school = School::factory()->create();
        $this->admin = User::factory()->for($this->school)->admin()->create();
        $this->teacher = User::factory()->for($this->school)->teacher()->create();
        config(['cbt.school_code' => $this->school->code]);
        $this->sessionId = Str::random(40);
        $this->withCookie(config('session.cookie'), $this->sessionId);
        $this->templates = app(QuestionImportTemplate::class);
        $calendar = app(AcademicCalendarService::class);
        $catalog = app(MasterCatalogService::class);
        $year = $calendar->saveYear($this->school, ['starts_on' => '2026-07-01', 'ends_on' => '2027-06-30']);
        $semester = $calendar->saveSemester($this->school, $year->id, ['number' => 1, 'starts_on' => '2026-07-01', 'ends_on' => '2026-12-31']);
        $calendar->activateYear($this->school, $year->id);
        $calendar->activateSemester($this->school, $year->id, $semester->id);
        $subject = $catalog->saveSubject($this->school, ['code' => 'MTK', 'name' => 'Matematika', 'is_active' => true]);
        $this->subjectId = $subject->id;
        $class = $catalog->saveSchoolClass($this->school, ['academic_year_id' => $year->id, 'grade' => 10, 'name' => 'A', 'is_active' => true]);
        app(TeacherAssignmentService::class)->create($this->school, $this->teacher->id, [
            'subject_id' => $subject->id,
            'semester_id' => $semester->id,
            'school_class_id' => $class->id
        ]);
        $this->actingAs($this->admin);
    }

    private function routeFor(string $action, string $prefix = 'admin', array $params = []): string
    {
        return route($prefix . '.questions.import.' . $action, $params);
    }

    private function sample(): array
    {
        return $this->templates->sample();
    }

    private function single(): array
    {
        return array_values(array_filter($this->sample(), fn($r) => in_array($r[0], ['question', 'Q001'], true)));
    }

    private function file(array $rows, string $format = 'xlsx'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('questions.' . $format, $this->templates->{$format}($rows));
    }

    private function preview(?UploadedFile $file = null, string $prefix = 'admin', ?int $subjectId = null): TestResponse
    {
        return $this->post($this->routeFor('preview', $prefix), ['subject_id' => $subjectId ?? $this->subjectId, 'file' => $file ?? $this->file($this->single())]);
    }

    private function token(?UploadedFile $file = null, string $prefix = 'admin'): string
    {
        $response = $this->preview($file, $prefix)->assertOk()->assertViewHas('valid', true);
        $token = $response->viewData('token');
        $this->assertIsString($token);
        return $token;
    }

    private function commit(string $token, string $prefix = 'admin'): TestResponse
    {
        return $this->post($this->routeFor('commit', $prefix), ['token' => $token]);
    }

    private function emptyBank(): void
    {
        $this->assertDatabaseCount('questions', 0);
        $this->assertDatabaseCount('question_versions', 0);
        $this->assertDatabaseCount('question_options', 0);
        $this->assertDatabaseCount('question_imports', 0);
        $this->assertDatabaseCount('question_import_items', 0);
        $this->assertDatabaseCount('question_media', 0);
        $this->assertDatabaseCount('question_stimuli', 0);
        $this->assertSame([], Storage::disk('question_media')->allFiles());
    }

    private function versions(): array
    {
        return QuestionVersion::query()->with('question')->get()->keyBy(fn($v) => $v->question->type->value)->all();
    }

    private function zipModify(string $bytes, callable $edit): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cbt_zip_test_');
        try {
            file_put_contents($path, $bytes);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($path) === true);
            try {
                $edit($zip);
            } finally {
                $zip->close();
            }
            return file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    private function wordImage(array $rows, ?string $raw = null, bool $teacherFormat = false): UploadedFile
    {
        if ($raw === null) {
            $image = UploadedFile::fake()
                ->image('picture.png', 40, 30);

            $raw = file_get_contents(
                $image->getRealPath()
            );
        }
        $bytes = $teacherFormat ? $this->templates->teacherDocx($rows) : $this->templates->docx($rows);
        $bytes = $this->zipModify($bytes, function (ZipArchive $zip) use ($raw, $teacherFormat) {
            $doc = $zip->getFromName('word/document.xml');
            $drawing = '<w:drawing xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><wp:inline><wp:extent cx="381000" cy="285750"/><wp:docPr id="1" name="Picture 1"/><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="0" name="picture.png"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="rIdImage"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="381000" cy="285750"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing>';
            $needle = '<w:t xml:space="preserve">'.($teacherFormat ? '1. ' : '').'Jika 2x = 10, nilai x adalah...</w:t>';
            $this->assertStringContainsString($needle, $doc);
            $zip->addFromString('word/document.xml', str_replace($needle, $needle . $drawing, $doc));
            $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdImage" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/picture.png"/></Relationships>');
            $zip->addFromString('word/media/picture.png', $raw);
            $ct = $zip->getFromName('[Content_Types].xml');
            $zip->addFromString('[Content_Types].xml', str_replace('</Types>', '<Default Extension="png" ContentType="image/png"/></Types>', $ct));
        });
        return UploadedFile::fake()->createWithContent('questions.docx', $bytes);
    }

    private function excelWithImage(bool $teacherFormat = false, string $coordinate = 'C4'): UploadedFile
    {
        $workbook = new Spreadsheet();
        if ($teacherFormat) {
            $template = tempnam(sys_get_temp_dir(), 'cbt_teacher_xlsx_');
            $this->assertIsString($template);
            try {
                file_put_contents($template, $this->templates->teacherXlsx(array_slice($this->templates->teacherExamples(), 0, 2)));
                $workbook = (new XlsxReader())->load($template);
            } finally {
                @unlink($template);
            }
        }
        $sheet = $workbook->getActiveSheet();
        if (! $teacherFormat) {
            foreach ($this->single() as $i => $row) {
                foreach ($row as $j => $value) {
                    $sheet->setCellValueExplicit([$j + 1, $i + 1], $value, DataType::TYPE_STRING);
                }
            }
        }
        $temp = tempnam(sys_get_temp_dir(), 'cbt_pic_');
        $path = $temp . '.png';
        if (!rename($temp, $path)) {
            @unlink($temp);
            throw new \RuntimeException('Cannot create test image.');
        }
        try {
            $image = UploadedFile::fake()
                ->image('picture.png', 40, 30);

            file_put_contents(
                $path,
                file_get_contents($image->getRealPath())
            );
            $drawing = new Drawing();
            $drawing->setPath($path);
            $drawing->setCoordinates($coordinate);
            $drawing->setWorksheet($sheet);
            ob_start();
            try {
                (new Xlsx($workbook))->save('php://output');
                $bytes = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
            return UploadedFile::fake()->createWithContent('questions.xlsx', $bytes);
        } finally {
            $workbook->disconnectWorksheets();
            @unlink($path);
        }
    }

    // 01
    public function test_both_portals_and_templates_are_available(): void
    {
        foreach ([[$this->admin, 'admin'], [$this->teacher, 'teacher']] as [$actor, $prefix]) {
            $this->actingAs($actor)->get($this->routeFor('index', $prefix))->assertOk()->assertSee('Import Bank Soal');
            foreach (['xlsx', 'docx'] as $format) {
                $response = $this->get($this->routeFor('template', $prefix, ['format' => $format]))->assertOk();
                $this->assertStringStartsWith('PK', $response->getContent());
                $this->assertStringContainsString('template-bank-soal.' . $format, $response->headers->get('Content-Disposition'));
            }
        }
    }

    public function test_teacher_excel_download_is_empty_and_has_native_validation(): void
    {
        $download = $this->get($this->routeFor('template', 'admin', ['format' => 'xlsx']))->assertOk();
        $bytes = $this->zipModify($download->getContent(), function (ZipArchive $zip) {
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('sqref="B2:B1000"', $sheet);
            $this->assertStringContainsString('sqref="N2:N1000"', $sheet);
            $this->assertStringContainsString('sqref="O2:O1000"', $sheet);
            $this->assertStringContainsString('conditionalFormatting', $sheet);
            $this->assertStringContainsString('autoFilter', $sheet);
        });
        $this->preview(UploadedFile::fake()->createWithContent('empty.xlsx', $bytes))
            ->assertSessionHasErrors(['file' => 'Dokumen tidak memiliki soal.']);
        $word = $this->get($this->routeFor('template', 'admin', ['format' => 'docx']))->assertOk();
        $this->preview(UploadedFile::fake()->createWithContent('example.docx', $word->getContent()))
            ->assertSessionHasErrors('file');
        $this->emptyBank();
    }

    public function test_teacher_templates_match_legacy_canonical_payloads_and_commit_as_teacher(): void
    {
        $reader = app(QuestionImportDocument::class);
        $compiler = app(QuestionImportCompiler::class);
        $canonical = function (UploadedFile $file) use ($reader, $compiler) {
            $compiled = [];
            foreach ($compiler->group($reader->read($file)) as $key => $group) {
                $record = $compiler->compile($key, $group);
                unset($record['key']);
                $compiled[] = $record;
            }
            return $compiled;
        };
        $existing = $this->token($this->file($this->single()));
        $this->commit($existing)->assertSessionHasNoErrors();
        $stored = QuestionVersion::query()->sole();
        $expected = $canonical($this->file($this->sample()));
        $formats = [
            'xlsx' => $this->templates->teacherXlsx($this->templates->teacherExamples(), $this->templates->teacherDetails()),
            'docx' => $this->templates->teacherDocx($this->templates->wordExamples()),
        ];
        $this->actingAs($this->teacher);
        foreach ($formats as $format => $bytes) {
            $file = UploadedFile::fake()->createWithContent('teacher.'.$format, $bytes);
            $this->assertSame($expected, $canonical($file));
            $count = QuestionVersion::count();
            $token = $this->token($file, 'teacher');
            $this->assertDatabaseCount('question_versions', $count);
            $this->commit($token, 'teacher')->assertSessionHasNoErrors();
            $this->assertDatabaseCount('question_versions', $count + 6);
        }
        $this->assertSame($stored->getAttributes(), $stored->fresh()->getAttributes());
    }

    public function test_teacher_excel_reports_duplicate_or_orphan_number_and_invalid_key(): void
    {
        $rows = $this->templates->teacherExamples();
        $duplicate = $rows[1];
        $duplicate[0] = '1';
        $badKey = $rows[0];
        $badKey[13] = 'D';
        foreach ([
            [[$rows[0], [], $duplicate], [], 'Bank Soal, baris 4, soal 1'],
            [[$rows[0]], [['9', 'Rubrik', '20 | Isi']], 'Rincian, baris 2, soal 9'],
            [[$badKey], [], 'Bank Soal, baris 2, soal 1'],
        ] as [$main, $details, $location]) {
            $file = UploadedFile::fake()->createWithContent('teacher.xlsx', $this->templates->teacherXlsx($main, $details));
            $this->preview($file)->assertSessionHasErrors('file');
            $this->assertStringContainsString($location, session('errors')->first('file'));
        }
        $this->emptyBank();
    }

    public function test_teacher_word_inline_image_is_validated_and_saved_privately(): void
    {
        $lines = array_slice($this->templates->wordExamples(), 0, 7);
        $this->preview($this->wordImage($lines, 'bukan gambar', true))
            ->assertOk()->assertViewHas('valid', false);
        $this->emptyBank();
        $this->commit($this->token($this->wordImage($lines, null, true)))->assertSessionHasNoErrors();
        $media = QuestionMedia::query()->sole();
        Storage::disk('question_media')->assertExists($media->path);
        $this->assertFileDoesNotExist(public_path($media->path));
        $url = route('admin.questions.media.show', ['question' => $media->origin_question_id, 'media' => $media->id]);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $outsider = User::factory()->for(School::factory()->create())->admin()->create();
        config(['cbt.school_code' => $outsider->school->code]);
        $this->actingAs($outsider)->get($url)->assertNotFound();
    }

    public function test_teacher_excel_image_follows_its_question_row_and_rejects_other_columns(): void
    {
        $this->preview($this->excelWithImage(true, 'D3'))->assertSessionHasErrors('file');
        $this->emptyBank();
        $file = $this->excelWithImage(true, 'C3');
        $this->commit($this->token($file))->assertSessionHasNoErrors();
        $media = QuestionMedia::query()->sole();
        $versions = $this->versions();
        $this->assertSame($versions['multiple_choice']->question_id, $media->origin_question_id);
        $this->assertStringNotContainsString('::image', $versions['single_choice']->rich_content['prompt']['source']);
        Storage::disk('question_media')->assertExists($media->path);
    }

    // 02
    public function test_excel_preview_all_six_types_without_writing_database(): void
    {
        $response = $this->preview($this->file($this->sample()))->assertOk()->assertViewHas('valid', true)->assertViewHas('validCount', 6);
        $this->assertIsString($response->viewData('token'));
        $this->emptyBank();
    }

    // 03
    public function test_excel_commit_preserves_all_six_scoring_contracts(): void
    {
        $this->commit($this->token($this->file($this->sample())))->assertRedirect($this->routeFor('index'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('questions', 6);
        $this->assertDatabaseCount('question_versions', 6);
        $this->assertDatabaseCount('question_imports', 1);
        $this->assertDatabaseCount('question_import_items', 6);
        $v = $this->versions();
        $credit = app(QuestionCreditService::class);
        foreach ($v as $version) {
            $this->assertTrue($version->isDraft());
            $this->assertNotNull($version->rich_content);
        }
        $this->assertSame(1.0, $credit->credit($v['single_choice'], ['item_01']));
        $this->assertSame(1.0, $credit->credit($v['multiple_choice'], ['item_01', 'item_02']));
        foreach (['categorical', 'matching'] as $type) {
            $this->assertSame(1.0, $credit->credit($v[$type], ['item_01' => 'target_01', 'item_02' => 'target_02']));
        }
        $this->assertSame(0.5, $credit->credit($v['short_answer'], 'hati-hati'));
        $this->assertNull($credit->credit($v['essay'], 'Jawaban peserta'));
        $this->assertSame(0.8, $credit->gradeEssay($v['essay'], ['criterion_01' => 20, 'criterion_02' => 20]));
    }

    // 04
    public function test_word_template_roundtrip_all_six_types(): void
    {
        $this->commit($this->token($this->file($this->sample(), 'docx')))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('questions', 6);
        $this->assertDatabaseHas('question_imports', ['format' => 'docx', 'question_count' => 6]);
    }

    // 05
    public function test_invalid_header_and_non_office_file_are_rejected(): void
    {
        $rows = $this->single();
        $rows[0][0] = 'wrong';
        $this->preview($this->file($rows))->assertRedirect($this->routeFor('index'))->assertSessionHasErrors('file');
        $this->preview(UploadedFile::fake()->createWithContent('bad.docx', 'not a zip'))->assertSessionHasErrors('file');
        $this->emptyBank();
    }

    // 06
    public function test_formula_and_numeric_excel_cells_are_rejected(): void
    {
        foreach (['formula', 'numeric'] as $mode) {
            $book = new Spreadsheet();
            $sheet = $book->getActiveSheet();
            foreach ($this->single() as $i => $row) {
                foreach ($row as $j => $v) {
                    $sheet->setCellValueExplicit([$j + 1, $i + 1], $v, DataType::TYPE_STRING);
                }
            }
            $sheet->setCellValueExplicit('C5', $mode === 'formula' ? '=1+1' : 5, $mode === 'formula' ? DataType::TYPE_FORMULA : DataType::TYPE_NUMERIC);
            ob_start();
            try {
                $writer = new Xlsx($book);
                $writer->setPreCalculateFormulas(false);
                $writer->save('php://output');
                $bytes = (string) ob_get_contents();
            } finally {
                ob_end_clean();
                $book->disconnectWorksheets();
            }
            $this->preview(UploadedFile::fake()->createWithContent('bad.xlsx', $bytes))->assertSessionHasErrors('file');
        }
        $this->emptyBank();
    }

    // 07
    public function test_external_relationship_and_xml_doctype_are_rejected(): void
    {
        $bytes = $this->templates->docx($this->single());
        $external = $this->zipModify($bytes, fn($zip) => $zip->addFromString('word/_rels/document.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="r1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="https://example.invalid/test.png" TargetMode="External"/></Relationships>'));
        $this->preview(UploadedFile::fake()->createWithContent('external.docx', $external))->assertSessionHasErrors('file');
        $doctype = $this->zipModify($bytes, function ($zip) {
            $doc = $zip->getFromName('word/document.xml');
            $zip->addFromString('word/document.xml', str_replace('?><w:document', '?><!DOCTYPE w:document [<!ENTITY probe "test">]><w:document', $doc));
        });
        $this->preview(UploadedFile::fake()->createWithContent('doctype.docx', $doctype))->assertSessionHasErrors('file');
    }

    // 08
    public function test_archive_entry_size_and_unsafe_paths_are_rejected(): void
    {
        $bytes = $this->templates->docx($this->single());
        foreach (['../bad.xml' => 'a', 'word/large.xml' => str_repeat('A', 4 * 1024 * 1024 + 1)] as $name => $value) {
            $modified = $this->zipModify($bytes, fn($zip) => $zip->addFromString($name, $value));
            $this->preview(UploadedFile::fake()->createWithContent('unsafe.docx', $modified))->assertSessionHasErrors('file');
        }
    }

    // 09
    public function test_invalid_question_prevents_token_for_entire_file(): void
    {
        $rows = $this->sample();
        $rows[] = ['Q006', 'criterion', '0 | Invalid'];
        $response = $this->preview($this->file($rows))->assertOk()->assertViewHas('valid', false)->assertViewHas('token', null)->assertViewHas('validCount', 5);
        $this->assertNotEmpty($response->viewData('rows')[5]['errors']);
        $this->emptyBank();
    }

    // 10
    public function test_wrong_question_type_protected_fields_and_duplicate_metadata_are_rejected(): void
    {
        foreach ([['Q001', 'school_id', '999'], ['Q001', 'type', 'essay'], ['Q001', 'title', 'Duplicate title']] as $extra) {
            $this->preview($this->file([...$this->single(), $extra]))->assertOk()->assertViewHas('valid', false)->assertViewHas('token', null);
        }
    }

    // 11
    public function test_invalid_choice_count_and_duplicate_answers_use_existing_validation(): void
    {
        $rows = $this->single();
        $rows[5][1] = 'correct';
        $this->preview($this->file($rows))->assertOk()->assertViewHas('valid', false);
        $rows = $this->single();
        $rows[5][2] = '5';
        $this->preview($this->file($rows))->assertOk()->assertViewHas('valid', false);
    }

    // 12
    public function test_invalid_mapped_target_and_short_answer_without_full_credit_are_rejected(): void
    {
        $rows = $this->sample();
        foreach ($rows as &$row) {
            if ($row[0] === 'Q003' && $row[1] === 'item') {
                $row[2] = '9 | Invalid target';
            }
            if ($row[0] === 'Q005' && $row[1] === 'answer') {
                $row[2] = '50 | ' . substr($row[2], strpos($row[2], '|') + 1);
            }
        }
        unset($row);
        $this->preview($this->file($rows))->assertOk()->assertViewHas('valid', false)->assertViewHas('validCount', 4);
    }

    // 13
    public function test_import_question_limit_and_noncontiguous_blocks_are_rejected(): void
    {
        $rows = [['question', 'field', 'value']];
        for ($i = 1; $i <= 26; $i++) {
            $rows[] = ['Q' . $i, 'type', 'essay'];
        }
        $this->preview($this->file($rows))->assertSessionHasErrors('file');
        $this->preview($this->file([...$this->single(), ['Q002', 'type', 'essay'], ['Q001', 'competency', 'Late']]))->assertSessionHasErrors('file');
    }

    // 14
    public function test_rich_text_and_shared_stimulus_import_preserve_markup(): void
    {
        $rows = $this->single();
        $rows[3][2] = "**Perhatikan** tabel.\n| A | B |\n| 1 | 2 |\n::math x^2";
        $rows[] = ['Q001', 'stimulus_key', 'S01'];
        $rows[] = ['Q001', 'stimulus_title', 'Bacaan'];
        $rows[] = ['Q001', 'stimulus', 'Baca **materi** ini.'];
        foreach (array_slice($this->single(), 1) as $r) {
            $r[0] = 'Q002';
            $rows[] = $r;
        }
        $rows[] = ['Q002', 'stimulus_key', 'S01'];
        $this->commit($this->token($this->file($rows)))->assertSessionHasNoErrors();
        $versions = QuestionVersion::query()->orderBy('id')->get();
        $this->assertNotNull($versions[0]->stimulus_id);
        $this->assertEquals($versions[0]->stimulus_id, $versions[1]->stimulus_id);
        $this->assertStringContainsString('**Perhatikan**', $versions[0]->rich_content['prompt']['source']);
        $this->assertStringNotContainsString('**', $versions[0]->prompt);
        $this->assertDatabaseCount('question_stimuli', 1);
    }

    // 15
    public function test_undefined_stimulus_and_direct_image_ids_are_rejected(): void
    {
        $this->preview($this->file([...$this->single(), ['Q001', 'stimulus_key', 'UNKNOWN']]))->assertOk()->assertViewHas('valid', false);
        $rows = $this->single();
        $rows[3][2] = '::image 123 Gambar orang lain';
        $this->preview($this->file($rows))->assertOk()->assertViewHas('valid', false);
        $this->emptyBank();
    }

    // 16
    public function test_word_embedded_image_is_validated_and_committed_privately(): void
    {
        $token = $this->token($this->wordImage($this->single()));
        $this->emptyBank();
        $this->commit($token)->assertSessionHasNoErrors();
        $media = QuestionMedia::query()->firstOrFail();
        Storage::disk('question_media')->assertExists($media->path);
        $v = QuestionVersion::query()->firstOrFail();
        $this->assertStringContainsString('::image ' . $media->id . ' ', $v->rich_content['prompt']['source']);
        $this->get(route('admin.questions.media.show', ['question' => $v->question_id, 'media' => $media->id]))->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    // 17
    public function test_excel_anchored_image_is_imported_and_invalid_image_is_rejected(): void
    {
        $this->preview($this->wordImage($this->single(), 'not an image'))->assertOk()->assertViewHas('valid', false);
        $this->emptyBank();
        $this->commit($this->token($this->excelWithImage()))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('question_media', 1);
        Storage::disk('question_media')->assertExists(QuestionMedia::query()->firstOrFail()->path);
    }

    // 18
    public function test_token_expiration_blocks_commit(): void
    {
        $token = $this->token();
        $this->travel(16)->minutes();
        try {
            $this->commit($token)->assertSessionHasErrors('token');
            $this->emptyBank();
        } finally {
            $this->travelBack();
        }
    }

    // 19
    public function test_token_replay_is_rejected_even_with_stale_cache(): void
    {
        $token = $this->token();
        $key = 'cbt:question-import:' . $token;
        $encrypted = Cache::get($key);
        $this->commit($token)->assertSessionHasNoErrors();
        Cache::put($key, $encrypted, now()->addMinutes(15));
        $this->commit($token)->assertSessionHasErrors('token');
        $this->assertDatabaseCount('questions', 1);
        $this->assertDatabaseCount('question_imports', 1);
    }

    // 20
    public function test_token_is_bound_to_actor_and_browser_session(): void
    {
        $token = $this->token();
        $other = User::factory()->for($this->school)->admin()->create();
        $this->actingAs($other);
        $this->commit($token)->assertForbidden();
        $this->actingAs($this->admin);
        $this->withCookie(config('session.cookie'), Str::random(40));
        $this->commit($token)->assertForbidden();
        $this->emptyBank();
    }

    // 21
    public function test_teacher_can_import_only_assigned_subject_and_own_history(): void
    {
        $this->commit($this->token())->assertSessionHasNoErrors();
        $unassigned = app(MasterCatalogService::class)->saveSubject($this->school, ['code' => 'INF', 'name' => 'Informatika', 'is_active' => true]);
        $this->actingAs($this->teacher);
        $this->preview(prefix: 'teacher', subjectId: $unassigned->id)->assertSessionHasErrors('subject_id');
        $this->commit($this->token(prefix: 'teacher'), 'teacher')->assertSessionHasNoErrors();
        $this->get($this->routeFor('index', 'teacher'))->assertOk()->assertViewHas('history', fn($h) => $h->total() === 1);
        $this->assertDatabaseHas('questions', ['created_by' => $this->teacher->id, 'subject_id' => $this->subjectId]);
        $this->actingAs($this->admin)->get($this->routeFor('index'))->assertViewHas('history', fn($h) => $h->total() === 2);
    }

    // 22
    public function test_teacher_assignment_revocation_and_inactive_subject_block_commit(): void
    {
        $this->actingAs($this->teacher);
        $token = $this->token(prefix: 'teacher');
        $assignment = $this->teacher->teachingAssignments()->firstOrFail();
        app(TeacherAssignmentService::class)->setStatus($this->school, $this->teacher->id, $assignment->id, false);
        $this->commit($token, 'teacher')->assertSessionHasErrors('subject_id');
        $this->actingAs($this->admin);
        $token = $this->token();
        DB::table('subjects')->where('id', $this->subjectId)->update(['is_active' => false]);
        $this->commit($token)->assertSessionHasErrors('subject_id');
        $this->emptyBank();
    }

    // 23
    public function test_cross_school_subject_and_student_routes_are_blocked(): void
    {
        $other = School::factory()->create();
        $subject = app(MasterCatalogService::class)->saveSubject($other, ['code' => 'MTK', 'name' => 'Foreign', 'is_active' => true]);
        $this->preview(subjectId: $subject->id)->assertSessionHasErrors('subject_id');
        $student = User::factory()->for($this->school)->student()->create();
        $this->actingAs($student);
        foreach (['admin', 'teacher'] as $prefix) {
            $this->get($this->routeFor('index', $prefix))->assertForbidden();
            $this->get($this->routeFor('template', $prefix, ['format' => 'xlsx']))->assertForbidden();
            $this->preview(prefix: $prefix)->assertForbidden();
            $this->commit((string) Str::uuid(), $prefix)->assertForbidden();
        }
        $this->emptyBank();
    }

    // 24
    public function test_commit_failure_rolls_back_rows_and_uploaded_media(): void
    {
        $token = $this->token($this->wordImage($this->sample()));
        $key = 'cbt:question-import:' . $token;
        // Test-only corruption of trusted preview to force a failure after question 1 and its media are written.
        $payload = json_decode(Crypt::decryptString(Cache::get($key)), true, 512, JSON_THROW_ON_ERROR);
        $payload['records'][1]['payload']['items'] = [];
        Cache::put($key, Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)), now()->addMinutes(15));
        $this->commit($token)->assertSessionHasErrors('items');
        $this->emptyBank();
    }

    // 25
    public function test_commit_rejects_client_rows_and_preview_does_not_render_html(): void
    {
        $rows = $this->single();
        $rows[3][2] = '<script>alert(1)</script>';
        $response = $this->preview($this->file($rows))->assertOk()->assertViewHas('valid', true)->assertDontSee('<script>alert(1)</script>', false);
        $token = $response->viewData('token');
        $this->post($this->routeFor('commit'), ['token' => $token, 'records' => [], 'subject_id' => $this->subjectId])->assertSessionHasErrors(['records', 'subject_id']);
        $this->emptyBank();
    }
}
