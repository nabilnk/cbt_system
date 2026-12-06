<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\Exams\EssayGradingAccess;
use App\Services\Exams\EssayGradingService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EssayGradingController extends Controller
{
    private function prefix(Request $request): string
    {
        return $request->user()->isAdmin() ? 'admin.essay-grading.' : 'teacher.essay-grading.';
    }

    public function index(Request $request, EssayGradingAccess $access): View
    {
        $filters = $request->validate([
            'session' => ['nullable', 'integer', 'min:1'],
            'exam' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,completed'],
        ]);
        return view('staff.essay-grading.index', $access->listing($request->user(), $filters) + ['prefix' => $this->prefix($request)]);
    }

    public function show(Request $request, int $attempt, EssayGradingService $grading): View
    {
        $prefix = $this->prefix($request);
        return view('staff.essay-grading.show', $grading->show($request->user(), $attempt, $prefix) + compact('prefix'));
    }

    public function media(Request $request, int $attempt, int $version, int $media, EssayGradingService $grading): StreamedResponse
    {
        return $grading->media($request->user(), $attempt, $version, $media);
    }

    public function store(Request $request, int $attempt, int $version, EssayGradingAccess $access, EssayGradingService $grading): RedirectResponse
    {
        // Authorize target before validating form, then reauthorize under school lock.
        $access->record($request->user(), $attempt);
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0', 'max:2147483646'],
            'points' => ['required', 'array', 'min:1', 'max:10'],
            'points.*' => ['required', 'integer', 'min:0', 'max:100'],
            'reason' => ['nullable', 'string', 'max:500'],
            'school_id' => ['missing'], 'actor_id' => ['missing'],
            'answer' => ['missing'], 'normalized_credit' => ['missing'],
            'evaluation_status' => ['missing'], 'scoring_config' => ['missing'],
        ]);
        $grading->grade($request->user(), $attempt, $version, $data);
        return redirect()->route($this->prefix($request).'show', $attempt)->with('success', 'Koreksi berhasil disimpan.');
    }
}