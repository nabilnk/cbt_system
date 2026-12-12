<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\Exams\ExamRecoveryService;
use Illuminate\Http\{Request,RedirectResponse,JsonResponse};
use Illuminate\View\View;

class ExamRecoveryController extends Controller
{
    private function prefix(Request $request): string
    { return $request->user()->isAdmin()?'admin.exam-recoveries.':'teacher.exam-recoveries.'; }
    public function index(Request $request,ExamRecoveryService $recovery): View
    {
        return view('staff.exam-recoveries.index',['records'=>$recovery->listing($request->user()),'prefix'=>$this->prefix($request)]);
    }
    public function approve(Request $request,int $recovery,ExamRecoveryService $service): RedirectResponse|JsonResponse
    {
        $service->decide($request->user(),$recovery,$request->all(),true);
        if ($request->expectsJson() && $request->header('X-CBT-Monitoring') === '1') {
            return response()->json(['message'=>'Akses browser berhasil dipindahkan.']);
        }
        return redirect()->route($this->prefix($request).'index')->with('success','Akses browser berhasil dipindahkan.');
    }
    public function reject(Request $request,int $recovery,ExamRecoveryService $service): RedirectResponse|JsonResponse
    {
        $service->decide($request->user(),$recovery,$request->all(),false);
        if ($request->expectsJson() && $request->header('X-CBT-Monitoring') === '1') {
            return response()->json(['message'=>'Permintaan pemulihan ditolak.']);
        }
        return redirect()->route($this->prefix($request).'index')->with('success','Permintaan pemulihan ditolak.');
    }
}