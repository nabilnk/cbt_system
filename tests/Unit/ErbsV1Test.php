<?php

declare(strict_types=1);
namespace Tests\Unit;
use App\Services\Scoring\Research\ErbsV1;
use PHPUnit\Framework\TestCase;
use LogicException;
final class ErbsV1Test extends TestCase
{
    private function manifest(array $rows): array {
        $columns=[]; $members=[]; $responses=[];
        foreach (reset($rows) as $j=>$v) $columns[]=['question_version_id'=>$j+1];
        foreach ($rows as $i=>$row) {
            $members[]=['attempt_id'=>$i+1,'state'=>'eligible']; $cells=[];
            foreach ($row as $j=>$v) $cells[]=['question_version_id'=>$j+1,'credit'=>number_format($v,10,'.',''),'blank'=>false];
            $responses[]=['attempt_id'=>$i+1,'cells'=>$cells];
        }
        return ['schema_version'=>1,'scoring_mode'=>'response_based','columns'=>$columns,'members'=>$members,'responses'=>$responses];
    }
    public function test_difficult_item_contributes_more(): void {
        $rows=array_merge(array_fill(0,9,[1,0]),[[0,1]]);
        $r=(new ErbsV1)->calculate($this->manifest($rows));
        self::assertSame('36.67',$r['scores'][1]); self::assertSame('63.33',$r['scores'][10]);
    }
    public function test_partial_and_endpoints(): void {
        $r=(new ErbsV1)->calculate($this->manifest([[0,0],[0.5,0.5],[1,1]]));
        self::assertSame([1=>'0.00',2=>'50.00',3=>'100.00'],$r['scores']);
    }
    public function test_half_up(): void {
        $r=(new ErbsV1)->calculate($this->manifest([[0.12345]]));
        self::assertSame('12.35',$r['scores'][1]);
    }
    public function test_no_centering(): void {
        $r=(new ErbsV1)->calculate($this->manifest([[1],[1]])); self::assertSame('100.00',$r['scores'][1]);
    }
    public function test_regular_rejected(): void {
        $m=$this->manifest([[1]]); $m['scoring_mode']='regular';
        $this->expectException(LogicException::class); (new ErbsV1)->calculate($m);
    }
    public function test_duplicate_rejected(): void {
        $m=$this->manifest([[1],[0]]); $m['responses'][1]['attempt_id']=1;
        $this->expectException(LogicException::class); (new ErbsV1)->calculate($m);
    }
    public function test_invalid_credit_rejected(): void {
        $m=$this->manifest([[1]]); $m['responses'][0]['cells'][0]['credit']='1.0000000001';
        $this->expectException(LogicException::class); (new ErbsV1)->calculate($m);
    }
}