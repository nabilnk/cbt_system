<?php
namespace App\Http\Controllers\Student;
use App\Http\Controllers\Controller;
use App\Services\Exams\ExamSubmissionService;
use Illuminate\Http\{Request,JsonResponse,RedirectResponse};
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;
class ExamSubmissionController extends Controller
{
    public function submit(Request $r,int $session,ExamSubmissionService $service): JsonResponse|RedirectResponse
    {
        try { $ack=$service->submit($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all()); }
        catch(ValidationException $e){
            if($r->expectsJson()) throw $e;
            return redirect()->route('student.exam-sessions.completion',$session)->withErrors($e->errors());
        }
        $url=route('student.exam-sessions.completion',$session);
        return $r->expectsJson()?response()->json($ack+['redirect_url'=>$url]):redirect()->to($url);
    }
    public function completion(Request $r,int $session,ExamSubmissionService $service): View
    {
        return view('student.exam-sessions.completion',['record'=>$service->progress($r->user(),$session,$r->session()->getId(),$r->userAgent())]);
    }
}