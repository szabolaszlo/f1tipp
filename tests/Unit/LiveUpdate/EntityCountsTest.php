<?php

namespace App\Tests\Unit\LiveUpdate;

use App\LiveUpdate\EntityCounts;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Az élő frissítés darabszámai: egy elgépelt entitásnév a template-ben (liveUpdateCount('bet')) ne adjon csendben
 * 0-t (az a modult minden lekérdezéskor újratöltené), hanem azonnal hibázzon. Az e2e ezt nem tudja kiváltani.
 */
class EntityCountsTest extends TestCase
{
    public function testUnknownEntityIsRejectedWithoutQuerying(): void
    {
        $doctrine = $this->createMock(ManagerRegistry::class);
        $doctrine->expects($this->never())->method('getRepository');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown live update entity "bet". Valid: results, bets, trophies, messages');

        (new EntityCounts($doctrine))->sum('bet');
    }

    public function testEmptySumIsZero(): void
    {
        $doctrine = $this->createMock(ManagerRegistry::class);
        $doctrine->expects($this->never())->method('getRepository');

        $this->assertSame(0, (new EntityCounts($doctrine))->sum());
    }
}
