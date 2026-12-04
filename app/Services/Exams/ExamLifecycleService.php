<?php
namespace App\Services\Exams;

use App\Models\{ExamPackage,ExamPeriod,ExamVersion,User};
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ExamLifecycleService
{
    public function __construct(private readonly ExamFoundationService $foundation,
        private readonly ExamReadinessService $readiness) {}

    private function request(array $input): array
    {
        $unknown=array_diff(array_keys($input),['version_id','draft_revision','confirm','_token','_method']);
        if ($unknown!==[]) throw ValidationException::withMessages(array_fill_keys($unknown,'Field tidak dapat diubah.'));
        return Validator::make($input,['version_id'=>['required','integer','min:1'],
            'draft_revision'=>['required','integer','min:0'],'confirm'=>['accepted']])->validate();
    }
    public function publish(User $actor,int $id,array $input): ExamPackage
    {
        $data=$this->request($input);
        return $this->foundation->mutateDraft($actor,$id,$data,
            function(User $actor,ExamPackage $package,ExamVersion $version,ExamPeriod $period){
                $this->readiness->validate($actor,$package,$version);
                $version->status='published'; $version->published_at=now('UTC');
                // mutateDraft saves and increments draft_revision; any prior session plan becomes stale.
            });
    }
    public function revise(User $actor,int $id,array $input): ExamPackage
    { return $this->foundation->revisePublished($actor,$id,$this->request($input)); }
}