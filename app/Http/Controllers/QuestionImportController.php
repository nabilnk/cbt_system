<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Questions\QuestionBankService;
use App\Services\Questions\QuestionImportService;
use App\Services\Questions\QuestionImportTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuestionImportController extends Controller
{
    private function prefix(User $actor): string { return $actor->isAdmin() ? 'admin.questions' : 'teacher.questions'; }

    public function index(Request $request, QuestionBankService $bank)
    {
        $actor = $request->user();
        $subjects = $bank->availableSubjects($actor)->orderBy('name')->get();
        $history = DB::table('question_imports as i')
            ->join('subjects as s', function ($join) { $join->on('s.id','=','i.subject_id')->on('s.school_id','=','i.school_id'); })
            ->join('users as u', function ($join) { $join->on('u.id','=','i.actor_id')->on('u.school_id','=','i.school_id'); })
            ->where('i.school_id',$actor->school_id)
            ->select('i.id','i.format','i.question_count','i.created_at','s.name as subject_name','u.name as actor_name');
        if ($actor->isTeacher()) {
            $history->where('i.actor_id',$actor->id)->whereIn('i.subject_id',$bank->availableSubjects($actor)->select('id'));
        }
        return view('question-bank.import.index', [
            'subjects'=>$subjects,'history'=>$history->orderByDesc('i.id')->paginate(10), 'routePrefix'=>$this->prefix($actor),
        ]);
    }

    public function template(Request $request, string $format, QuestionBankService $bank, QuestionImportTemplate $templates)
    {
        // Role middleware plus service authorization.
        $bank->availableSubjects($request->user());
        abort_unless(in_array($format,['xlsx','docx'],true),404);
        $variant = $request->query('versi');
        abort_unless(in_array($variant, [null, 'lanjutan', 'kosong'], true), 404);
        $bytes = match ([$format, $variant]) {
            ['xlsx', 'lanjutan'] => $templates->xlsx(),
            ['docx', 'lanjutan'] => $templates->docx(),
            ['docx', 'kosong'] => $templates->teacherDocx([]),
            default => $format === 'xlsx' ? $templates->teacherXlsx() : $templates->teacherDocx(),
        };
        $mime = $format==='xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        return response($bytes,200,['Content-Type'=>$mime,'Content-Disposition'=>'attachment; filename="template-bank-soal.'.$format.'"',
            'Cache-Control'=>'private, no-store, max-age=0','X-Content-Type-Options'=>'nosniff']);
    }

    public function preview(Request $request, QuestionImportService $imports, QuestionBankService $bank)
    {
        $actor=$request->user(); $prefix=$this->prefix($actor);
        try {
            $data=$request->validate(['subject_id'=>['required','integer','min:1'],
                'file'=>['required','file','max:5120','extensions:xlsx,docx']]);
            $result=$imports->preview($actor,$request->session()->getId(),(int)$data['subject_id'],$data['file']);
        } catch (ValidationException $e) {
            return redirect()->route($prefix.'.import.index')->withErrors($e->errors());
        }
        $subject=$bank->availableSubjects($actor)->findOrFail($result['subjectId']);
        return response()->view('question-bank.import.preview',$result+['routePrefix'=>$prefix,'subject'=>$subject])
            ->header('Cache-Control','private, no-store, max-age=0');
    }

    public function commit(Request $request, QuestionImportService $imports)
    {
        $actor=$request->user(); $prefix=$this->prefix($actor);
        try {
            $data=$request->validate(['token'=>['required','uuid'],'subject_id'=>['missing'],'school_id'=>['missing'],
                'rows'=>['missing'],'records'=>['missing'],'file'=>['missing']]);
            $count=$imports->commit($actor,$request->session()->getId(),$data['token']);
        } catch (ValidationException $e) {
            return redirect()->route($prefix.'.import.index')->withErrors($e->errors());
        }
        return redirect()->route($prefix.'.import.index')->with('success', "$count draft soal berhasil diimpor.");
    }
}
