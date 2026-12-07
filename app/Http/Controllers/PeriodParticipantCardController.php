<?php

namespace App\Http\Controllers;

use App\Services\Exams\PeriodParticipantCardService;
use Illuminate\Http\Request;

final class PeriodParticipantCardController extends Controller
{
    public function index(Request $request, PeriodParticipantCardService $service)
    {
        $role = $request->routeIs('admin.*') ? 'admin' : 'student';
        $input = $request->validate(['period_id' => ['nullable', 'integer', 'min:1']]);
        $periods = $service->periods($request->user(), $role);
        $periodId = isset($input['period_id']) ? (int) $input['period_id'] : null;
        $data = $periodId ? $service->cards($request->user(), $role, $periodId) : ['cards' => collect()];
        return response()->view('exam-cards.index', $data + compact('role', 'periods', 'periodId'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function print(Request $request, int $period, PeriodParticipantCardService $service)
    {
        $role = $request->routeIs('admin.*') ? 'admin' : 'student';
        $input = $request->validate(['student' => ['nullable', 'integer', 'min:1']]);
        abort_if($role === 'student' && isset($input['student']), 403);
        $data = $service->cards($request->user(), $role, $period, isset($input['student']) ? (int) $input['student'] : null);
        return response()->view('exam-cards.print', $data + compact('role'))
            ->header('Cache-Control', 'private, no-store');
    }
}