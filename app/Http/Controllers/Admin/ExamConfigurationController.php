<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Enums\QuestionType;
use App\Services\Exams\{ExamConfigurationService, ExamFoundationService};
use Illuminate\Http\{Request, RedirectResponse};
use Illuminate\View\View;

class ExamConfigurationController extends Controller
{
    public function __construct(
        private readonly ExamFoundationService $exams,
        private readonly ExamConfigurationService $configuration
    ) {}

    public function edit(Request $request, int $package): View
    {
        $actor = $request->user();
        $package = $this->exams->packages($actor)->with(['period','subject','latestVersion'])->findOrFail($package);
        $version = $package->latestVersion;
        abort_unless($version, 404);
        $config = $version->exam_config ?? $this->configuration->defaults();
        $classes = $this->configuration->classes($actor, $package)->orderBy('grade')->orderBy('name')->get();
        $selectedIds = $version->targetClasses()->pluck('school_classes.id')->map(fn ($id) => (string) $id)->all();
        $types = QuestionType::cases();
        $readOnly = ! $version->isDraft() || $package->period->isArchived() || ! $package->subject->is_active;
        return view('admin.exam-packages.configuration', compact('package','version','config','classes','selectedIds','types','readOnly'));
    }

    public function update(Request $request, int $package): RedirectResponse
    {
        $this->configuration->save($request->user(), $package, $request->all());
        return redirect()->route('admin.exam-packages.configuration.edit', $package)
            ->with('success', 'Pengaturan ujian berhasil disimpan.');
    }
}