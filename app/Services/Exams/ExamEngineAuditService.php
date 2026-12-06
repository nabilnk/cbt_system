<?php
namespace App\Services\Exams;

use App\Models\{ExamAttempt, ExamSession, ExamSessionAdmission, ExamSessionParticipant, ExamPracticeAnswer, ExamMainSyncReceipt, ExamSecurityEvent, School};
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

// CLI diagnostics only. No save, repair, answer output, or score computation.
class ExamEngineAuditService
{
    public function __construct(
        private readonly PracticeClock $practiceClock,
        private readonly MainExamClock $mainClock,
        private readonly PracticeQuestionService $practice,
        private readonly MainExamQuestionService $main
    ) {
    }

    private function require(bool $ok): void
    {
        if (!$ok)
            throw new RuntimeException('Integrity check failed');
    }

    private function canonical(mixed $value): mixed
    {
        if (!is_array($value))
            return $value;
        if (!array_is_list($value))
            ksort($value, SORT_STRING);
        foreach ($value as $k => $v)
            $value[$k] = $this->canonical($v);
        return $value;
    }

    private function response($v, mixed $stored): void
    {
        $input = $stored;
        // Single choice is persisted as a one-element list, but normalize accepts scalar input.
        if ($v->question->type->value === 'single_choice' && $stored !== null) {
            $this->require(is_array($stored) && array_is_list($stored) && count($stored) === 1);
            $input = $stored[0];
        }
        $this->require($this->canonical($stored) === $this->canonical($this->practice->normalize($v, $input)));
    }

