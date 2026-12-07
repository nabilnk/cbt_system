<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Exams\StudentResultIndexService;
use Illuminate\Http\Request;

final class StudentResultIndexController extends Controller
{
    public function __invoke(Request $request, StudentResultIndexService $service)
    {
        return response()->view('results.student-index', [
            'records' => $service->list($request->user()),
        ])->header('Cache-Control', 'private, no-store');
    }
}