<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Exams\ExamAttemptService;
use Illuminate\Http\{Request,RedirectResponse};
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ExamAttemptController extends Controller
{
    public function prepare(Request $request,int $session,ExamAttemptService $attempts): RedirectResponse
    {
        try {
            if (array_diff(array_keys($request->all()),['confirm','_token'])!==[]) {
                throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
            }
            Validator::make($request->all(),['confirm'=>['accepted']])->validate();
            $attempts->prepare($request->user(),$session,$request->session()->getId(),$request->userAgent());
        } catch (ValidationException $e) {
            if ($request->expectsJson()) throw $e;
            return redirect()->route('student.exam-sessions.preparation',$session)->withErrors($e->errors());
        }
        return redirect()->route('student.exam-sessions.attempt',$session);
    }
    public function show(Request $request,int $session,ExamAttemptService $attempts): View|RedirectResponse
    {
        try {
            $record=$attempts->show($request->user(),$session,$request->session()->getId(),$request->userAgent());
            if ($record['status']==='in_progress') return redirect()->route('student.exam-sessions.main',$session);
            if ($record['status']!=='prepared') return redirect()->route('student.exam-sessions.practice',$session);
            return view('student.exam-sessions.attempt',['record'=>$record]);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) throw $e;
            return redirect()->route('student.exam-sessions.show',$session)->withErrors($e->errors());
        }
    }
}