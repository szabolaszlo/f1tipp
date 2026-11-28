<?php

namespace App\SeasonSummary;

use App\Entity\SeasonSummary;
use Doctrine\DBAL\Connection;

/**
 * Egy év összesítőjének állapota: kész-e az évad (minden eseményhez van eredmény), és elavult-e a mentett összesítő.
 */
class SeasonSummaryStatus
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** az év eseményei közül azok száma, amelyekhez nincs eredmény (0 = az évad kész) */
    public function missingResults(int $year): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM `event` e LEFT JOIN result r ON r.event = e.id
             WHERE YEAR(e.date_time) = ? AND r.id IS NULL',
            [$year]
        );
    }

    /**
     * Elavult: élő adatokból generálták, és a tartalma már eltér a builder mostani kimenetétől (pl. utólagos
     * eredményjavítás). A régi bejegyzésből konvertált év sosem elavult: ahhoz nincs élő adat.
     */
    public function isStale(SeasonSummary $saved, array $live): bool
    {
        return $saved->getSource() === SeasonSummary::SOURCE_LIVE && !SummarySchema::sameContent($saved->getData(), $live);
    }
}
