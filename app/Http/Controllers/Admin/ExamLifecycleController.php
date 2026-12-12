<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Exams\{ExamFoundationService,ExamLifecycleService};
use Illuminate\Http\{Request,RedirectResponse};
use Illuminate\View\View;

class ExamLifecycleController extends Controller
{
    public function __construct(private readonly ExamFoundationService $foundation,
        private readonly ExamLifecycleService $lifecycle) {}
    public function publish(Request $request,int $package): RedirectResponse
    {
        $this->lifecycle->publish($request->user(),$package,$request->all());
        return redirect()->route('admin.exam-packages.edit',$package)->with('success','Paket ujian berhasil dipublikasikan.');
    }
    public function revise(Request $request,int $package): RedirectResponse
    {
        $this->lifecycle->revise($request->user(),$package,$request->all());
        return redirect()->route('admin.exam-packages.edit',$package)->with('success','Draft revisi berhasil dibuat.');
    }
    public function index(Request $request,int $package): View
    {
        $package=$this->foundation->packages($request->user())->with(['period','subject'])->findOrFail($package);
        $versions=$package->versions()->orderByDesc('version_number')->paginate(15);
        return view('admin.exam-packages.versions',compact('package','versions'));
    }
    public function show(Request $request,int $package,int $version): View
    {
        $package=$this->foundation->packages($request->user())->with(['period','subject'])->findOrFail($package);
        $version=$package->versions()->with(['targetClasses','questionAssignments.questionVersion.question',
            'practiceAssignments.questionVersion.question'])->findOrFail($version);
        return view($request->boolean('panel')?'admin.exam-packages.version-content':'admin.exam-packages.version',compact('package','version'));
    }
}