<?php
namespace App\Http\Controllers\Student;
use App\Http\Controllers\Controller;
use App\Services\Exams\{MainExamEngineService,ExamSubmissionService};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Http\{Request,RedirectResponse,JsonResponse};
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
class MainExamEngineController extends Controller
{
    public function show(Request $r,MainExamEngineService $engine,int $session,?int $position=null): View|RedirectResponse
    {
        try {
            return view('student.exam-sessions.main',['record'=>$engine->show($r->user(),$session,$r->session()->getId(),$r->userAgent(),$position)]);
        } catch (HttpExceptionInterface|ValidationException $e) {
            if ($r->expectsJson() || ($e instanceof HttpExceptionInterface && $e->getStatusCode()!==409)) throw $e;
            $progress=app(ExamSubmissionService::class)->progress($r->user(),$session,$r->session()->getId(),$r->userAgent());
            $terminal=collect($progress['exams'])->contains(fn($exam)=>in_array($exam['status'],['submitted','auto_submitted'],true));
            if (!$progress['open'] || ($terminal && ($progress['current']['status']??null)!=='in_progress'))
                return redirect()->route('student.exam-sessions.completion',$session);
            throw $e;
        }
    }
    public function start(Request $r,int $session,MainExamEngineService $engine): RedirectResponse
    {
        $engine->start($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all());
        return redirect()->route('student.exam-sessions.main',$session);
    }
    public function fragment(Request $r, MainExamEngineService $engine, int $session, ?int $position = null): JsonResponse
    {
        abort_if($position === null, 404);
        $record = $engine->show($r->user(), $session, $r->session()->getId(), $r->userAgent(), $position);
        abort_if($record['security']['blocked'], 423);
        abort_if($record['expired'] || $record['question'] === null, 409);
        return response()->json([
            'attempt_id'=>$record['attempt_id'], 'revision'=>$record['revision'], 'position'=>$record['position'],
            'epoch'=>$record['security']['epoch'], 'type'=>$record['question']['type'],
            'endpoint'=>route('student.exam-sessions.main.sync',[$session,$position]),
            'html'=>view('student.exam-sessions.main-question', compact('record'))->render(),
        ])->header('Cache-Control','private, no-store');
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
