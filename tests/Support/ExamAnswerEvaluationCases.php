<?php

namespace Tests\Support;

use App\Models\ExamAttempt;
use App\Models\ExamAttemptQuestion;
use App\Models\ExamPracticeAnswer;
use App\Models\School;
use App\Services\Exams\ExamAnswerEvaluationService;
use App\Services\Exams\ExamQuestionService;
use App\Services\Questions\ObjectiveQuestionService;
use App\Services\Questions\WrittenQuestionService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;

trait ExamAnswerEvaluationCases
{
    private function evaluator(): ExamAnswerEvaluationService
    {
        return app(ExamAnswerEvaluationService::class);
    }

    private function evaluateAttempt(ExamAttempt $attempt): string
    {
        return $this->evaluator()->evaluate(
            (int) $attempt->school_id,
            (int) $attempt->id
        );
    }

    private function assertEvaluationPending(
        ExamAttempt $attempt
    ): void {
        $attempt = $attempt->fresh();

        $this->assertSame(
            ExamAttempt::EVALUATION_PENDING,
            $attempt->evaluation_status
        );

        $this->assertNull($attempt->evaluated_at);
        $this->assertNull($attempt->evaluation_error_code);

        foreach ($this->snapshot($attempt) as $question) {
            $this->assertNull($question->evaluation_status);
            $this->assertNull($question->normalized_credit);
            $this->assertNull($question->evaluated_at);
        }
    }

    public function test_evaluation_manual_submit_marks_only_attempt_pending(): void
    {
        [$s, $a] = $this->main();

        $this->sendSync(
            $s,
            $this->payload($a, 'item_01', true)
        )->assertOk();

        $before = $this->snapshot($a)
            ->map(fn ($q) => $q->getRawOriginal())
            ->all();

        $this->sendSubmit($s, $a->fresh())->assertOk();

        $this->assertEvaluationPending($a);

        $this->assertSame(
            $before,
            $this->snapshot($a)
                ->map(fn ($q) => $q->getRawOriginal())
                ->all()
        );
    }

    public function test_evaluation_browser_timeout_marks_pending(): void
    {
        [$s, $a] = $this->main();

        $this->travelTo($a->main_deadline_at);

        $this->sendSubmit(
            $s,
            $a,
            'timeout'
        )->assertOk();

        $this->assertEvaluationPending($a);
    }

    public function test_evaluation_finalizer_marks_pending(): void
    {
        [$s, $a] = $this->main();

        $this->travelTo($a->main_deadline_at);

        $this->artisan('cbt:finalize-exams')
            ->assertExitCode(0);

        $this->assertEvaluationPending($a);
    }

    public function test_evaluation_all_six_question_types(): void
    {
        $this->configure(false, true);

        $this->mainTypes([
            'single_choice',
            'multiple_choice',
            'categorical',
            'matching',
            'short_answer',
            'essay',
        ]);

        [$s, $a] = $this->main();

        $answers = [
            'item_01',
            ['item_01'],
            ['item_01' => 'target_01'],
            [
                'item_01' => 'target_01',
                'item_02' => 'target_02',
            ],
            'EMPAT',
            'Jawaban uraian sintetis.',
        ];

        foreach ($answers as $index => $answer) {
            $this->saveMain(
                $s,
                $a->fresh(),
                $index + 1,
                $answer,
                $index < 5 ? 'next' : 'save'
            );
        }

        $this->sendSubmit($s, $a->fresh())->assertOk();

        $this->assertSame(
            'completed',
            $this->evaluateAttempt($a)
        );

        $rows = $this->snapshot($a);

        $this->assertSame([
            '1.0000000000',
            '0.5000000000',
            '0.5000000000',
            '1.0000000000',
            '1.0000000000',
            null,
        ], $rows->pluck('normalized_credit')->all());

        foreach ($rows->take(5) as $question) {
            $this->assertSame(
                ExamAttemptQuestion::EVALUATED,
                $question->evaluation_status
            );

            $this->assertNotNull($question->evaluated_at);
        }

        $this->assertSame(
            ExamAttemptQuestion::PENDING_MANUAL,
            $rows[5]->evaluation_status
        );

        $this->assertNull($rows[5]->evaluated_at);

        $this->assertSame(
            ExamAttempt::EVALUATION_COMPLETED,
            $a->fresh()->evaluation_status
        );
    }

