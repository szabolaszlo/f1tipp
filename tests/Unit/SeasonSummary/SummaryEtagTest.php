<?php

namespace App\Tests\Unit\SeasonSummary;

use App\SeasonSummary\SummaryEtag;
use PHPUnit\Framework\TestCase;

class SummaryEtagTest extends TestCase
{
    // egy későbbi deploy sablon-, fordítás- vagy CSS-osztályváltozása azonos adat és mentési idő mellett is új ETag-et ad,
    // különben a böngésző 304-re a régi markupot mutatná
    public function testDifferentMarkupGivesDifferentEtag(): void
    {
        $this->assertNotSame(SummaryEtag::of('<div class="f1-vb">Karlitosz 204</div>'), SummaryEtag::of('<div class="f1-cuprow">Karlitosz 204</div>'));
    }

    public function testSameMarkupGivesSameEtag(): void
    {
        $this->assertSame(SummaryEtag::of('<p>2014</p>'), SummaryEtag::of('<p>2014</p>'));
    }
}
