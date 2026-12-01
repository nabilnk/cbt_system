<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Services\Schools\LicenseService;
use App\Services\Students\StudentImportService;
use App\Services\Students\StudentService;
use App\Services\Students\StudentWorkbookService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class StudentImportController extends Controller
{
    private function school(Request $request): School
    {
        $school = $request->user()->school;

        Gate::authorize('manageMasterData', $school);

        return $school;
    }

    public function index(
        Request $request,
        StudentService $students,
        LicenseService $licenses
    ): View {
        $school = $this->school($request);

        return view('admin.students.import', [
            'classes' => $students
                ->activeClasses($school)
                ->orderBy('grade')
                ->orderBy('name')
                ->get(),

            'license' => $licenses->summary($school),
        ]);
    }

    public function template(
        Request $request,
        StudentWorkbookService $workbooks
    ): Response {
        $this->school($request);

        return $this->download(
            $workbooks->template(),
            'template-import-siswa.xlsx'
        );
    }

    public function preview(
        Request $request,
        StudentImportService $imports
    ): Response {
        $school = $this->school($request);

        $request->validate([
            'file' => [
                'required',
                'file',
                'extensions:xlsx',
                'mimes:xlsx',
                'max:2048',
            ],
        ]);

        $preview = $imports->preview(
            $school,
            $request->user(),
            $request->session()->getId(),
            $request->file('file')->getRealPath()
        );

        return response()
            ->view('admin.students.preview', $preview)
            ->header('Cache-Control', 'no-store');
    }

    public function commit(
        Request $request,
        StudentImportService $imports
    ): Response|RedirectResponse {
        $school = $this->school($request);

        try {
            $data = $request->validate([
                'token' => ['required', 'uuid'],
            ]);

            $contents = $imports->commit(
                $school,
                $request->user(),
                $request->session()->getId(),
                $data['token']
            );
        } catch (ValidationException $exception) {
            return redirect()
                ->route('admin.students.import.index')
                ->withErrors($exception->errors());
        }

        return $this->download(
            $contents,
            'kredensial-awal-siswa-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    private function download(
        string $contents,
        string $filename
    ): Response {
        return response($contents, 200, [
            'Content-Type' =>
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',

            'Content-Disposition' =>
                'attachment; filename="' . $filename . '"',

            'Cache-Control' => 'private, no-store',

            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}