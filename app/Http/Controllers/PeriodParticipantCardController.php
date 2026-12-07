<?php

namespace App\Http\Controllers;

use App\Services\Exams\PeriodParticipantCardService;
use Illuminate\Http\Request;

final class PeriodParticipantCardController extends Controller
{
    public function index(Request $request, PeriodParticipantCardService $service)
    {
        $role = $request->routeIs('admin.*') ? 'admin' : 'student';
        $input = $request->validate(['period_id' => ['nullable', 'integer', 'min:1'], 'class_id' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000000']]);
        abort_if($role === 'student' && $request->has('class_id'), 403);
        $periods = $service->periods($request->user(), $role);
        $periodId = isset($input['period_id']) ? (int) $input['period_id'] : null;
        $classId = isset($input['class_id']) ? (int) $input['class_id'] : null;
        abort_if($classId !== null && $periodId === null, 422);
        $data = $periodId ? $service->listing($request->user(), $role, $periodId, $classId, (int) ($input['page'] ?? 1)) : ['cards' => null, 'classes' => collect()];
        return response()->view('exam-cards.index', $data + compact('role', 'periods', 'periodId', 'classId'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function print(Request $request, int $period, PeriodParticipantCardService $service)
    {
        $role = $request->routeIs('admin.*') ? 'admin' : 'student';
        abort_if($role === 'student' && ($request->has('student') || $request->has('class_id') || $request->has('batch')), 403);
        $input = $request->validate(['student' => ['nullable', 'integer', 'min:1'], 'class_id' => ['nullable', 'integer', 'min:1'], 'batch' => ['nullable', 'integer', 'min:1', 'max:1000000']]);
        $data = $service->cards($request->user(), $role, $period, isset($input['student']) ? (int) $input['student'] : null, isset($input['class_id']) ? (int) $input['class_id'] : null, (int) ($input['batch'] ?? 1));
        return response()->view('exam-cards.print', $data + compact('role'))->header('Cache-Control', 'private, no-store');
    }
}