    private function inspect(ExamAttempt $a): array
    {
        $stage = 'reference';
        try {
            $s = ExamSession::query()->where('school_id', $a->school_id)->findOrFail($a->exam_session_id);
            $this->require($s->status === 'scheduled');
            $this->require(ExamSessionParticipant::query()->where('school_id', $a->school_id)
                ->where('exam_session_id', $s->id)->where('student_id', $a->student_id)->exists());
            $this->require(ExamSessionAdmission::query()->where('school_id', $a->school_id)
                ->where('exam_session_id', $s->id)->where('student_id', $a->student_id)->exists());
            $row = $s->exams()->where('school_id', $a->school_id)->where('exam_version_id', $a->exam_version_id)
                ->with('examVersion.examPackage')->firstOrFail();
            $v = $row->examVersion;
            $p = $v->examPackage;
            $this->require((int) $v->school_id === (int) $a->school_id && (int) $p->school_id === (int) $a->school_id
                && (int) $p->exam_period_id === (int) $s->exam_period_id && $v->status === 'published' && $v->published_at !== null
                && $row->planned_revision === $a->planned_revision && $v->draft_revision === $a->planned_revision
                && ($v->exam_config['duration_minutes'] ?? null) === $row->main_minutes
                && ($v->practice_config['duration_minutes'] ?? null) === $row->practice_minutes);
            $a->setRelation('examVersion', $v);

            $stage = 'sequence';
            $prior = $s->exams()->where('position', '<', $row->position)->pluck('exam_version_id');
            $this->require($prior->count() === $row->position - 1);
            $this->require(ExamAttempt::query()->where('school_id', $a->school_id)->where('exam_session_id', $s->id)
                ->where('student_id', $a->student_id)->whereIn('exam_version_id', $prior)
                ->whereIn('status', ['submitted', 'auto_submitted'])->whereNotNull('submitted_at')->count() === $prior->count());
            if (!$a->isSubmitted()) {
                $later = $s->exams()->where('position', '>', $row->position)->pluck('exam_version_id');
                $this->require(!ExamAttempt::query()->where('school_id', $a->school_id)->where('exam_session_id', $s->id)
                    ->where('student_id', $a->student_id)->whereIn('exam_version_id', $later)->exists());
            }

            $stage = 'clock';
            $this->require($a->prepared_at !== null && $a->prepared_at >= $s->starts_at
                && $a->prepared_at < $s->ends_at && $a->prepared_at <= now('UTC'));
            $terminal = in_array($a->status, ['submitted', 'auto_submitted'], true);
            // Validate historical clocks using an in-memory clone only; never persist the probe.
            $probe = clone $a;
            if ($terminal) {
                $this->require($a->isSubmitted() && $a->main_started_at && $a->main_deadline_at
                    && $a->submitted_at >= $a->main_started_at && $a->submitted_at <= now('UTC')
                    && $a->main_revision >= 2);
                if ($a->status === 'auto_submitted')
                    $this->require($a->submitted_at->equalTo($a->main_deadline_at));
                else {
                    $threshold = ExamSubmissionService::manualThreshold($a);
                    $this->require($a->submitted_at < $a->main_deadline_at && $threshold >= 0
                        && $a->main_deadline_at->getTimestamp() - $a->submitted_at->getTimestamp() <= $threshold);
                }
                $probe->status = ExamAttempt::IN_PROGRESS;
                $probe->submitted_at = null;
            }
            $this->practiceClock->assertState($probe, $s, $row->practice_minutes);
            $this->mainClock->assertState($probe, $s, $row->main_minutes);
            if(!$probe->main_started_at) $this->mainClock->assertLedger($probe,$row->main_minutes);

            $stage = 'practice_answer';
            $practiceRows = ExamPracticeAnswer::query()->where('school_id', $a->school_id)->where('exam_attempt_id', $a->id)->get();
            $versions = $this->practice->versions($a);
            foreach ($practiceRows as $r) {
                $question = $versions[(int) $r->question_version_id] ?? null;
                $this->require($question !== null && $a->practice_started_at && $a->practice_deadline_at && $r->saved_at
                    && $r->saved_at >= $a->practice_started_at && $r->saved_at < $a->practice_deadline_at
                    && (!$a->practice_finished_at || $r->saved_at <= $a->practice_finished_at));
                $this->response($question, $r->answer);
            }

            $stage = 'main_snapshot';
            $started = $a->main_started_at !== null;
            if ($started) {
                $snapshot = $this->main->snapshot($a);
                foreach ($snapshot as $q) {
                    $this->require($q->saved_at !== null || ($q->answer === null && !$q->flagged));
                    if ($q->saved_at)
                        $this->require($q->saved_at >= $a->main_started_at && $q->saved_at < $a->main_deadline_at
                            && (!$a->submitted_at || $q->saved_at <= $a->submitted_at));
                    $this->response($q->questionVersion, $q->answer);
                }
                $total = $snapshot->count();
            } else {
                $this->require(!DB::table('exam_attempt_questions')->where('school_id', $a->school_id)->where('exam_attempt_id', $a->id)->exists());
                $total = 0;
            }

            $stage = 'receipt';
            $receipts = ExamMainSyncReceipt::query()->where('school_id', $a->school_id)->where('exam_attempt_id', $a->id);
            foreach ($receipts->orderBy('id')->cursor() as $r) {
                $ack = $r->ack;
                $this->require($started && is_array($ack) && ($ack['request_id'] ?? null) === $r->request_id
                    && ($ack['attempt_id'] ?? null) === (int) $a->id && is_int($ack['revision'] ?? null)
                    && $ack['revision'] >= 2 && $ack['revision'] <= $a->main_revision
                    && (!$terminal || $ack['revision'] < $a->main_revision)
                    && is_int($ack['position'] ?? null) && $ack['position'] >= 1 && $ack['position'] <= $total
                    && is_int($ack['question_position'] ?? null) && $ack['question_position'] >= 1 && $ack['question_position'] <= $total
                    && is_int($ack['answered'] ?? null) && $ack['answered'] >= 0 && $ack['answered'] <= $total
                    && is_bool($ack['question_answered'] ?? null) && is_bool($ack['question_flagged'] ?? null)
                    && is_string($r->fingerprint) && preg_match('/^[0-9a-f]{64}$/D', $r->fingerprint) === 1);
            }

            $stage = 'security';
            $events = ExamSecurityEvent::query()->where('school_id', $a->school_id)->where('exam_attempt_id', $a->id);
            $this->require($a->violation_total >= 0 && $a->violation_cycle >= 0 && $a->security_epoch >= 0
                && $a->violation_cycle <= $a->violation_total);
            $this->require((clone $events)->where('counted', true)->count() === $a->violation_total);
            $last = (clone $events)->latest('id')->first();
            if ($last) {
                $this->require($started && $last->total_after === $a->violation_total && $last->cycle_after === $a->violation_cycle
                    && $last->security_epoch === $a->security_epoch && $last->blocked_after === ($a->blocked_at !== null));
                $this->require(($a->blocked_at !== null) === ($a->violation_cycle > ExamSecurityService::tolerance($a) || $last->kind === 'manual_block'));
                if ($last->kind === 'manual_block')
                    $this->require(!$last->counted && trim((string) $last->reason) !== '');
            } else {
                $this->require($a->violation_total === 0 && $a->violation_cycle === 0 && $a->security_epoch === 0
                    && $a->blocked_at === null && $a->last_violation_at === null);
            }
            $due = ($a->status === 'practice' && now('UTC') >= $a->practice_deadline_at)
                || ($a->status === 'in_progress' && now('UTC') >= $a->main_deadline_at);
            return ['issue' => null, 'due' => $due];
        } catch (Throwable $e) {
            // Deliberately omit exception text, SQL bindings and all response content.
            return ['issue' => $stage, 'due' => false];
        }
    }

    public function audit(?int $schoolId = null): array
    {
        abort_unless(config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC', 503, 'Konfigurasi waktu server belum sesuai.');
        $out = ['checked' => 0, 'invalid' => 0, 'due' => 0, 'issues' => []];
        $query = ExamAttempt::query()->select(['id', 'school_id']);
        if ($schoolId !== null)
            $query->where('school_id', $schoolId);
        $query->chunkById(100, function ($rows) use (&$out) {
            foreach ($rows as $r) {
                // Same school lock as writers; one short read-only transaction per attempt.
                $result = DB::transaction(function () use ($r) {
                    School::query()->lockForUpdate()->findOrFail($r->school_id);
                    $a = ExamAttempt::query()->where('school_id', $r->school_id)->findOrFail($r->id);
                    return $this->inspect($a);
                }, 3);
                $out['checked']++;
                if ($result['due'])
                    $out['due']++;
                if ($result['issue'] !== null) {
                    $out['invalid']++;
                    if (count($out['issues']) < 100)
                        $out['issues'][] = ['school_id' => (int) $r->school_id, 'attempt_id' => (int) $r->id, 'code' => $result['issue']];
                }
            }
        });
        return $out;
    }
}