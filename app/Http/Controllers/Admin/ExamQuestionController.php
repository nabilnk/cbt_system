<?php

namespace App\Http\Controllers\Admin;

use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Services\Exams\ExamQuestionService;
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\View\View;

class ExamQuestionController extends Controller
{
    public function __construct(private readonly ExamQuestionService $questions) {}

    public function edit(Request $request, int $package): View
    {
        $package = $this->questions->package($request->user(), $package);
        $version = $package->latestVersion;
        abort_unless($version, 404);
        $readOnly = ! $version->isDraft() || $package->period->isArchived() || ! $package->subject->is_active;
        $configured = is_array($version->exam_config) && ($package->period->isIndependent() || $version->targetClasses()->exists());
        $selected = $this->questions->selected($version);
        $issues = $this->questions->compositionIssues($version);
        $types = QuestionType::cases();
        $weightMode = ($version->exam_config['scoring_mode'] ?? null) === 'regular'
            ? ($version->exam_config['weight_mode'] ?? null) : null;
        return view('admin.exam-packages.questions', compact('package','version','readOnly','configured','selected','issues','types','weightMode'));
    }

    public function catalog(Request $request, int $package): JsonResponse
    {
        return response()->json($this->questions->catalog($request->user(), $package, $request->query()));
    }

    public function update(Request $request, int $package): RedirectResponse
    {
        $this->questions->save($request->user(), $package, $request->all());
        return redirect()->route('admin.exam-packages.questions.edit',$package)
            ->with('success','Daftar soal berhasil disimpan.');
    }
}
