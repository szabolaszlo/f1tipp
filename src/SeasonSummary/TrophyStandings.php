<?php

namespace App\SeasonSummary;

use App\Entity\User;

/**
 * A szezon kupatáblája (Kupák oldal és az évi összesítő közös számítása): kupánként 25/18/15 pont.
 */
final class TrophyStandings
{
    public const VALUES = ['gold' => 25, 'silver' => 18, 'bronze' => 15];

    /**
     * Sorrend: pont szerint csökkenő, holtversenyben a több arany, majd ezüst, majd bronz,
     * végül a bemenet (VB) sorrendje.
     *
     * @param iterable<User> $users
     * @return list<array{name: string, gold: int, silver: int, bronze: int, points: int}>
     */
    public static function rows(iterable $users): array
    {
        $rows = [];
        foreach ($users as $user) {
            $podium = $user->getPodiumTrophies();
            $row = ['name' => $user->getName()];
            $points = 0;
            foreach (self::VALUES as $type => $value) {
                $row[$type] = is_array($podium[$type] ?? null) ? count($podium[$type]) : 0;
                $points += $row[$type] * $value;
            }
            $row['points'] = $points;
            $rows[] = $row;
        }

        $order = array_keys($rows);
        usort($order, static fn (int $a, int $b) => [$rows[$b]['points'], $rows[$b]['gold'], $rows[$b]['silver'], $rows[$b]['bronze'], $a]
            <=> [$rows[$a]['points'], $rows[$a]['gold'], $rows[$a]['silver'], $rows[$a]['bronze'], $b]);

        return array_map(static fn (int $index) => $rows[$index], $order);
    }
}
