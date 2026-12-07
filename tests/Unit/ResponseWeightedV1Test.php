<?php
declare(strict_types=1);
namespace Tests\Unit;
use App\Services\Scoring\ResponseWeightedV1;
use PHPUnit\Framework\TestCase;
final class ResponseWeightedV1Test extends TestCase {
    private function manifest(array $matrix): array {
        $columns=[]; $members=[]; $responses=[];
        foreach($matrix[0] as $j=>$c) $columns[]=['question_version_id'=>$j+1];
        foreach($matrix as $i=>$row) {
            $members[]=['attempt_id'=>$i+1,'state'=>'eligible']; $cells=[];
            foreach($row as $j=>$c) $cells[]=['question_version_id'=>$j+1,'credit'=>$c,'blank'=>false];
            $responses[]=['attempt_id'=>$i+1,'cells'=>$cells];
        }
        return ['schema_version'=>1,'scoring_mode'=>'response_based','columns'=>$columns,'members'=>$members,'responses'=>$responses];
    }
    public function test_bounds_partial_and_ties(): void {
        $m=$this->manifest([['0.0000000000'],['0.5000000000'],['1.0000000000'],['0.5000000000']]);
        $e=new ResponseWeightedV1(); $r=$e->calculate($m);
        self::assertSame([1=>'200.00',2=>'500.00',3=>'800.00',4=>'500.00'],$r['scores']);
        self::assertSame($r,$e->calculate($m));
    }
    public function test_harder_item_contributes_more(): void {
        $m=$this->manifest([['1.0000000000','0.0000000000'],['0.0000000000','1.0000000000'],['1.0000000000','0.0000000000']]);
        $r=(new ResponseWeightedV1())->calculate($m);
        self::assertSame('466.67',$r['scores'][1]);
        self::assertSame('533.33',$r['scores'][2]);
    }
    public function test_rounding_half_up(): void {
        $m=$this->manifest([['0.0000250000']]);
        self::assertSame('200.02',(new ResponseWeightedV1())->calculate($m)['scores'][1]);
    }
    public function test_invalid_credit_rejected(): void {
        $this->expectException(\LogicException::class);
        (new ResponseWeightedV1())->calculate($this->manifest([['1.1000000000']]));
    }
}