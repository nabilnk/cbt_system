<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Exams\ExamAdmissionService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ExamAdmissionController extends Controller
{
    public function index(Request $request, ExamAdmissionService $admission): View
    {
        return view('student.exam-sessions.index', ['records' => $admission->listing($request->user())]);
    }

    public function show(Request $request, int $session, ExamAdmissionService $admission): View
    {
        return view('student.exam-sessions.show', [
            'record' => $admission->detail(
                $request->user(),
                $session,
                $request->session()->getId()
            )
        ]);
    }

    public function admit(Request $request, int $session, ExamAdmissionService $admission): RedirectResponse
    {
        try {
            if (array_diff(array_keys($request->all()), ['token', '_token']) !== []) {
                throw ValidationException::withMessages(['request' => 'Data permintaan tidak valid.']);
            }
            $admission->admit(
                $request->user(),
                $session,
                $request->session()->getId(),
                $request->input('token'),
                $request->userAgent()
            );
        } catch (ValidationException $e) {
            if ($request->expectsJson())
                throw $e;
            // Do NOT use withInput(): token must never be flashed to the session.
            return redirect()->route('student.exam-sessions.show', $session)->withErrors($e->errors());
        }
        return redirect()->route('student.exam-sessions.preparation', $session);
    }

    public function preparation(Request $request, int $session, ExamAdmissionService $admission): View|RedirectResponse
    {
        try {
            $record = $admission->preparation($request->user(), $session, $request->session()->getId(), $request->userAgent());
            if ($record['all_completed'] ?? false)
                return redirect()->route('student.exam-sessions.completion', $session);
            return view('student.exam-sessions.preparation', ['record' => $record]);
        } catch (ValidationException $e) {
            if ($request->expectsJson())
                throw $e;
            return redirect()->route('student.exam-sessions.show', $session)->withErrors($e->errors());
        }
    }
}