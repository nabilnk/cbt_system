<?php

namespace Tests\Support;

use App\Models\{School,User};
use App\Services\Exams\ResultPublicationService;
use Illuminate\Support\Facades\DB;

trait ResultPublicationCases
{
    private function publicationScope($a): array
    {
        return ['period'=>$this->period->id,'package'=>$this->package->id,'version'=>$a->exam_version_id];
    }

    public function test_publication_requires_finished_cohort_and_existing_score(): void
    {
        [$s,$a] = $this->regularReady();
        $scope = $this->publicationScope($a);
        $this->actingAs($this->admin)->postJson(route('results.publication.preview'),$scope)->assertUnprocessable();
        $this->travelTo($s->ends_at);
        $this->postJson(route('results.publication.preview'),$scope)->assertUnprocessable();
        $this->assertDatabaseCount('exam_result_publications',0);
        $this->assertDatabaseCount('exam_regular_scores',0);
    }

    public function test_publication_snapshot_and_idempotency(): void
    {
        [$s,$a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        $this->assertSame('created',$this->regularCalculate($a));
        $service = app(ResultPublicationService::class);
        $scope = $this->publicationScope($a);
        $p = $service->preview($this->admin,...$scope);
        $this->assertSame(1,$p['count']);
        $data = $scope+['fingerprint'=>$p['fingerprint'],'confirm'=>1];
        $this->actingAs($this->admin)->postJson(route('results.publication.publish'),$data)->assertRedirect();
        $this->postJson(route('results.publication.publish'),$data)->assertRedirect();
        $this->assertDatabaseCount('exam_result_publications',1);
        $this->assertDatabaseCount('exam_published_results',1);
        $this->assertDatabaseCount('exam_regular_scores',1);
        $this->assertDatabaseHas('exam_published_results',['exam_attempt_id'=>$a->id,'student_id'=>$a->student_id,'score'=>100]);
        $this->assertDatabaseHas('exam_result_publications',['published_by'=>$this->admin->id]);
        // Existing regularReady fixture sets show_result=0.
        $this->actingAs($this->student)->get(route('results.student.show',$a->id))->assertNotFound();
    }

    public function test_publication_rejects_wrong_confirmation_and_roles(): void
    {
        [$s,$a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        $this->regularCalculate($a);
        $scope = $this->publicationScope($a);
        $data = $scope+['fingerprint'=>str_repeat('0',64),'confirm'=>1];
        $this->actingAs($this->admin)->postJson(route('results.publication.publish'),$data)->assertUnprocessable();
        $this->actingAs($this->teacher)->postJson(route('results.publication.publish'),$data)->assertForbidden();
        $this->actingAs($this->student)->postJson(route('results.publication.publish'),$data)->assertForbidden();
        $this->assertDatabaseCount('exam_result_publications',0);
        $this->assertDatabaseCount('exam_published_results',0);
    }

    public function test_publication_cross_school_and_unpublished_access_denied(): void
    {
        [$s,$a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        $this->regularCalculate($a);
        $this->actingAs($this->student)->get(route('results.student.show',$a->id))->assertNotFound();
        $other = School::factory()->create();
        $admin = User::factory()->for($other)->admin()->create();
        $this->actingAs($admin)->postJson(route('results.publication.preview'),$this->publicationScope($a))->assertNotFound();
        $this->assertDatabaseCount('exam_result_publications',0);
    }
}