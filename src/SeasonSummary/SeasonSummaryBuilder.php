<?php

namespace App\SeasonSummary;

use App\Calculator\UserChampionshipOrderResolver\UserChampionshipOrderResolver;
use App\Entity\Bet;
use App\Entity\Trophy;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Az élő szezon összesítője ugyanabban a JSON-ban (SummarySchema), amit a mentett évek tárolnak.
 * Ugyanazokat a (cache-elt) lekérdezéseket használja, mint az oldalsáv VB-táblája és a Kupák oldal,
 * így az archívumba pontosan az kerül, amit a játékosok egész évben láttak.
 */
class SeasonSummaryBuilder
{
    public function __construct(
        private readonly UserChampionshipOrderResolver $orderResolver,
        private readonly UserRepository $userRepository,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function build(int $year): array
    {
        return [
            'schemaVersion' => SummarySchema::VERSION,
            'year' => $year,
            'standings' => [['key' => 'main', 'rows' => $this->mainRows()]],
            'trophies' => $this->trophies(),
            'bestOf' => $this->bestOf(),
        ];
    }

    private function mainRows(): array
    {
        $rows = [];
        /** @var User $user */
        foreach ($this->orderResolver->getUserChampionShipOrder() as $index => $user) {
            $podium = $user->getPodiumTrophies();
            $trophies = [];
            foreach (array_keys(TrophyStandings::VALUES) as $type) {
                $trophies[$type] = is_array($podium[$type] ?? null) ? count($podium[$type]) : 0;
            }
            $rows[] = [
                'place' => $index + 1,
                'name' => $user->getName(),
                'points' => (int) $user->getAlternativePointSummary(),
                'trophies' => $trophies,
            ];
        }

        return $rows;
    }

    private function trophies(): ?array
    {
        $rows = TrophyStandings::rows($this->userRepository->getAlternativeChampionshipUsers());
        if (array_sum(array_column($rows, 'points')) === 0) {
            return null;
        }

        return ['values' => TrophyStandings::VALUES, 'rows' => $rows];
    }

    private function bestOf(): array
    {
        $bets = $this->em->getRepository(Bet::class);
        $groups = [
            'qualify' => $bets->getTopQualifyBets(),
            'race' => $bets->getTopRaceBets(),
            'weekend' => $this->em->getRepository(Trophy::class)->getTopWeekendUsers(),
        ];

        $blocks = [];
        foreach ($groups as $key => $pointsGroups) {
            if (empty($pointsGroups)) {
                continue;
            }
            $rows = [];
            foreach ($pointsGroups as $points => $names) {
                // a deploy előtti ResultCache-alak ("A, B" string) a cache ürítéséig még előjöhet: a régi implode visszafordítása
                $names = is_string($names) ? explode(', ', $names) : array_values($names);
                $rows[] = ['names' => $names, 'points' => (int) $points];
            }
            $blocks[] = ['key' => $key, 'rows' => $rows];
        }

        return $blocks;
    }
}
