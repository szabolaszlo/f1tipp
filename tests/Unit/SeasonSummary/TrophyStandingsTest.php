<?php

namespace App\Tests\Unit\SeasonSummary;

use App\Entity\Trophy;
use App\Entity\User;
use App\SeasonSummary\TrophyStandings;
use PHPUnit\Framework\TestCase;

class TrophyStandingsTest extends TestCase
{
    public function testPointsAre25_18_15PerTrophy(): void
    {
        $rows = TrophyStandings::rows([$this->user('Anna', gold: 2, bronze: 1), $this->user('Béla', silver: 1)]);

        $this->assertSame(['name' => 'Anna', 'gold' => 2, 'silver' => 0, 'bronze' => 1, 'points' => 65], $rows[0]);
        $this->assertSame(['name' => 'Béla', 'gold' => 0, 'silver' => 1, 'bronze' => 0, 'points' => 18], $rows[1]);
    }

    public function testValues(): void
    {
        $this->assertSame(['gold' => 25, 'silver' => 18, 'bronze' => 15], TrophyStandings::VALUES);
    }

    public function testSortedByPointsDescending(): void
    {
        $rows = TrophyStandings::rows([
            $this->user('Bronz', bronze: 1),
            $this->user('Arany', gold: 1),
            $this->user('Ezüst', silver: 1),
        ]);

        $this->assertSame(['Arany', 'Ezüst', 'Bronz'], array_column($rows, 'name'));
    }

    public function testTieKeepsInputOrder(): void
    {
        $rows = TrophyStandings::rows([
            $this->user('Első', silver: 1),
            $this->user('Második', silver: 1),
            $this->user('Harmadik', silver: 1),
        ]);

        $this->assertSame(['Első', 'Második', 'Harmadik'], array_column($rows, 'name'));
    }

    public function testTieOnPointsPrefersMoreGoldThenSilver(): void
    {
        // 75 pont: 3 arany = 5 bronz; 90 pont: 5 ezüst = 6 bronz
        $rows = TrophyStandings::rows([
            $this->user('ÖtBronz', bronze: 5),
            $this->user('HáromArany', gold: 3),
            $this->user('HatBronz', bronze: 6),
            $this->user('ÖtEzüst', silver: 5),
        ]);

        $this->assertSame(['ÖtEzüst', 'HatBronz', 'HáromArany', 'ÖtBronz'], array_column($rows, 'name'));
    }

    public function testAllZeroKeepsInputOrder(): void
    {
        $rows = TrophyStandings::rows([$this->user('Z'), $this->user('A'), $this->user('M')]);

        $this->assertSame(['Z', 'A', 'M'], array_column($rows, 'name'));
        $this->assertSame([0, 0, 0], array_column($rows, 'points'));
    }

    public function testNullTypesCountAsZero(): void
    {
        $rows = TrophyStandings::rows([$this->user('Senki')]);

        $this->assertSame(['name' => 'Senki', 'gold' => 0, 'silver' => 0, 'bronze' => 0, 'points' => 0], $rows[0]);
    }

    private function user(string $name, int $gold = 0, int $silver = 0, int $bronze = 0): User
    {
        $trophies = fn (int $count) => $count === 0 ? null : array_map(fn () => new Trophy(), range(1, $count));
        $user = $this->createStub(User::class);
        $user->method('getName')->willReturn($name);
        $user->method('getPodiumTrophies')->willReturn([
            'gold' => $trophies($gold),
            'silver' => $trophies($silver),
            'bronze' => $trophies($bronze),
        ]);

        return $user;
    }
}
