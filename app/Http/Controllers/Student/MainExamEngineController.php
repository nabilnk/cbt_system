<?php
namespace App\Http\Controllers\Student;
use App\Http\Controllers\Controller;
use App\Services\Exams\MainExamEngineService;
use Illuminate\Http\{Request,RedirectResponse,JsonResponse};
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
class MainExamEngineController extends Controller
{
    public function show(Request $r,MainExamEngineService $engine,int $session,?int $position=null): View
    {
        return view('student.exam-sessions.main',['record'=>$engine->show($r->user(),$session,$r->session()->getId(),$r->userAgent(),$position)]);
    }
    public function start(Request $r,int $session,MainExamEngineService $engine): RedirectResponse
    {
        $engine->start($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all());
        return redirect()->route('student.exam-sessions.main',$session);
    }
    public function answer(Request $r,int $session,int $position,MainExamEngineService $engine): RedirectResponse
    {
        $result=$engine->save($r->user(),$session,$position,$r->session()->getId(),$r->userAgent(),$r->all());
        return redirect()->route('student.exam-sessions.main',[$session,$result['position']])->with('success','Jawaban tersimpan.');
    }
    public function sync(Request $r,int $session,int $position,MainExamEngineService $engine): JsonResponse
    {
        return response()->json($engine->sync($r->user(),$session,$position,$r->session()->getId(),$r->userAgent(),$r->all()));
    }
    public function media(Request $r,int $session,int $question,int $media,MainExamEngineService $engine): StreamedResponse
    { return $engine->media($r->user(),$session,$question,$media,$r->session()->getId(),$r->userAgent()); }
}