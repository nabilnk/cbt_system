<?php

namespace App\Http\Controllers;

use App\Services\Exams\{ResultPublicationAccess, ResultPublicationService};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ExamResultReportController extends Controller
{
    public function __invoke(Request $request, ResultPublicationAccess $access, ResultPublicationService $service)
    {
        $access->requireRole($request->user(), 'admin');
        $scope = $request->validate([
            'period' => ['nullable', 'required_with:package,version', 'integer', 'min:1'],
            'package' => ['nullable', 'required_with:period,version', 'integer', 'min:1'],
            'version' => ['nullable', 'required_with:period,package', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $report = null;
        $page = (int) ($scope['page'] ?? 1);
        $total = 0;
        if (isset($scope['period'], $scope['package'], $scope['version'])) {
            try {
                $report = $service->report($request->user(), (int) $scope['period'], (int) $scope['package'], (int) $scope['version']);
            } catch (ValidationException|\LogicException $e) {
                return response()->view('results.report', ['scope'=>$scope, 'report'=>null, 'page'=>1, 'total'=>0, 'unavailable'=>true])->header('Cache-Control', 'private, no-store');
            }
            $total = count($report['rows']);
            $page = min($page, max(1, (int) ceil($total / 50)));
            $report['rows'] = array_slice($report['rows'], ($page - 1) * 50, 50);
        }
        return response()->view('results.report', compact('scope', 'report', 'page', 'total') + ['unavailable'=>false])->header('Cache-Control', 'private, no-store');
    }
}
