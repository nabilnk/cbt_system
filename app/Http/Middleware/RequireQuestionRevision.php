<?php

namespace App\Http\Middleware;

use App\Services\Questions\DraftRevision;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireQuestionRevision
{
    public static function applies(Request $request): bool
    {
        $name = $request->route()?->getName();
        foreach (['admin.questions.', 'teacher.questions.'] as $prefix) {
            if (is_string($name) && str_starts_with($name, $prefix)) {
                return in_array(substr($name, strlen($prefix)), [
                    'update', 'objective.update', 'written.update', 'rich.update',
                    'media.store', 'stimuli.store', 'stimulus.update', 'publish', 'revise',
                ], true);
            }
        }
        return false;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::applies($request)) { return $next($request); }
        $token = $request->isJson()
            ? $request->json()->get(DraftRevision::FIELD)
            : $request->request->get(DraftRevision::FIELD);
        abort_unless(is_string($token) && preg_match('/\A[1-9][0-9]{0,19}:[0-9]{1,19}\z/', $token),
            409, 'Muat ulang halaman soal sebelum menyimpan.');
        $request->attributes->set(DraftRevision::CONTEXT, [
            'question' => (int) $request->route('question'), 'token' => $token,
        ]);
        try { return $next($request); }
        finally { $request->attributes->remove(DraftRevision::CONTEXT); }
    }
}