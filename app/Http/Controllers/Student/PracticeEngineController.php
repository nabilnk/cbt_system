<?php
namespace App\Http\Controllers\Student;
use App\Http\Controllers\Controller;
use App\Services\Exams\PracticeEngineService;
use Illuminate\Http\{Request,RedirectResponse};
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
class PracticeEngineController extends Controller
{
    public function show(Request $r,int $session,PracticeEngineService $engine): View|RedirectResponse
    {
        try {
            $record=$engine->show($r->user(),$session,$r->session()->getId(),$r->userAgent());
            if ($record['status']==='in_progress') return redirect()->route('student.exam-sessions.main',$session);
            return view('student.exam-sessions.practice',['record'=>$record]);
        }
        catch (ValidationException $e) { if ($r->expectsJson()) throw $e; return redirect()->route('student.exam-sessions.show',$session)->withErrors($e->errors()); }
    }
    public function start(Request $r,int $session,PracticeEngineService $engine): RedirectResponse
    {
        $engine->start($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all());
        return redirect()->route('student.exam-sessions.practice',$session);
    }
    public function answer(Request $r,int $session,int $question,PracticeEngineService $engine): RedirectResponse
    {
        $engine->save($r->user(),$session,$question,$r->session()->getId(),$r->userAgent(),$r->all());
        return redirect()->route('student.exam-sessions.practice',$session)->with('success','Jawaban latihan tersimpan.');
    }
    public function finish(Request $r,int $session,PracticeEngineService $engine): RedirectResponse
    {
        $engine->finish($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all());
        return redirect()->route('student.exam-sessions.practice',$session);
    }
    public function media(Request $r,int $session,int $question,int $media,PracticeEngineService $engine): StreamedResponse
    { return $engine->media($r->user(),$session,$question,$media,$r->session()->getId(),$r->userAgent()); }
}