    public function test_evaluation_unanswered_questions(): void
    {
        $this->mainTypes([
            'single_choice',
            'multiple_choice',
            'categorical',
            'matching',
            'short_answer',
            'essay',
        ]);

        [$s, $a] = $this->main();

        $this->sendSubmit($s, $a)->assertOk();

        $this->assertSame(
            'completed',
            $this->evaluateAttempt($a)
        );

        $this->assertSame([
            '0.0000000000',
            '0.0000000000',
            '0.0000000000',
            '0.0000000000',
            '0.0000000000',
            null,
        ], $this->snapshot($a)
            ->pluck('normalized_credit')
            ->all());
    }

    public function test_evaluation_wrong_answer_is_zero(): void
    {
        [$s, $a] = $this->main();

        $this->sendSync(
            $s,
            $this->payload($a, 'item_02')
        )->assertOk();

        $this->sendSubmit($s, $a->fresh())->assertOk();

        $this->assertSame(
            'completed',
            $this->evaluateAttempt($a)
        );

        $this->assertSame(
            '0.0000000000',
            $this->snapshot($a)->sole()->normalized_credit
        );
    }

    public function test_evaluation_partial_credit_decimal_precision(): void
    {
        $q = $this->question(
            'multiple_choice',
            'Precision fixture',
            false
        );

        $v = $this->version($q);

        app(ObjectiveQuestionService::class)->save(
            $this->admin,
            $q->id,
            [
                'version_id' => $v->id,
                'prompt' => 'Precision test.',
                'method' => 'proportional',
                'items' => [
                    ['content' => 'A', 'correct' => '1'],
                    ['content' => 'B', 'correct' => '1'],
                    ['content' => 'C', 'correct' => '1'],
                    ['content' => 'D', 'correct' => '0'],
                ],
            ]
        );

        $v = $this->publish($q);

        $this->package = app(ExamQuestionService::class)->save(
            $this->admin,
            $this->package->id,
            $this->ref($this->package) + [
                'selection' => json_encode([
                    [
                        'version_id' => (string) $v->id,
                        'weight_points' => 1,
                    ],
                ], JSON_THROW_ON_ERROR),
            ]
        );

        [$s, $a] = $this->main();

        $this->sendSync(
            $s,
            $this->payload($a, ['item_01'])
        )->assertOk();

        $this->sendSubmit($s, $a->fresh())->assertOk();

        $this->assertSame(
            'completed',
            $this->evaluateAttempt($a)
        );

        $this->assertSame(
            '0.3333333333',
            $this->snapshot($a)->sole()->normalized_credit
        );
    }

    public function test_evaluation_short_answer_partial_credit(): void
    {
        $q = $this->question(
            'short_answer',
            'Written partial credit',
            false
        );

        $v = $this->version($q);

        app(WrittenQuestionService::class)->save(
            $this->admin,
            $q->id,
            [
                'version_id' => $v->id,
                'prompt' => 'Jawaban contoh.',
                'case_sensitive' => '0',
                'alternatives' => [
                    ['text' => 'empat', 'credit_percent' => 100],
                    ['text' => 'mendekati', 'credit_percent' => 50],
                ],
            ]
        );

        $v = $this->publish($q);

        $this->package = app(ExamQuestionService::class)->save(
            $this->admin,
            $this->package->id,
            $this->ref($this->package) + [
                'selection' => json_encode([
                    [
                        'version_id' => (string) $v->id,
                        'weight_points' => 1,
                    ],
                ], JSON_THROW_ON_ERROR),
            ]
        );

        [$s, $a] = $this->main();

        $this->sendSync(
            $s,
            $this->payload($a, 'MENDEKATI')
        )->assertOk();

        $this->sendSubmit($s, $a->fresh())->assertOk();

        $this->assertSame(
            'completed',
            $this->evaluateAttempt($a)
        );

        $this->assertSame(
            '0.5000000000',
            $this->snapshot($a)->sole()->normalized_credit
        );
    }

    public function test_evaluation_worker_is_idempotent(): void
    {
        [$s, $a] = $this->main();

        $this->sendSubmit($s, $a)->assertOk();

        $this->assertSame(
            'completed',
            $this->evaluateAttempt($a)
        );

        $before = $a->fresh()->getRawOriginal();
        $question = $this->snapshot($a)->sole()->getRawOriginal();

        $this->tickAfter(60);

        $this->assertSame(
            'skipped',
            $this->evaluateAttempt($a)
        );

        $this->assertSame(
            $before,
            $a->fresh()->getRawOriginal()
        );

        $this->assertSame(
            $question,
            $this->snapshot($a)->sole()->getRawOriginal()
        );
    }

