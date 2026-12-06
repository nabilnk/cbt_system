<?php
namespace App\Http\Controllers;

use App\Services\Exams\{AnswerAnalysisReportService, ResultPublicationAccess};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class AnswerAnalysisReportController extends Controller
{
    public function __invoke(Request $request, ResultPublicationAccess $access, AnswerAnalysisReportService $service)
    {
        $access->requireRole($request->user(), 'admin');
        $scope = $request->validate([
            'period' => ['nullable','required_with:package,version','integer','min:1'],
            'package' => ['nullable','required_with:period,version','integer','min:1'],
            'version' => ['nullable','required_with:period,package','integer','min:1'],
        ]);
        $report = null;
        $unavailable = false;
        if (isset($scope['period'], $scope['package'], $scope['version'])) {
            try {
                $report = $service->report($request->user(), (int)$scope['period'], (int)$scope['package'], (int)$scope['version']);
                $unavailable = !$report['ready'];
            } catch (ValidationException|\LogicException $e) {
                $unavailable = true;
            }
        }
        return response()->view('results.analysis', compact('scope','report','unavailable'))->header('Cache-Control','private, no-store');
    }
}