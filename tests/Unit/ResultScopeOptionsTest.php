<?php
namespace Tests\Unit;

use App\Services\Exams\ResultScopeOptions;
use App\Services\Exams\ResultPublicationAccess;
use Tests\TestCase;

final class ResultScopeOptionsTest extends TestCase
{
    public function test_normalize_keeps_only_a_valid_catalog_prefix(): void
    {
        $catalog = new ResultScopeOptions(new ResultPublicationAccess());
        $options = [
            ['period'=>1,'package'=>10,'version'=>100],
            ['period'=>2,'package'=>20,'version'=>200],
        ];
        $this->assertSame([], $catalog->normalize([], $options));
        $this->assertSame(['period'=>1], $catalog->normalize(['period'=>'1'], $options));
        $this->assertSame(['period'=>1], $catalog->normalize(['period'=>1,'package'=>20,'version'=>200], $options));
        $this->assertSame(['period'=>1,'package'=>10], $catalog->normalize(['period'=>1,'package'=>10,'version'=>200], $options));
        $this->assertSame(['period'=>2,'package'=>20,'version'=>200], $catalog->normalize(['period'=>2,'package'=>20,'version'=>200], $options));
        $this->assertSame([], $catalog->normalize(['period'=>99,'package'=>20,'version'=>200], $options));
        $this->assertSame([], $catalog->normalize(['version'=>100], $options));
    }
}