    public function test_evaluation_preserves_original_answer_attributes(): void
    {
        [$s, $a] = $this->main();

        $this->sendSync(
            $s,
            $this->payload($a, 'item_01', true)
        )->assertOk();

        $this->sendSubmit($s, $a->fresh())->assertOk();

        $before = $this->snapshot($a)->sole()->getRawOriginal();

        $this->assertSame(
            'completed',
            $this->evaluateAttempt($a)
        );

        $after = $this->snapshot($a)->sole()->getRawOriginal();

        $fields = [
            'evaluation_status',
            'normalized_credit',
            'evaluated_at',
        ];

        $this->assertSame(
            Arr::except($before, $fields),
            Arr::except($after, $fields)
        );
    }

    public function test_evaluation_ignores_active_attempt(): void
    {
        [$s, $a] = $this->main();

        $this->assertSame(
            'skipped',
            $this->evaluateAttempt($a)
        );

        $this->assertNull(
            $a->fresh()->evaluation_status
        );
    }

    public function test_evaluation_excludes_historical_terminal_attempt(): void
    {
        [$s, $a] = $this->main();

        $this->sendSubmit($s, $a)->assertOk();

        // Synthetic legacy attempt fixture.
        DB::table('exam_attempts')
            ->where('id', $a->id)
            ->update(['evaluation_status' => null]);

        $this->sendSubmit($s, $a)->assertOk();

        $this->assertSame(
            'skipped',
            $this->evaluateAttempt($a)
        );

        $this->assertNull(
            $a->fresh()->evaluation_status
        );
    }

    public function test_evaluation_excludes_practice_attempt(): void
    {
        [$s, $a] = $this->runPractice();

        $this->travelTo($a->practice_deadline_at);

        $this->artisan('cbt:finalize-exams')
            ->assertExitCode(0);

        $this->assertNull(
            $a->fresh()->evaluation_status
        );

        $this->assertSame(
            'skipped',
            $this->evaluateAttempt($a)
        );
    }

    public function test_evaluation_preserves_practice_answers(): void
    {
        [$s, $a] = $this->main();

        $before = ExamPracticeAnswer::query()
            ->where('exam_attempt_id', $a->id)
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => $row->getRawOriginal())
            ->all();

        $this->sendSubmit($s, $a)->assertOk();

        $this->assertSame(
            'completed',
            $this->evaluateAttempt($a)
        );

