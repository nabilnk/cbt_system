<?php
namespace App\Http\Controllers\Student;
use App\Http\Controllers\Controller;
use App\Services\Exams\ExamHeartbeatService;
use Illuminate\Http\{Request,JsonResponse};
class StudentExamHeartbeatController extends Controller
{
    public function beat(Request $r,int $session,ExamHeartbeatService $service): JsonResponse
    {
        return response()->json($service->beat($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all()))
            ->header('Cache-Control','private, no-store, max-age=0');
    }
}