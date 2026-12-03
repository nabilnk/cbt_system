<?php

namespace App\Http\Controllers;

use App\Services\Questions\ObjectiveQuestionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ObjectiveQuestionController extends Controller
{
    public function update(
        Request $request,
        int $question,
        ObjectiveQuestionService $editor
    ): RedirectResponse {
        $actor = $request->user();

        $editor->save(
            $actor,
            $question,
            $request->all()
        );

        $prefix = $actor->isAdmin()
            ? 'admin.questions'
            : 'teacher.questions';

        return redirect()
            ->route($prefix.'.edit', $question)
            ->with(
                'success',
                'Isi soal dan kunci jawaban berhasil disimpan.'
            );
    }
}