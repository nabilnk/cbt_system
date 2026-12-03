<?php

namespace Tests\Support;

use App\Http\Middleware\RequireQuestionRevision;
use App\Models\QuestionVersion;
use App\Services\Questions\DraftRevision;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LegacyQuestionRevisionMiddleware extends RequireQuestionRevision
{
    public function handle(Request $request, Closure $next): Response
    {
        if (self::applies($request) && ! $request->has(DraftRevision::FIELD)) {
            // Test fixture only: read latest token even for unauthorized test requests.
            // The real controller/service must still reject unauthorized users.
            $version=QuestionVersion::query()->where('question_id',(int)$request->route('question'))
                ->orderByDesc('version_number')->first();
            $bag=$request->isJson() ? $request->json() : $request->request;
            $bag->set(DraftRevision::FIELD,$version ? DraftRevision::token($version) : '1:0');
        }
        return parent::handle($request,$next);
    }
}