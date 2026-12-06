<?php
namespace Tests\Support;
use App\Services\Exams\ResultPublicationService;
use Illuminate\Support\Facades\DB;
trait ResultHistoryCases
{
    public function test_result_history_recalculation_is_idempotent(): void
    {
        [$s,$a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        $scope = $this->publicationScope($a);
        $service = app(ResultPublicationService::class);
        $this->assertSame(['created'=>1,'unchanged'=>0],$service->recalculate($this->admin,...$scope));
        $this->assertSame(['created'=>0,'unchanged'=>1],$service->recalculate($this->admin,...$scope));
        $this->assertDatabaseCount('exam_regular_scores',1);
        $this->assertDatabaseCount('exam_result_publications',0);
    }
    public function test_result_history_regrade_and_republish_preserves_snapshots(): void
    {
        [$s,$a,$q] = $this->essayReady();
        $this->travelTo($s->ends_at);
        $url = $this->essayUrl('store',$a,$q);
        $this->actingAs($this->admin)->postJson($url,$this->essayData())->assertRedirect();
        $scope = $this->publicationScope($a);
        $service = app(ResultPublicationService::class);
        $service->recalculate($this->admin,...$scope);
        $p = $service->preview($this->admin,...$scope);
        $id = $service->publish($this->admin,...array_values($scope+['fingerprint'=>$p['fingerprint']]));
        $old = DB::table('exam_published_results')->where('publication_id',$id)->first();
        $this->postJson($url,$this->essayData(20,1,'Synthetic regrade'))->assertRedirect();
        $service->recalculate($this->admin,...$scope);
        $next = $service->preview($this->admin,...$scope);
        $this->assertTrue($next['changed']);
        $this->assertSame($id,$next['previous_id']);
        $this->postJson(route('results.publication.publish'),$scope+['fingerprint'=>$p['fingerprint'],'confirm'=>1])->assertUnprocessable();
        $this->postJson(route('results.publication.publish'),$scope+['fingerprint'=>$next['fingerprint'],'confirm'=>1])->assertUnprocessable();
        $data = $scope+['fingerprint'=>$next['fingerprint'],'confirm'=>1,'previous_id'=>$id,'reason'=>'Koreksi uraian'];
        $this->postJson(route('results.publication.publish'),$data)->assertRedirect();
        $this->postJson(route('results.publication.publish'),$data)->assertRedirect();
        $this->assertDatabaseCount('exam_result_publications',2);
        $this->assertDatabaseCount('exam_regular_scores',2);
        $this->assertEquals($old,DB::table('exam_published_results')->where('publication_id',$id)->first());
        $this->assertDatabaseHas('exam_result_publications',['publication_revision'=>2,'previous_publication_id'=>$id,'revision_reason'=>'Koreksi uraian','published_by'=>$this->admin->id]);
        $history = $service->history($this->admin,...$scope);
        $this->assertCount(2,$history);
        $this->assertSame(2,(int)$history[0]['revision']);
    }
    public function test_result_history_routes_deny_non_admin(): void
    {
        [$s,$a] = $this->regularReady();
        $scope = $this->publicationScope($a)+['confirm'=>1];
        foreach ([$this->teacher,$this->student] as $actor) {
            $this->actingAs($actor)->postJson(route('results.publication.recalculate'),$scope)->assertForbidden();
            $this->postJson(route('results.publication.history'),$scope)->assertForbidden();
        }
        $this->assertDatabaseCount('exam_result_publications',0);
        $this->assertDatabaseCount('exam_regular_scores',0);
    }
}