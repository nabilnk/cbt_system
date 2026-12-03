<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Services\Exams\ExamFoundationService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ExamPeriodController extends Controller
{
    public function __construct(private readonly ExamFoundationService $exams) {}

    public function index(Request $request): View
    {
        $data = $request->validate(['q' => ['nullable','string','max:150'],
            'state' => ['nullable','in:open,archived']]);
        $q = trim($data['q'] ?? '');
        $state = $data['state'] ?? 'open';
        $records = $this->exams->periods($request->user())
            ->with(['academicYear','semester'])->withCount('packages')
            ->when($q !== '', fn ($builder) => $builder->where(fn ($query) => $query
                ->where('name','like','%'.$q.'%')->orWhere('code','like','%'.$q.'%')))
            ->when($state === 'open', fn ($builder) => $builder->whereNull('archived_at'),
                fn ($builder) => $builder->whereNotNull('archived_at'))
            ->orderByDesc('starts_on')->orderByDesc('id')->paginate(15)->withQueryString();
        return view('admin.exam-periods.index', compact('records','q','state'));
    }

    public function create(Request $request): View
    {
        $actor = $request->user();
        $semesters = $this->exams->semesters($actor)->orderByDesc('starts_on')->get();
        $years = AcademicYear::query()->where('school_id', $actor->school_id)->pluck('label','id');
        $period = null;
        return view('admin.exam-periods.form', compact('period','semesters','years'));
    }

    public function store(Request $request): RedirectResponse
    {
        $period = $this->exams->createPeriod($request->user(), $request->all());
        return redirect()->route('admin.exam-periods.edit', $period->id)->with('success','Periode ujian berhasil dibuat.');
    }

    public function edit(Request $request, int $period): View
    {
        $period = $this->exams->periods($request->user())->with(['academicYear','semester'])->withCount('packages')->findOrFail($period);
        return view('admin.exam-periods.form', compact('period'));
    }

    public function update(Request $request, int $period): RedirectResponse
    {
        $this->exams->updatePeriod($request->user(), $period, $request->all());
        return redirect()->route('admin.exam-periods.edit', $period)->with('success','Periode ujian berhasil diperbarui.');
    }

    public function archive(Request $request, int $period): RedirectResponse
    {
        $this->exams->archivePeriod($request->user(), $period, $request->all());
        return redirect()->route('admin.exam-periods.index', ['state'=>'archived'])->with('success','Periode ujian berhasil diarsipkan.');
    }
}