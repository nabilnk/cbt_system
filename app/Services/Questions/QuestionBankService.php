<?php

namespace App\Services\Questions;

use App\Enums\QuestionType;
use App\Enums\QuestionVersionStatus;
use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\School;
use App\Models\Subject;
use App\Models\User;
use App\Services\Teachers\TeacherAssignmentService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class QuestionBankService
{
    public function __construct(
        private readonly TeacherAssignmentService $assignments
    ) {
    }

    private function authorizeActor(User $actor): void
    {
        abort_unless(
            $actor->canAccessSchool()
            && ($actor->isAdmin() || $actor->isTeacher()),
            403
        );

        if ($actor->isAdmin()) {
            Gate::forUser($actor)->authorize(
                'manageMasterData',
                $actor->school
            );
        }
    }

    private function mutate(
        User $actor,
        Closure $callback
    ): mixed {
        return DB::transaction(function () use ($actor, $callback) {
            $school = School::query()
                ->lockForUpdate()
                ->findOrFail($actor->school_id);

            $freshActor = $school->users()
                ->findOrFail($actor->id);

            abort_unless(
                $freshActor->role === $actor->role,
                403
            );

            $freshActor->setRelation('school', $school);

            $this->authorizeActor($freshActor);

            return $callback($freshActor);
        }, 3);
    }

    public function availableSubjects(
        User $actor,
        bool $activeOnly = true
    ): Builder {
        $this->authorizeActor($actor);

        $query = Subject::query()
            ->where('school_id', $actor->school_id);

        if ($activeOnly || $actor->isTeacher()) {
            $query->where('is_active', true);
        }

        if ($actor->isTeacher()) {
            $effectiveSubjects = $this->assignments
                ->effective($actor)
                ->select('subject_id')->toBase()->union($this->independentSubjects($actor));

            $query->whereIn('id', $effectiveSubjects);
        }

        return $query;
    }

    public function visible(User $actor): Builder
    {
        $this->authorizeActor($actor);

        $query = Question::query()
            ->where('school_id', $actor->school_id);

        if ($actor->isTeacher()) {
            $effectiveSubjects = $this->assignments
                ->effective($actor)
                ->select('subject_id')->toBase()->union($this->independentSubjects($actor));

            $query
                ->where('created_by', $actor->id)
                ->whereIn('subject_id', $effectiveSubjects);
        }

        return $query;
    }

    private function independentSubjects(User $actor): \Illuminate\Database\Query\Builder
    {
        return app(\App\Services\Teachers\IndependentTeacherAssignments::class)
            ->effective($actor)->select('assignment.subject_id');
    }

    public function find(
        User $actor,
        int $id
    ): Question {
        return $this->visible($actor)
            ->with([
                'subject',
                'creator',
                'latestVersion',
            ])
            ->findOrFail($id);
    }

    public function createDraft(
        User $actor,
        array $data
    ): Question {
        return $this->mutate(
            $actor,
            function (User $actor) use ($data) {

                $subject = $this->availableSubjects($actor)
                    ->find((int) $data['subject_id']);

                if (!$subject) {
                    throw ValidationException::withMessages([
                        'subject_id' =>
                            'Mata pelajaran tidak tersedia '
                            . 'atau tidak dapat Anda akses.',
                    ]);
                }

                $question = new Question();

                $question->school_id = $actor->school_id;
                $question->subject_id = $subject->id;
                $question->created_by = $actor->id;

                $question->type = QuestionType::from(
                    $data['type']
                );

                $question->save();

                $version = new QuestionVersion();

                $version->school_id = $question->school_id;
                $version->subject_id = $question->subject_id;
                $version->question_id = $question->id;
                $version->created_by = $actor->id;

                $version->version_number = 1;

                $version->status =
                    QuestionVersionStatus::Draft;

                $version->title = $data['title'];

                $version->competency =
                    $data['competency'] ?? null;

                $version->save();

                return $question->load([
                    'subject',
                    'creator',
                    'latestVersion',
                ]);
            }
        );
    }

    public function updateDraftMetadata(
        User $actor,
        int $id,
        array $data
    ): Question {
        return $this->mutate(
            $actor,
            function (User $actor) use ($id, $data) {

                $question = $this->find($actor, $id);

                $version = $question->versions()
                    ->orderByDesc('version_number')
                    ->lockForUpdate()
                    ->firstOrFail();

                if (!$version->isDraft()) {
                    throw ValidationException::withMessages([
                        'question' =>
                            'Versi yang telah dipublikasikan '
                            . 'tidak dapat diubah.',
                    ]);
                }

                DraftRevision::check($question, $version);

                $version->title = $data['title'];

                $version->competency =
                    $data['competency'] ?? null;

                $version->save();

                DraftRevision::advance($version);

                $question->touch();

                return $question->load('latestVersion');
            }
        );
    }

    public function mutateDraft(
        User $actor,
        int $id,
        int $expectedVersionId,
        Closure $callback
    ): Question {
        return $this->mutate(
            $actor,
            function (User $actor) use ($id, $expectedVersionId, $callback) {
                $question = $this->find($actor, $id);

                $version = $question->versions()
                    ->orderByDesc('version_number')
                    ->lockForUpdate()
                    ->firstOrFail();

                if (!$version->isDraft()) {
                    throw ValidationException::withMessages([
                        'question' =>
                            'Versi yang telah dipublikasikan '
                            . 'tidak dapat diubah.',
                    ]);
                }

                if ((int) $version->id !== $expectedVersionId) {
                    throw ValidationException::withMessages([
                        'version_id' =>
                            'Versi soal telah berubah. '
                            . 'Muat ulang halaman sebelum menyimpan.',
                    ]);
                }



                DraftRevision::check($question, $version);
                $callback($question, $version);
                RichQuestionService::prune($version);
                DraftRevision::advance($version);
                $question->touch();
                return $question->load(['subject', 'creator', 'latestVersion.options']);
            }
        );
    }

    public function revisePublished(User $actor, int $id, string $expected): Question
    {
        return $this->mutate($actor, function (User $actor) use ($id, $expected) {
            $question = $this->find($actor, $id);
            $previous = $question->versions()->orderByDesc('version_number')->lockForUpdate()->firstOrFail();
            DraftRevision::assertToken($previous, $expected);
            DraftRevision::check($question, $previous);
            if ($previous->status !== QuestionVersionStatus::Published || $previous->published_at === null) {
                throw ValidationException::withMessages(['question' => 'Selesaikan draft yang masih tersedia.']);
            }
            $next = new QuestionVersion();
            foreach ([
                'school_id',
                'subject_id',
                'question_id',
                'stimulus_id',
                'title',
                'competency',
                'tags',
                'prompt',
                'response_config',
                'scoring_config',
                'rich_content'
            ] as $field) {
                $next->{$field} = $previous->{$field};
            }
            $next->created_by = $actor->id;
            $next->version_number = $previous->version_number + 1;
            $next->status = QuestionVersionStatus::Draft;
            $next->published_at = null;
            $next->draft_revision = 0;
            $next->save();
            foreach ($previous->options()->get() as $old) {
                $option = new \App\Models\QuestionOption();
                $option->school_id = $next->school_id;
                $option->question_version_id = $next->id;
                $option->option_key = $old->option_key;
                $option->group_key = $old->group_key;
                $option->content = $old->content;
                $option->position = $old->position;
                $option->save();
            }
            $question->touch();
            return $question->load(['subject', 'creator', 'latestVersion.options']);
        });
    }
}
