<?php
namespace App\Http\Controllers\Student;
use App\Http\Controllers\Controller;
use App\Services\Exams\ExamSecurityService;
use Illuminate\Http\{Request,JsonResponse};
class StudentExamSecurityController extends Controller
{
    public function report(Request $r,int $session,ExamSecurityService $service): JsonResponse
    { return response()->json($service->report($r->user(),$session,$r->session()->getId(),$r->userAgent(),$r->all())); }
}