<?php

namespace App\Http\Controllers;

use App\Services\Exams\{ResultPublicationAccess, ResultPublicationService};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ResultPublicationController extends Controller
{
    public function form(Request $request, ResultPublicationAccess $access)
    {
        $access->requireRole($request->user(),'admin');
        return response()->view('results.publication',['preview'=>null,'scope'=>null])->header('Cache-Control','private, no-store');
    }

    private function scope(Request $request): array
    {
        return $request->validate(['period'=>['required','integer','min:1'],
            'package'=>['required','integer','min:1'],'version'=>['required','integer','min:1']]);
    }

    public function preview(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
    {
        $access->requireRole($request->user(),'admin');
        $s = $this->scope($request);
        try {
            $p = $service->preview($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version']);
        } catch (\LogicException $e) {
            throw ValidationException::withMessages(['publication'=>'Hasil memerlukan peninjauan.']);
        }
        return response()->view('results.publication',['preview'=>$p,'scope'=>$s])->header('Cache-Control','private, no-store');
    }

    public function publish(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
    {
        $access->requireRole($request->user(),'admin');
        $s = $this->scope($request);
        $v = $request->validate(['fingerprint'=>['required','regex:/^[a-f0-9]{64}$/D'],'confirm'=>['accepted'],'previous_id'=>['nullable','integer','min:1'],'reason'=>['nullable','string','min:5','max:500']]);
        try {
            $service->publish($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version'],$v['fingerprint'],isset($v['previous_id']) ? (int)$v['previous_id'] : null,$v['reason'] ?? null);
        } catch (\LogicException $e) {
            throw ValidationException::withMessages(['publication'=>'Hasil memerlukan peninjauan.']);
        }
        return redirect()->route('results.publication.form')->with('status','Hasil ujian berhasil dipublikasikan.');
    }

    public function recalculate(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
    {
        $access->requireRole($request->user(),'admin');
        $s = $this->scope($request);
        $request->validate(['confirm'=>['accepted']]);
        try {
            $service->recalculate($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version']);
        } catch (\LogicException $e) {
            throw ValidationException::withMessages(['publication'=>'Hasil memerlukan peninjauan.']);
        }
        return redirect()->route('results.publication.form')->with('status','Penghitungan ulang selesai. Periksa kesiapan sebelum publikasi.');
    }

    public function history(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
    {
        $access->requireRole($request->user(),'admin');
        $s = $this->scope($request);
        try {
            $history = $service->history($request->user(),(int)$s['period'],(int)$s['package'],(int)$s['version']);
        } catch (\LogicException $e) {
            throw ValidationException::withMessages(['publication'=>'Hasil memerlukan peninjauan.']);
        }
        return response()->view('results.history',['history'=>$history])->header('Cache-Control','private, no-store');
    }

    public function student(Request $request,int $attempt,ResultPublicationService $service)
    {
        $result = $service->studentResult($request->user(),$attempt);
        return response()->view('results.student',['result'=>$result])->header('Cache-Control','private, no-store');
    }
}