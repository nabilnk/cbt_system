<?php

namespace App\Http\Controllers;

use App\Services\Exams\{ResultPublicationAccess, ResultScopeOptions, ResultPublicationService};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ExamResultReportController extends Controller
{
    public function __invoke(Request $request, ResultPublicationAccess $access, ResultPublicationService $service, ResultScopeOptions $catalog)
    {
        $access->requireRole($request->user(), 'admin');
        $input = $request->validate([
            'period' => ['nullable', 'integer', 'min:1'],
            'package' => ['nullable', 'integer', 'min:1'],
            'version' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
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
        $page = (int) ($input['page'] ?? 1);
        $total = 0;
        if (isset($scope['period'], $scope['package'], $scope['version'])) {
            try {
                $report = $service->report($request->user(), $scope['period'], $scope['package'], $scope['version']);
                $total = count($report['rows']);
                $page = min($page, max(1, (int) ceil($total / 50)));
                $report['rows'] = array_slice($report['rows'], ($page - 1) * 50, 50);
            } catch (ValidationException|\LogicException $e) {
                $report = null;
                $unavailable = true;
            }
        }
        return response()->view('results.report', compact('scope', 'options', 'report', 'unavailable', 'selectionReset', 'page', 'total'))->header('Cache-Control', 'private, no-store');
    }
}