        $after = ExamPracticeAnswer::query()
            ->where('exam_attempt_id', $a->id)
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => $row->getRawOriginal())
            ->all();

        $this->assertSame($before, $after);
    }

    public function test_evaluation_rejects_foreign_school(): void
    {
        [$s, $a] = $this->main();

        $this->sendSubmit($s, $a)->assertOk();

        $foreign = School::factory()->create();

        $this->assertSame(
            'skipped',
            $this->evaluator()->evaluate(
                (int) $foreign->id,
                (int) $a->id
            )
        );

        $this->assertEvaluationPending($a);
    }

    public function test_evaluation_invalid_answer_fails_without_partial_results(): void
    {
        $this->mainTypes([
            'single_choice',
            'multiple_choice',
        ]);

        [$s, $a] = $this->main();

        $this->sendSubmit($s, $a)->assertOk();

        $second = $this->snapshot($a)[1];

        // Deliberate corruption of synthetic test data only.
        DB::table('exam_attempt_questions')
            ->where('id', $second->id)
            ->update([
                'answer' => json_encode(['unknown_option']),
                'saved_at' => $a->main_started_at->format('Y-m-d H:i:s'),
            ]);

        $this->assertSame(
            'failed',
            $this->evaluateAttempt($a)
        );

        $this->assertSame(
            ExamAttempt::EVALUATION_FAILED,
            $a->fresh()->evaluation_status
        );

        $this->assertSame(
            'evaluation_answer',
            $a->fresh()->evaluation_error_code
        );

        foreach ($this->snapshot($a) as $question) {
            $this->assertNull($question->evaluation_status);
            $this->assertNull($question->normalized_credit);
        }

        $this->assertTrue($a->fresh()->isSubmitted());
    }

    public function test_evaluation_persistence_failure_rolls_back_all_questions(): void
    {
        $this->mainTypes([
            'single_choice',
            'multiple_choice',
        ]);

        [$s, $a] = $this->main();

        $this->sendSubmit($s, $a)->assertOk();

        ExamAttemptQuestion::updating(function ($question) {
            if (
                $question->position === 2
                && $question->isDirty('evaluation_status')
            ) {
                throw new RuntimeException(
                    'Synthetic persistence failure'
                );
            }
        });

        $this->assertSame(
            'failed',
            $this->evaluateAttempt($a)
        );

        foreach ($this->snapshot($a) as $question) {
            $this->assertNull($question->evaluation_status);
            $this->assertNull($question->normalized_credit);
        }

        $this->assertSame(
            'evaluation_persistence',
            $a->fresh()->evaluation_error_code
        );

        $this->assertTrue($a->fresh()->isSubmitted());
    }

    public function test_evaluation_failed_attempt_requires_explicit_retry(): void
    {
        [$s, $a] = $this->main();

        $this->sendSubmit($s, $a)->assertOk();

        DB::table('exam_attempts')
            ->where('id', $a->id)
            ->update([
                'evaluation_status' => ExamAttempt::EVALUATION_FAILED,
                'evaluation_error_code' => 'evaluation_persistence',
            ]);

        $this->assertSame(
            'skipped',
            $this->evaluateAttempt($a)
        );

        $this->artisan('cbt:evaluate-exams', [
            '--retry-failed' => true,
            '--school' => $a->school_id,
            '--attempt' => $a->id,
        ])->assertExitCode(0);

        $this->assertSame(
            ExamAttempt::EVALUATION_COMPLETED,
            $a->fresh()->evaluation_status
        );

        $this->assertNull(
            $a->fresh()->evaluation_error_code
        );
    }

    public function test_evaluation_fields_are_hidden_from_serialization(): void
    {
        [$s, $a] = $this->main();

        $this->sendSubmit($s, $a)->assertOk();

        $this->assertSame(
            'completed',
            $this->evaluateAttempt($a)
        );

        $attempt = $a->fresh()->toArray();
        $question = $this->snapshot($a)->sole()->toArray();

        foreach ([
            'evaluation_status',
            'evaluation_error_code',
            'evaluated_at',
        ] as $field) {
            $this->assertArrayNotHasKey($field, $attempt);
        }

        foreach ([
            'answer',
            'option_order',
            'normalized_credit',
            'evaluation_status',
            'evaluated_at',
        ] as $field) {
            $this->assertArrayNotHasKey($field, $question);
        }
    }

    public function test_evaluation_does_not_change_submission_ack(): void
    {
        [$s, $a] = $this->main();

        $before = $this->sendSubmit($s, $a)
            ->assertOk()
            ->json();

        $this->assertSame(
            'completed',
            $this->evaluateAttempt($a)
        );

        $after = $this->sendSubmit($s, $a)
            ->assertOk()
            ->json();

        $this->assertSame($before, $after);
    }

    public function test_evaluation_does_not_block_next_exam(): void
    {
        [$s, $a] = $this->twoExams();

        $this->travelTo($a->main_deadline_at);

        $this->artisan('cbt:finalize-exams')
            ->assertExitCode(0);

        $this->assertEvaluationPending($a);

        $progress = $this->submission()->progress(
            $this->student,
            $s->id,
            $this->browser,
            self::DESKTOP
        );

        $this->assertTrue($progress['can_prepare']);

        $this->assertSame(
            2,
            $this->prepared($s)['position']
        );
    }

    public function test_evaluation_scheduler_processes_pending_attempt(): void
    {
        [$s, $a] = $this->main();

        $this->sendSubmit($s, $a)->assertOk();

        $this->artisan('cbt:evaluate-exams')
            ->expectsOutput(
                'Completed: 1 | Failed: 0 | Skipped: 0'
            )
            ->assertExitCode(0);

        $this->artisan('cbt:evaluate-exams')
            ->expectsOutput(
                'Completed: 0 | Failed: 0 | Skipped: 0'
            )
            ->assertExitCode(0);
    }

    public function test_evaluation_remains_compatible_with_integrity_audit(): void
    {
        [$s, $a] = $this->main();

        $this->sendSync(
            $s,
            $this->payload($a, 'item_01')
        )->assertOk();

        $this->sendSubmit($s, $a->fresh())->assertOk();

        $this->assertSame(
            'completed',
            $this->evaluateAttempt($a)
        );

        $this->artisan('cbt:audit-exam-engine')
            ->expectsOutput(
                'Checked: 1 | Invalid: 0 | Due: 0'
            )
            ->assertExitCode(0);
    }
}