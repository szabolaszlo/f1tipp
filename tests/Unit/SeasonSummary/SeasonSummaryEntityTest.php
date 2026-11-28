<?php

namespace App\Tests\Unit\SeasonSummary;

use App\Entity\SeasonSummary;
use PHPUnit\Framework\TestCase;

class SeasonSummaryEntityTest extends TestCase
{
    public function testReplaceOverwritesDataSourceAndDate(): void
    {
        $first = new \DateTimeImmutable('2026-11-01 10:00:00');
        $second = new \DateTimeImmutable('2026-12-08 21:14:00');
        $summary = new SeasonSummary(2025, ['a' => 1], SeasonSummary::SOURCE_INFORMATION, $first);

        $summary->replace(['b' => 2], SeasonSummary::SOURCE_LIVE, $second);

        $this->assertSame(2025, $summary->getYear());
        $this->assertSame(['b' => 2], $summary->getData());
        $this->assertSame('live', $summary->getSource());
        $this->assertSame($second, $summary->getGeneratedAt());
    }

    public function testDataRoundTripsAccentedNamesUnescaped(): void
    {
        $data = ['standings' => [['key' => 'main', 'rows' => [['place' => 1, 'name' => 'Árvíztűrő Gábor', 'points' => 204]]]]];
        $summary = new SeasonSummary(2024, $data, SeasonSummary::SOURCE_LIVE, new \DateTimeImmutable());

        $this->assertSame($data, $summary->getData());
        $stored = (new \ReflectionProperty(SeasonSummary::class, 'data'))->getValue($summary);
        $this->assertStringContainsString('Árvíztűrő Gábor', $stored);
    }

    public function testSourceConstants(): void
    {
        $this->assertSame('live', SeasonSummary::SOURCE_LIVE);
        $this->assertSame('information', SeasonSummary::SOURCE_INFORMATION);
    }
}
