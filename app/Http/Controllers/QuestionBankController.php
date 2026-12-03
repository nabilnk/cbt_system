<?php

namespace App\Http\Controllers;

use App\Enums\QuestionType;
use App\Http\Requests\QuestionDraftRequest;
use App\Models\User;
use App\Services\Questions\QuestionBankService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use App\Services\Questions\ObjectiveQuestionService;
use App\Services\Questions\WrittenQuestionService;

class QuestionBankController extends Controller
{
    public function __construct(
        private readonly QuestionBankService $bank
    ) {
    }

    private function routePrefix(User $user): string
    {
        return $user->isAdmin()
            ? 'admin.questions'
            : 'teacher.questions';
    }

    public function index(Request $request): View
    {
        $actor = $request->user();

        $filters = $request->validate([
            'q' => [
                'nullable',
                'string',
                'max:150',
            ],

            'subject_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'type' => [
                'nullable',
                'string',
                Rule::enum(QuestionType::class),
            ],
        ]);

        $search = trim($filters['q'] ?? '');

        $subjectId = isset($filters['subject_id'])
            ? (int) $filters['subject_id']
            : null;

        $type = $filters['type'] ?? '';

        $records = $this->bank
            ->visible($actor)
            ->with([
                'subject',
                'creator',
                'latestVersion',
            ])

            ->when(
                $subjectId !== null,
                fn($query) => $query
                    ->where('subject_id', $subjectId)
            )

            ->when(
                $type !== '',
                fn($query) => $query
                    ->where('type', $type)
            )

            ->when(
                $search !== '',
                function ($query) use ($search) {
                    $query->whereHas(
                        'latestVersion',
                        function ($versionQuery) use ($search) {
                            $versionQuery->where(
                                function ($textQuery) use ($search) {
                                    $textQuery
                                        ->where(
                                            'title',
                                            'like',
                                            '%' . $search . '%'
                                        )
                                        ->orWhere(
                                            'competency',
                                            'like',
                                            '%' . $search . '%'
                                        );
                                }
                            );
                        }
                    );
                }
            )

            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('question-bank.index', [
            'records' => $records,

            'subjects' => $this->bank
                ->availableSubjects($actor, false)
                ->orderBy('name')
                ->get(),

            'types' => QuestionType::cases(),

            'routePrefix' => $this->routePrefix($actor),

            'search' => $search,
            'subjectId' => $subjectId,
            'type' => $type,
        ]);
    }

    public function create(Request $request): View
    {
        $actor = $request->user();

        return view('question-bank.form', [
            'question' => null,
            'version' => null,

            'subjects' => $this->bank
                ->availableSubjects($actor)
                ->orderBy('name')
                ->get(),

            'types' => QuestionType::cases(),

            'routePrefix' => $this->routePrefix($actor),
        ]);
    }

    public function store(
        QuestionDraftRequest $request
    ): RedirectResponse {
        $actor = $request->user();

        $question = $this->bank->createDraft(
            $actor,
            $request->validated()
        );

        return redirect()
            ->route(
                $this->routePrefix($actor) . '.edit',
                $question->id
            )
            ->with('success', 'Draft soal berhasil dibuat.');
    }

    public function edit(
        Request $request,
        int $question,
        ObjectiveQuestionService $editor,
        WrittenQuestionService $written
    ): View {
        $actor = $request->user();
        $record = $this->bank->find($actor, $question);
        $version = $record->latestVersion;
        abort_unless($version !== null, 404);

        $objectiveData = $record->type->usesOptions() && $version->isDraft()
            ? $editor->editorData($record, $version)
            : null;

        $writtenData = !$record->type->usesOptions() && $version->isDraft()
            ? $written->editorData($record, $version)
            : null;

        return view('question-bank.form', [
            'question' => $record,
            'version' => $version,
            'routePrefix' => $this->routePrefix($actor),
            'objectiveData' => $objectiveData,
            'writtenData' => $writtenData,
        ]);
    }

    public function update(
        QuestionDraftRequest $request,
        int $question
    ): RedirectResponse {
        $actor = $request->user();

        $this->bank->updateDraftMetadata(
            $actor,
            $question,
            $request->validated()
        );

        return redirect()
            ->route(
                $this->routePrefix($actor) . '.edit',
                $question
            )
            ->with(
                'success',
                'Metadata draft berhasil diperbarui.'
            );
    }
}