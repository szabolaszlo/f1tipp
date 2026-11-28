<?php

namespace App\Tests\Unit\SeasonSummary;

use App\Calculator\UserChampionshipOrderResolver\UserChampionshipOrderResolver;
use App\Entity\Bet as BetEntity;
use App\Entity\Trophy as TrophyEntity;
use App\Entity\User;
use App\Repository\Bet as BetRepository;
use App\Repository\Trophy as TrophyRepository;
use App\Repository\UserRepository;
use App\SeasonSummary\SeasonSummaryBuilder;
use App\SeasonSummary\SummarySchema;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class SeasonSummaryBuilderTest extends TestCase
{
    public function testMainStandingsFollowResolverOrder(): void
    {
        $order = [$this->user('Karlitosz', 120, gold: 2), $this->user('Blasio', 120, silver: 1), $this->user('Annci', 90, bronze: 3)];

        $summary = $this->builder($order)->build(2026);

        $this->assertSame(1, $summary['schemaVersion']);
        $this->assertSame(2026, $summary['year']);
        $this->assertSame('main', $summary['standings'][0]['key']);
        $this->assertCount(1, $summary['standings']);
        $this->assertSame([
            ['place' => 1, 'name' => 'Karlitosz', 'points' => 120, 'trophies' => ['gold' => 2, 'silver' => 0, 'bronze' => 0]],
            ['place' => 2, 'name' => 'Blasio', 'points' => 120, 'trophies' => ['gold' => 0, 'silver' => 1, 'bronze' => 0]],
            ['place' => 3, 'name' => 'Annci', 'points' => 90, 'trophies' => ['gold' => 0, 'silver' => 0, 'bronze' => 3]],
        ], $summary['standings'][0]['rows']);
    }

    public function testNullAlternativePointsBecomeZero(): void
    {
        $summary = $this->builder([$this->user('Új', null)])->build(2026);

        $this->assertSame(0, $summary['standings'][0]['rows'][0]['points']);
    }

    public function testTrophiesUseTheSharedStandings(): void
    {
        $users = [$this->user('Bronzos', 10, bronze: 1), $this->user('Aranyos', 5, gold: 1)];

        $summary = $this->builder($users, championshipUsers: $users)->build(2026);

        $this->assertSame(['gold' => 25, 'silver' => 18, 'bronze' => 15], $summary['trophies']['values']);
        $this->assertSame(['Aranyos', 'Bronzos'], array_column($summary['trophies']['rows'], 'name'));
        $this->assertSame([25, 15], array_column($summary['trophies']['rows'], 'points'));
    }

    public function testTrophiesNullWhenNobodyHasATrophy(): void
    {
        $users = [$this->user('A', 0), $this->user('B', 0)];

        $this->assertNull($this->builder($users, championshipUsers: $users)->build(2026)['trophies']);
    }

    public function testBestOfRowsKeepTiesAndOrder(): void
    {
        $summary = $this->builder(
            [$this->user('A', 1)],
            qualify: [40 => ['Blasio']],
            race: [22 => ['Blasio', 'Hispan'], 19 => ['Annci']],
            weekend: [15 => ['Annci']],
        )->build(2026);

        $this->assertSame([
            ['key' => 'qualify', 'rows' => [['names' => ['Blasio'], 'points' => 40]]],
            ['key' => 'race', 'rows' => [['names' => ['Blasio', 'Hispan'], 'points' => 22], ['names' => ['Annci'], 'points' => 19]]],
            ['key' => 'weekend', 'rows' => [['names' => ['Annci'], 'points' => 15]]],
        ], $summary['bestOf']);
    }

    // a ResultCache-ben a deploy előtti alak maradhat (pontszám => "A, B" string): a builder ne dobjon rá TypeError-t
    public function testOldStringShapedBestOfFromTheCacheIsSplitIntoNames(): void
    {
        $summary = $this->builder([$this->user('A', 1)], race: [22 => 'Blasio, Hispan', 19 => 'Annci'])->build(2026);

        $this->assertSame(
            [['key' => 'race', 'rows' => [['names' => ['Blasio', 'Hispan'], 'points' => 22], ['names' => ['Annci'], 'points' => 19]]]],
            $summary['bestOf']
        );
    }

    public function testEmptyBestOfBlocksAreOmitted(): void
    {
        $summary = $this->builder([$this->user('A', 1)], race: [22 => ['Blasio']])->build(2026);

        $this->assertSame(['race'], array_column($summary['bestOf'], 'key'));
    }

    public function testOutputIsValidSchema(): void
    {
        $users = [$this->user('Karlitosz', 120, gold: 2), $this->user('Blasio', null)];

        SummarySchema::assertValid($this->builder($users, championshipUsers: $users, qualify: [40 => ['Blasio']])->build(2026));
        SummarySchema::assertValid($this->builder([$this->user('A', 0)])->build(2026));

        $this->addToAssertionCount(1);
    }

    /**
     * @param list<User> $order a VB-tábla sorrendje
     * @param list<User>|null $championshipUsers a Kupák oldal bemenete (alapból a $order)
     */
    private function builder(array $order, ?array $championshipUsers = null, array $qualify = [], array $race = [], array $weekend = []): SeasonSummaryBuilder
    {
        $resolver = $this->createStub(UserChampionshipOrderResolver::class);
        $resolver->method('getUserChampionShipOrder')->willReturn($order);

        $userRepository = $this->createStub(UserRepository::class);
        $userRepository->method('getAlternativeChampionshipUsers')->willReturn($championshipUsers ?? $order);

        $betRepository = $this->createStub(BetRepository::class);
        $betRepository->method('getTopQualifyBets')->willReturn($qualify);
        $betRepository->method('getTopRaceBets')->willReturn($race);

        $trophyRepository = $this->createStub(TrophyRepository::class);
        $trophyRepository->method('getTopWeekendUsers')->willReturn($weekend);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnMap([
            [BetEntity::class, $betRepository],
            [TrophyEntity::class, $trophyRepository],
        ]);

        return new SeasonSummaryBuilder($resolver, $userRepository, $em);
    }

    private function user(string $name, ?int $points, int $gold = 0, int $silver = 0, int $bronze = 0): User
    {
        $trophies = fn (int $count) => $count === 0 ? null : array_map(fn () => new TrophyEntity(), range(1, $count));
        $user = $this->createStub(User::class);
        $user->method('getName')->willReturn($name);
        $user->method('getAlternativePointSummary')->willReturn($points);
        $user->method('getPodiumTrophies')->willReturn([
            'gold' => $trophies($gold),
            'silver' => $trophies($silver),
            'bronze' => $trophies($bronze),
        ]);

        return $user;
    }
}
