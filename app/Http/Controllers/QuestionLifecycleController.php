<?php

namespace App\Http\Controllers;

use App\Models\QuestionMedia;
use App\Services\Questions\DraftRevision;
use App\Services\Questions\QuestionBankService;
use App\Services\Questions\QuestionPublicationService;
use App\Services\Questions\RichDocumentService;
use App\Services\Questions\RichQuestionService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuestionLifecycleController extends Controller
{
    public function __construct(private readonly QuestionBankService $bank,
        private readonly QuestionPublicationService $publication,
        private readonly RichQuestionService $rich,
        private readonly RichDocumentService $documents) {}

    private function prefix(Request $request): string
    { return $request->user()->isAdmin() ? 'admin.questions' : 'teacher.questions'; }

    public function publish(Request $request, int $question): RedirectResponse
    {
        $data = $request->validate(['version_id'=>['required','integer','min:1'],
            DraftRevision::FIELD=>['required','string','max:40']]);
        $this->publication->publish($request->user(),$question,(int)$data['version_id'],$data[DraftRevision::FIELD]);
        return redirect()->route($this->prefix($request).'.edit',$question)->with('success','Soal berhasil dipublikasikan.');
    }

    public function revise(Request $request, int $question): RedirectResponse
    {
        $data = $request->validate([DraftRevision::FIELD=>['required','string','max:40']]);
        $this->bank->revisePublished($request->user(),$question,$data[DraftRevision::FIELD]);
        return redirect()->route($this->prefix($request).'.edit',$question)->with('success','Draft revisi berhasil dibuat.');
    }

    public function index(Request $request, int $question): View
    {
        $q=$this->bank->find($request->user(),$question);
        return view('question-bank.versions',['question'=>$q,
            'versions'=>$q->versions()->orderByDesc('version_number')->paginate(10),
            'routePrefix'=>$this->prefix($request)]);
    }

    public function show(Request $request, int $question, int $version): View
    {
        $q=$this->bank->find($request->user(),$question);
        $v=$q->versions()->findOrFail($version);
        $prefix=$this->prefix($request);
        $url=fn(int $id)=>route($prefix.'.versions.media', ['question'=>$q->id,'version'=>$v->id,'media'=>$id]);
        $preview=[];
        foreach (RichQuestionService::fields($v) as $field=>$plain) {
            $source=$this->rich->source($v,$field,$plain);
            $preview[$field]=$source===null ? $this->documents->literal($plain) : $this->documents->render($source,$url);
        }
        $stimulus=$v->stimulus;
        $stimulusHtml=$stimulus===null ? null : ($stimulus->rich_source===null
            ? $this->documents->literal($stimulus->content) : $this->documents->render($stimulus->rich_source,$url));
        return view($request->boolean('panel')?'question-bank.version-content':'question-bank.version-detail',['question'=>$q,'version'=>$v,'routePrefix'=>$prefix,
            'preview'=>$preview,'stimulus'=>$stimulus,'stimulusHtml'=>$stimulusHtml]);
    }

    public function media(Request $request, int $question, int $version, int $media): StreamedResponse
    {
        $q=$this->bank->find($request->user(),$question);
        $v=$q->versions()->findOrFail($version);
        $file=QuestionMedia::query()->where('school_id',$q->school_id)->where('subject_id',$q->subject_id)->findOrFail($media);
        $allowed=false;
        if ((int)$file->origin_question_id===(int)$q->id) {
            foreach (RichQuestionService::fields($v) as $field=>$plain) {
                $source=$this->rich->source($v,$field,$plain);
                if ($source!==null && in_array($media,$this->documents->parse($source)['media_ids'],true)) { $allowed=true; break; }
            }
        }
        if (! $allowed && $v->stimulus?->rich_source!==null) {
            $allowed=in_array($media,$this->documents->parse($v->stimulus->rich_source)['media_ids'],true);
        }
        abort_unless($allowed && in_array($file->mime,['image/png','image/jpeg'],true),404);
        $disk=Storage::disk('question_media');
        abort_unless($disk->exists($file->path),404);
        return $disk->response($file->path,$file->mime==='image/png'?'question.png':'question.jpg',[
            'Content-Type'=>$file->mime,'X-Content-Type-Options'=>'nosniff',
            'Cache-Control'=>'private, no-store, max-age=0','Content-Security-Policy'=>"default-src 'none'; sandbox",
        ],'inline');
    }
}