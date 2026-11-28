<?php

namespace App\Tests\Unit\SeasonSummary;

use App\SeasonSummary\SeasonYears;
use PHPUnit\Framework\TestCase;

class SeasonYearsTest extends TestCase
{
    public function testLiveYearPrefersClosingYear(): void
    {
        $this->assertSame(2025, SeasonYears::liveYear(2025, 2026));
    }

    public function testLiveYearFallsBackToCurrentYear(): void
    {
        $this->assertSame(2027, SeasonYears::liveYear(null, 2027));
    }

    public function testLiveYearIsNullWithoutEvents(): void
    {
        $this->assertNull(SeasonYears::liveYear(null, null));
    }

    public function testTabsUnionSortedUnique(): void
    {
        $this->assertSame([2023, 2025], SeasonYears::tabs([2023, 2025], 2025));
    }

    public function testTabsAddLiveYearInOrder(): void
    {
        $this->assertSame([2014, 2015, 2026], SeasonYears::tabs([2015, 2014], 2026));
    }

    public function testTabsWithoutLiveYear(): void
    {
        $this->assertSame([2024], SeasonYears::tabs([2024], null));
    }
}
