<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Exams\{ExamFoundationService, ExamSessionService};
use Illuminate\Http\{Request, RedirectResponse};
use Illuminate\View\View;

class ExamSessionController extends Controller
{
    public function __construct(private readonly ExamSessionService $sessions, private readonly ExamFoundationService $foundation)
    {
    }
    public function index(Request $request): View
    {
        $actor = $request->user();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'period_id' => ['nullable', 'integer', 'min:1'],
            'state' => ['nullable', 'in:draft,scheduled,cancelled']
        ]);
        $q = trim($filters['q'] ?? '');
        $periodId = $filters['period_id'] ?? null;
        $state = $filters['state'] ?? null;
        $periods = $this->foundation->periods($actor)->orderByDesc('starts_on')->get();
        $records = $this->sessions->sessions($actor)->with('period')->withCount(['exams', 'participants', 'supervisors'])
            ->when($periodId !== null, fn($b) => $b->where('exam_period_id', $periodId))
            ->when($state !== null, fn($b) => $b->where('status', $state))
            ->when($q !== '', fn($b) => $b->where(fn($w) => $w->where('name', 'like', '%' . $q . '%')->orWhere('code', 'like', '%' . $q . '%')))
            ->orderBy('starts_at')->orderBy('id')->paginate(15)->withQueryString();
        return view('admin.exam-sessions.index', compact('records', 'periods', 'periodId', 'state', 'q'));
    }
    public function create(Request $request): View
    {
        $actor = $request->user();
        $data = $request->validate(['period_id' => ['nullable', 'integer', 'min:1']]);
        $periods = $this->foundation->periods($actor)->whereNull('archived_at')->orderByDesc('starts_on')->get();
        $period = isset($data['period_id']) ? $this->foundation->periods($actor)->findOrFail((int) $data['period_id']) : null;
        $record = null;
        $choices = $period ? $this->sessions->choices($actor, $period) : ['versions' => collect(), 'classes' => collect(), 'teachers' => collect(), 'roster' => collect()];
        $timezone = $actor->school->timezone;
        return view('admin.exam-sessions.form', compact('record', 'period', 'periods', 'timezone') + $choices);
    }
    public function store(Request $request): RedirectResponse
    {
        $s = $this->sessions->save($request->user(), null, $request->all());
        return redirect()->route('admin.exam-sessions.edit', $s->id)->with('success', 'Rencana sesi berhasil disimpan.');
    }
    public function edit(Request $request, int $session): View
    {
        $record = $this->sessions->find($request->user(), $session);
        $period = $record->period;
        $periods = collect();
        $timezone = $record->timezone;
        $choices = $record->isDraft() || $record->status === 'scheduled'
            ? $this->sessions->choices($request->user(), $period)
            : ['versions' => collect(), 'classes' => collect(), 'teachers' => collect(), 'roster' => collect()];
        return view('admin.exam-sessions.form', compact('record', 'period', 'periods', 'timezone') + $choices);
    }
    public function update(Request $request, int $session): RedirectResponse
    {
        $this->sessions->save($request->user(), $session, $request->all());
        return redirect()->route('admin.exam-sessions.edit', $session)->with('success', 'Rencana sesi berhasil diperbarui.');
    }

    public function schedule(Request $request, int $session): RedirectResponse
    {
        $this->sessions->schedule($request->user(), $session, $request->all());
        return redirect()->route('admin.exam-sessions.edit', $session)->with('success', 'Jadwal sesi berhasil ditetapkan.');
    }
    public function cancel(Request $request, int $session): RedirectResponse
    {
        $this->sessions->cancel($request->user(), $session, $request->all());
        return redirect()->route('admin.exam-sessions.edit', $session)->with('success', 'Rencana sesi dibatalkan.');
    }
    public function issueToken(Request $request, int $session): View
    {
        $result = $this->sessions->issueToken($request->user(), $session, $request->all());
        // Do not put the plaintext token in flash, query string or persistent storage.
        return view('admin.exam-sessions.token', $result);
    }

    public function revealToken(Request $request, int $session): \Illuminate\Http\Response
    {
        return response()->view('admin.exam-sessions.token',$this->sessions->revealToken($request->user(),$session))
            ->header('Cache-Control','private, no-store, max-age=0');
    }

    public function enroll(Request $request, int $session): RedirectResponse|\Illuminate\Http\Response
    {
        $data = $request->validate([
            'student_id'=>['nullable','integer','min:1','required_without:name'],
            'name'=>['nullable','string','max:255'], 'participant_number'=>['nullable','string','max:40'],
            'nisn'=>['nullable','string'], 'school_class_id'=>['nullable','integer','min:1'], 'gender'=>['nullable','in:L,P'],
        ]);
        $credentials = $this->sessions->enroll($request->user(), $session, $data);
        if ($credentials !== null) {
            return response()->view('admin.students.credentials', $credentials)
                ->header('Cache-Control','private, no-store, max-age=0');
        }
        return redirect()->route('admin.exam-sessions.edit',$session)->with('success','Peserta ditambahkan.');
    }

    public function removeParticipant(Request $request, int $session, int $student): RedirectResponse
    {
        $data = $request->validate(['confirm'=>['accepted'], 'destination'=>['nullable','integer','min:1']]);
        $this->sessions->removeParticipant($request->user(),$session,$student,isset($data['destination']) ? (int) $data['destination'] : null);
        return redirect()->route('admin.exam-sessions.edit',$session)->with('success','Daftar peserta diperbarui.');
    }
}
