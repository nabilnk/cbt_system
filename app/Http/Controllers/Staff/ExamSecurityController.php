<?php
namespace App\Http\Controllers\Staff;
use App\Http\Controllers\Controller;
use App\Services\Exams\ExamSecurityService;
use Illuminate\Http\{Request, RedirectResponse};
use Illuminate\View\View;

class ExamSecurityController extends Controller
{
    private function prefix(Request $r): string
    {
        return $r->user()->isAdmin() ? 'admin.exam-security.' : 'teacher.exam-security.';
    }
    public function index(Request $r, ExamSecurityService $service): View
    {
        return view('staff.exam-security.index', $service->listing($r->user()) + ['prefix' => $this->prefix($r)]);
    }
    public function show(Request $r, int $attempt, ExamSecurityService $service): View
    {
        return view('staff.exam-security.show', $service->history($r->user(), $attempt) + ['prefix' => $this->prefix($r)]);
    }
    public function block(Request $r, int $attempt, ExamSecurityService $service): RedirectResponse
    {
        $service->manualBlock($r->user(), $attempt, $r->all());
        return redirect()->route($this->prefix($r) . 'show', $attempt)->with('success', 'Akses ujian diblokir. Waktu tetap berjalan.');
    }
    public function extend(Request $r, int $attempt, ExamSecurityService $service): RedirectResponse
    {
        $service->extend($r->user(), $attempt, $r->all());
        return redirect()->route($this->prefix($r) . 'show', $attempt)->with('success', 'Tambahan waktu tercatat.');
    }
    public function unblock(Request $r, int $attempt, ExamSecurityService $service): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $service->unblock($r->user(), $attempt, $r->all());
        if ($r->expectsJson() && $r->header('X-CBT-Monitoring') === '1') {
            return response()->json(['message'=>'Akses ujian dibuka kembali. Waktu ujian tetap berjalan.']);
        }
        return redirect()->route($this->prefix($r) . 'show', $attempt)->with('success', 'Akses ujian dibuka kembali. Waktu ujian tetap berjalan.');
    }
}