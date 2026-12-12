<?php

namespace App\Http\Controllers;

use App\Services\Exams\{ResultPublicationAccess, ResultPublicationService};
use Illuminate\Http\Request;
use App\Services\Exams\ResultScopeOptions;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class ResultPublicationController extends Controller
{
    public function close(Request $request, \App\Services\Exams\ScoringCohortClosure $closure)
    {
        $request->validate(['confirm'=>['accepted']]);
        $scope = $this->scope($request);
        $closure->close($request->user(),(int)$scope['period'],(int)$scope['package'],(int)$scope['version']);
        return redirect()->route('results.publication.form',$scope)->with('status','Kelompok penilaian ditutup.');
    }

    public function form(
        Request $request,
        ResultPublicationAccess $access,
        ResultScopeOptions $options
    ) {
        $access->requireRole($request->user(), 'admin');

        $input = $request->validate([
            'period' => ['nullable', 'integer', 'min:1'],
            'package' => ['nullable', 'integer', 'min:1'],
            'version' => ['nullable', 'integer', 'min:1'],
        ]);

        $rows = $options->forAdmin($request->user());

        $scope = $options->normalize($input, $rows);

        $chosen = null;

        if (isset($scope['period'], $scope['package'], $scope['version'])) {
            $chosen = collect($rows)->first(
                fn($row) =>
                    (int) $row['period'] === $scope['period']
                    && (int) $row['package'] === $scope['package']
                    && (int) $row['version'] === $scope['version']
            );
        }

        $configured = $chosen ? \App\Models\ExamVersion::query()->where('school_id',$request->user()->school_id)
            ->findOrFail($chosen['version']) : null;
        return response()->view('results.publication', [
            'preview' => null,
            'scope' => $scope,
            'options' => $rows,
            'chosen' => $chosen,
            'publicationMode' => $configured?->exam_config['publication_mode'] ?? 'manual',
            'cohortClosed' => $configured && app(\App\Services\Exams\ScoringCohortClosure::class)
                ->records($request->user()->school_id,[$configured->id])->exists(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function scope(Request $request): array
    {
        return $request->validate([
            'period' => ['required', 'integer', 'min:1'],
            'package' => ['required', 'integer', 'min:1'],
            'version' => ['required', 'integer', 'min:1']
        ]);
    }

    public function preview(
        Request $request,
        ResultPublicationService $service,
        ResultPublicationAccess $access,
        ResultScopeOptions $options
    ) {
        $access->requireRole($request->user(), 'admin');

        $s = $this->scope($request);

        try {
            $p = $service->preview(
                $request->user(),
                (int) $s['period'],
                (int) $s['package'],
                (int) $s['version']
            );
        } catch (\LogicException $e) {
            throw ValidationException::withMessages([
                'publication' => 'Hasil memerlukan peninjauan.',
            ]);
        }

        $rows = $options->forAdmin($request->user());

        $scope = $options->normalize($s, $rows);

        $chosen = null;

        if (isset($scope['period'], $scope['package'], $scope['version'])) {
            $chosen = collect($rows)->first(
                fn($row) =>
                    (int) $row['period'] === $scope['period']
                    && (int) $row['package'] === $scope['package']
                    && (int) $row['version'] === $scope['version']
            );
        }

        abort_if($chosen === null, 404);

        return response()->view('results.publication', [
            'preview' => $p,
            'scope' => $scope,
            'options' => $rows,
            'chosen' => $chosen,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function publish(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
    {
        $access->requireRole($request->user(), 'admin');
        $s = $this->scope($request);
        $v = $request->validate(['fingerprint' => ['required', 'regex:/^[a-f0-9]{64}$/D'], 'confirm' => ['accepted'], 'previous_id' => ['nullable', 'integer', 'min:1'], 'reason' => ['nullable', 'string', 'min:5', 'max:500']]);
        try {
            $service->publish($request->user(), (int) $s['period'], (int) $s['package'], (int) $s['version'], $v['fingerprint'], isset($v['previous_id']) ? (int) $v['previous_id'] : null, $v['reason'] ?? null);
        } catch (\LogicException $e) {
            throw ValidationException::withMessages(['publication' => 'Hasil memerlukan peninjauan.']);
        }
        return redirect()->route('results.publication.form', $s)->with('status', 'Hasil ujian berhasil dipublikasikan.');
    }

    public function recalculate(Request $request, ResultPublicationService $service, ResultPublicationAccess $access)
    {
        $access->requireRole($request->user(), 'admin');
        $s = $this->scope($request);
        $request->validate(['confirm' => ['accepted']]);
        try {
            $service->recalculate($request->user(), (int) $s['period'], (int) $s['package'], (int) $s['version']);
        } catch (\LogicException $e) {
            throw ValidationException::withMessages(['publication' => 'Hasil memerlukan peninjauan.']);
        }
        return redirect()->route('results.publication.form', $s)->with('status', 'Penghitungan ulang selesai. Periksa kesiapan sebelum publikasi.');
    }

    public function history(Request $request, ResultPublicationService $service, ResultPublicationAccess $access, ResultScopeOptions $options)
    {
        $access->requireRole($request->user(), 'admin');
        $s = $this->scope($request);
        try {
            $history = $service->history($request->user(), (int) $s['period'], (int) $s['package'], (int) $s['version']);
        } catch (\LogicException $e) {
            throw ValidationException::withMessages(['publication' => 'Hasil memerlukan peninjauan.']);
        }
        $ids = collect($history)->flatMap(fn($entry) => $entry['results']->pluck('student_id'))
            ->merge(collect($history)->pluck('published_by'))->unique()->values();
        $names = User::query()->where('school_id', $request->user()->school_id)
            ->whereIn('id', $ids)->pluck('name', 'id');
        return response()->view('results.history', [
            'history' => $history,
            'scope' => $s,
            'options' => $options->forAdmin($request->user()),
            'names' => $names
        ])->header('Cache-Control', 'private, no-store');
    }

    public function student(Request $request, int $attempt, ResultPublicationService $service)
    {
        try {
            $result = $service->studentResult($request->user(), $attempt);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            if ($e->getStatusCode() !== 404 || $request->expectsJson()) {
                throw $e;
            }

            return response()->view('results.student-unavailable', [], 404)
                ->header('Cache-Control', 'private, no-store');
        }

        if ($request->expectsJson()) {
            return response()->json($result)->header('Cache-Control','private, no-store');
        }
        return response()->view('results.student', ['result' => $result])
            ->header('Cache-Control', 'private, no-store');
    }
}
