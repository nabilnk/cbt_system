<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Exams\{ExamAdmissionService,ExamRecoveryService};
use Illuminate\Http\{Request,RedirectResponse};
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StudentRecoveryController extends Controller
{
    public function show(Request $request,int $session,ExamAdmissionService $admission,ExamRecoveryService $recovery): View|RedirectResponse
    {
        $record=$admission->detail($request->user(),$session,$request->session()->getId());
        if ($record['admission']==='authorized') return redirect()->route('student.exam-sessions.preparation',$session);
        abort_unless($record['admission']==='other_browser',403);
        try {
            return view('student.exam-sessions.recovery',['record'=>$record,'requests'=>$recovery->studentHistory(
                $request->user(),$session,$request->session()->getId(),$request->userAgent())]);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) throw $e;
            return redirect()->route('student.exam-sessions.show',$session)->withErrors($e->errors());
        }
    }
    public function store(Request $request,int $session,ExamRecoveryService $recovery): RedirectResponse
    {
        try {
            $recovery->request($request->user(),$session,$request->session()->getId(),$request->userAgent(),$request->all());
        } catch (ValidationException $e) {
            if ($request->expectsJson()) throw $e;
            return redirect()->route('student.exam-sessions.recovery',$session)->withErrors($e->errors());
        }
        return redirect()->route('student.exam-sessions.recovery',$session)->with('success','Permintaan pemulihan tercatat. Tunjukkan referensi kepada pengawas.');
    }
}