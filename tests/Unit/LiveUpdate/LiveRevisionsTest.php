<?php

namespace App\Tests\Unit\LiveUpdate;

use App\LiveUpdate\LiveRevisions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * Az élő frissítés revíziói: a hiányzó revízió egyszer jön létre és megmarad (különben minden lekérdezés
 * újratöltene), a növelés monoton akkor is, ha az óra visszalép, és csak a megadott csoportot érinti.
 */
class LiveRevisionsTest extends TestCase
{
    private int $now = 1000;
    private ArrayAdapter $pool;

    protected function setUp(): void
    {
        $this->pool = new ArrayAdapter();
    }

    private function revisions(): LiveRevisions
    {
        return new LiveRevisions($this->pool, fn (): int => $this->now);
    }

    public function testMissingRevisionIsCreatedOnceAndKept(): void
    {
        $first = $this->revisions()->all();
        $this->now = 9000;
        $second = $this->revisions()->all();

        $this->assertSame(['results' => 1000, 'bets' => 1000, 'trophies' => 1000, 'messages' => 1000], $first);
        $this->assertSame($first, $second);
    }

    public function testBumpUsesNowWhenLater(): void
    {
        $revisions = $this->revisions();
        $revisions->all();
        $this->now = 5000;
        $revisions->bump('bets');

        $this->assertSame(5000, $revisions->sum('bets'));
    }

    public function testBumpIsMonotonicWhenClockIsBehind(): void
    {
        $this->now = 5000;
        $revisions = $this->revisions();
        $revisions->all();
        $this->now = 1000;
        $revisions->bump('bets');

        $this->assertSame(5001, $revisions->sum('bets'));
    }

    public function testBumpOnlyTouchesGivenGroups(): void
    {
        $revisions = $this->revisions();
        $before = $revisions->all();
        $this->now = 2000;
        $revisions->bump('bets');
        $after = $revisions->all();

        $this->assertSame(2000, $after['bets']);
        $this->assertSame($before['results'], $after['results']);
        $this->assertSame($before['trophies'], $after['trophies']);
        $this->assertSame($before['messages'], $after['messages']);
    }

    public function testBumpAllChangesEveryGroup(): void
    {
        $revisions = $this->revisions();
        $before = $revisions->all();
        $revisions->bumpAll();
        $after = $revisions->all();

        foreach (LiveRevisions::GROUPS as $group) {
            $this->assertGreaterThan($before[$group], $after[$group], $group);
        }
    }

    public function testBumpIsVisibleToAnotherInstanceOnTheSamePool(): void
    {
        $this->revisions()->all();
        $this->now = 3000;
        $this->revisions()->bump('messages');

        $this->assertSame(3000, $this->revisions()->sum('messages'));
    }

    public function testSumAddsGroups(): void
    {
        $revisions = $this->revisions();
        $revisions->all();
        $this->now = 2000;
        $revisions->bump('bets');

        $this->assertSame(3000, $revisions->sum('bets', 'results'));
        $this->assertSame(0, $revisions->sum());
    }

    /**
     * Ha a pool nem írható (betelt tárhely, rossz jogosultság), a hiányzó revízió minden lekérdezésnél új időbélyeget
     * adna, és minden nyitott lap 3 s-onként minden modult újratöltene. Ilyenkor stabil 0 jön: az élő frissítés áll.
     */
    public function testUnwritablePoolGivesStableRevisions(): void
    {
        $pool = new class extends ArrayAdapter {
            public function save(\Psr\Cache\CacheItemInterface $item): bool
            {
                return false;
            }
        };
        $revisions = new LiveRevisions($pool, fn (): int => $this->now);

        $first = $revisions->all();
        $this->now = 9000;
        $revisions->bump('bets');

        $this->assertSame($first, $revisions->all());
        $this->assertSame(['results' => 0, 'bets' => 0, 'trophies' => 0, 'messages' => 0], $first);
    }

    public function testUnknownGroupIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown live update group "bet". Valid: results, bets, trophies, messages');

        $this->revisions()->sum('bet');
    }

    public function testUnknownGroupIsRejectedOnBump(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->revisions()->bump('bet');
    }
}
