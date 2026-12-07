<?php

namespace App\Http\Controllers;

use App\Services\Exams\{ResultPublicationAccess, ResultScopeOptions, AnswerAnalysisReportService};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class AnswerAnalysisReportController extends Controller
{
    public function __invoke(Request $request, ResultPublicationAccess $access, AnswerAnalysisReportService $service, ResultScopeOptions $catalog)
    {
        $access->requireRole($request->user(), 'admin');
        $input = $request->validate([
            'period' => ['nullable', 'integer', 'min:1'],
            'package' => ['nullable', 'integer', 'min:1'],
            'version' => ['nullable', 'integer', 'min:1'],
        ]);
        $options = $catalog->forAdmin($request->user());
        $scope = $catalog->normalize($input, $options);
        $report = null;
        $unavailable = false;
        $selectionReset = false;
        foreach (['period', 'package', 'version'] as $key) {
            if (isset($input[$key]) && !isset($scope[$key])) {
                $selectionReset = true;
            }
        }
        if (isset($scope['period'], $scope['package'], $scope['version'])) {
            try {
                $report = $service->report($request->user(), $scope['period'], $scope['package'], $scope['version']);
                $unavailable = !$report['ready'];
            } catch (ValidationException|\LogicException $e) {
                $report = null;
                $unavailable = true;
            }
        }
        return response()->view('results.analysis', compact('scope', 'options', 'report', 'unavailable', 'selectionReset'))->header('Cache-Control', 'private, no-store');
    }
}