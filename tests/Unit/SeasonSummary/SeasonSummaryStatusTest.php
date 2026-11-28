<?php

namespace App\Tests\Unit\SeasonSummary;

use App\Entity\SeasonSummary;
use App\SeasonSummary\SeasonSummaryStatus;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

class SeasonSummaryStatusTest extends TestCase
{
    public function testInformationSourceIsNeverStale(): void
    {
        $saved = new SeasonSummary(2025, self::summary(204), SeasonSummary::SOURCE_INFORMATION, new \DateTimeImmutable());

        $this->assertFalse($this->status()->isStale($saved, self::summary(999)));
    }

    public function testLiveSourceStaleWhenContentDiffers(): void
    {
        $saved = new SeasonSummary(2025, self::summary(204), SeasonSummary::SOURCE_LIVE, new \DateTimeImmutable());

        $this->assertTrue($this->status()->isStale($saved, self::summary(205)));
    }

    public function testLiveSourceFreshWhenEqual(): void
    {
        $saved = new SeasonSummary(2025, self::summary(204), SeasonSummary::SOURCE_LIVE, new \DateTimeImmutable());

        $this->assertFalse($this->status()->isStale($saved, self::summary(204)));
    }

    public function testMissingResultsCountsTheYearsEventsWithoutResult(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())->method('fetchOne')
            ->with($this->stringContains('r.id IS NULL'), [2025])
            ->willReturn('3');

        $this->assertSame(3, (new SeasonSummaryStatus($connection))->missingResults(2025));
    }

    private function status(): SeasonSummaryStatus
    {
        return new SeasonSummaryStatus($this->createStub(Connection::class));
    }

    private static function summary(int $points): array
    {
        return [
            'schemaVersion' => 1,
            'year' => 2025,
            'standings' => [['key' => 'main', 'rows' => [['place' => 1, 'name' => 'Karlitosz', 'points' => $points, 'trophies' => null]]]],
            'trophies' => null,
            'bestOf' => [],
        ];
    }
}
