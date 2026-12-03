<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Exams\ExamFoundationService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ExamPackageController extends Controller
{
    public function __construct(private readonly ExamFoundationService $exams) {}

    public function index(Request $request): View
    {
        $actor = $request->user();
        $filters = $request->validate(['q'=>['nullable','string','max:150'], 'period_id'=>['nullable','integer','min:1']]);
        $q = trim($filters['q'] ?? '');
        $periodId = $filters['period_id'] ?? null;
        $periods = $this->exams->periods($actor)->orderByDesc('starts_on')->get();
        $records = $this->exams->packages($actor)->with(['period','subject','latestVersion'])
            ->when($periodId !== null, fn ($builder) => $builder->where('exam_period_id', $periodId))
            ->when($q !== '', fn ($builder) => $builder->whereHas('latestVersion', fn ($v) => $v->where('title','like','%'.$q.'%')))
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate(15)->withQueryString();
        return view('admin.exam-packages.index', compact('records','periods','periodId','q'));
    }

    public function create(Request $request): View
    {
        $actor = $request->user();
        $periods = $this->exams->periods($actor)->whereNull('archived_at')->orderByDesc('starts_on')->get();
        $subjects = $this->exams->subjects($actor)->orderBy('name')->get();
        $package = null;
        $version = null;
        return view('admin.exam-packages.form', compact('periods','subjects','package','version'));
    }

    public function store(Request $request): RedirectResponse
    {
        $package = $this->exams->createPackage($request->user(), $request->all());
        return redirect()->route('admin.exam-packages.edit', $package->id)->with('success','Draft paket ujian berhasil dibuat.');
    }

    public function edit(Request $request, int $package): View
    {
        $package = $this->exams->packages($request->user())->with(['period','subject','latestVersion'])->findOrFail($package);
        $version = $package->latestVersion;
        abort_unless($version, 404);
        return view('admin.exam-packages.form', compact('package','version'));
    }

    public function update(Request $request, int $package): RedirectResponse
    {
        $this->exams->updatePackage($request->user(), $package, $request->all());
        return redirect()->route('admin.exam-packages.edit', $package)->with('success','Informasi paket ujian berhasil disimpan.');
    }
}