<?php
namespace App\Http\Controllers\Admin;

use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Services\Exams\{ExamPracticeService, ExamQuestionService};
use Illuminate\Http\{JsonResponse, RedirectResponse, Request};
use Illuminate\View\View;

class ExamPracticeController extends Controller
{
    public function __construct(
        private readonly ExamPracticeService $practice,
        private readonly ExamQuestionService $questions
    ) {}
    public function edit(Request $request, int $package): View
    {
        $package = $this->questions->package($request->user(),$package);
        $version = $package->latestVersion;
        abort_unless($version,404);
        $readOnly = ! $version->isDraft() || $package->period->isArchived() || ! $package->subject->is_active;
        $configured = is_array($version->exam_config) && ($package->period->isIndependent() || $version->targetClasses()->exists());
        $selected = $this->questions->selected($version, true);
        $settings = $version->practice_config ?? $this->practice->defaults();
        $types = QuestionType::cases();
        return view('admin.exam-packages.practice', compact('package','version','readOnly','configured','selected','settings','types'));
    }
    public function catalog(Request $request, int $package): JsonResponse
    {
        return response()->json($this->questions->catalog($request->user(),$package,$request->query(),true));
    }
    public function update(Request $request, int $package): RedirectResponse
    {
        $this->practice->save($request->user(),$package,$request->all());
        return redirect()->route('admin.exam-packages.practice.edit',$package)->with('success','Pengaturan latihan berhasil disimpan.');
    }
}
