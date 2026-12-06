<?php
namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\Exams\ExamMonitoringService;
use Illuminate\Http\{Request, JsonResponse};
use Illuminate\View\View;

class ExamMonitoringController extends Controller
{
    private function prefix(Request $r): string
    { return $r->user()->isAdmin()?'admin.exam-monitoring.':'teacher.exam-monitoring.'; }

    private function snapshot(Request $r,int $session,ExamMonitoringService $service): array
    {
        $data=$r->validate(['page'=>['sometimes','integer','min:1','max:1000']]);
        $out=$service->snapshot($r->user(),$session,(int)($data['page']??1));
        foreach($out['rows'] as &$row) $row['detail_url']=route($this->prefix($r).'participant',[$session,$row['student_id']]);
        unset($row);
        return $out;
    }

    public function index(Request $r,ExamMonitoringService $service): View
    { return view('staff.exam-monitoring.index',$service->listing($r->user())+['prefix'=>$this->prefix($r)]); }

    public function show(Request $r,int $session,ExamMonitoringService $service): View
    { return view('staff.exam-monitoring.show',['snapshot'=>$this->snapshot($r,$session,$service),'prefix'=>$this->prefix($r),'labels'=>ExamMonitoringService::LABELS]); }

    public function poll(Request $r,int $session,ExamMonitoringService $service): JsonResponse
    { return response()->json($this->snapshot($r,$session,$service))->header('Cache-Control','private, no-store, max-age=0'); }

    public function participant(Request $r,int $session,int $student,ExamMonitoringService $service): View
    {
        return view('staff.exam-monitoring.participant',$service->participant($r->user(),$session,$student)+[
            'prefix'=>$this->prefix($r),'securityPrefix'=>$r->user()->isAdmin()?'admin.exam-security.':'teacher.exam-security.']);
    }
}