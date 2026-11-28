<?php

namespace App\Season;

use App\Entity\SeasonSummary;
use App\SeasonSummary\SeasonSummaryBuilder;
use App\SeasonSummary\SeasonSummaryStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * A szezonváltás tényeit tölti be az adatbázisból (csak olvas).
 */
class SeasonFactsProvider
{
    /** a nullázás által írt táblák: mind InnoDB kell legyen, különben a tranzakció nem „minden vagy semmi” */
    public const RESET_TABLES = ['bet', 'bet_attribute', 'result', 'result_attribute', 'alternative_championship', 'trophy', 'user'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SeasonSummaryStatus $summaryStatus,
        private readonly SeasonSummaryBuilder $summaryBuilder,
    ) {
    }

    public function load(\DateTimeImmutable $now): SeasonFacts
    {
        $connection = $this->em->getConnection();
        $nowParam = $now->format('Y-m-d H:i:s');

        ['closingYear' => $closingYear, 'currentYear' => $currentYear] = $this->years();
        $saved = $closingYear === null ? null : $this->em->find(SeasonSummary::class, $closingYear);

        return new SeasonFacts(
            $this->counts(),
            $closingYear,
            $currentYear,
            $saved !== null,
            // a lezárandó évhez (van eredménye) van élő adat: a mentett összesítő ezzel vethető össze
            $saved !== null && $this->summaryStatus->isStale($saved, $this->summaryBuilder->build($closingYear)),
            (int) $connection->fetchOne(
                'SELECT COUNT(*) FROM result r INNER JOIN `event` e ON e.id = r.event WHERE e.date_time > ?',
                [$nowParam]
            ),
            (int) $connection->fetchOne(
                'SELECT COUNT(*) FROM bet b INNER JOIN `event` e ON e.id = b.event_id WHERE e.date_time > ?',
                [$nowParam]
            ),
            $this->nonTransactionalTables(),
        );
    }

    /**
     * closingYear: a legutolsó eredményes esemény éve (a lezárandó szezon); currentYear: az események legnagyobb éve.
     *
     * @return array{closingYear: ?int, currentYear: ?int}
     */
    public function years(): array
    {
        $connection = $this->em->getConnection();

        return [
            'closingYear' => $this->nullableInt($connection->fetchOne(
                'SELECT YEAR(MAX(e.date_time)) FROM `event` e INNER JOIN result r ON r.event = e.id'
            )),
            'currentYear' => $this->nullableInt($connection->fetchOne('SELECT YEAR(MAX(date_time)) FROM `event`')),
        ];
    }

    /**
     * @return list<string> a nullázott táblák közül a nem InnoDB motorúak, név szerint
     */
    private function nonTransactionalTables(): array
    {
        $placeholders = implode(', ', array_fill(0, count(self::RESET_TABLES), '?'));

        return array_map('strval', $this->em->getConnection()->fetchFirstColumn(
            "SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($placeholders) AND ENGINE <> 'InnoDB'
             ORDER BY TABLE_NAME",
            self::RESET_TABLES
        ));
    }

    /**
     * A szezonváltáskor törlődő, illetve nullázódó sorok száma.
     */
    public function counts(): SeasonCounts
    {
        $row = $this->em->getConnection()->fetchAssociative(
            'SELECT
                (SELECT COUNT(*) FROM bet) AS bets,
                (SELECT COUNT(*) FROM bet_attribute) AS bet_attributes,
                (SELECT COUNT(*) FROM result) AS results,
                (SELECT COUNT(*) FROM result_attribute) AS result_attributes,
                (SELECT COUNT(*) FROM trophy) AS trophies,
                (SELECT COUNT(*) FROM alternative_championship) AS alternatives,
                (SELECT COUNT(*) FROM `user`) AS users'
        );

        return new SeasonCounts(
            (int) $row['bets'],
            (int) $row['bet_attributes'],
            (int) $row['results'],
            (int) $row['result_attributes'],
            (int) $row['trophies'],
            (int) $row['alternatives'],
            (int) $row['users'],
        );
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === false ? null : (int) $value;
    }
}
