<?php

namespace App\Tests\Unit\Season;

use App\Entity\SeasonSummary;
use App\Season\SeasonFactsProvider;
use App\SeasonSummary\SeasonSummaryBuilder;
use App\SeasonSummary\SeasonSummaryStatus;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class SeasonFactsProviderTest extends TestCase
{
    public function test_lists_the_non_innodb_tables_among_the_reset_tables(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturn(false);
        $connection->method('fetchAssociative')->willReturn([
            'bets' => '1', 'bet_attributes' => '1', 'results' => '0', 'result_attributes' => '0',
            'trophies' => '0', 'alternatives' => '0', 'users' => '3',
        ]);

        $engineQuery = null;
        $connection->expects($this->once())->method('fetchFirstColumn')
            ->willReturnCallback(function (string $sql, array $params) use (&$engineQuery) {
                $engineQuery = [$sql, $params];

                return ['bet', 'trophy'];
            });

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);

        $facts = $this->provider($em)->load(new \DateTimeImmutable('2027-02-01'));

        $this->assertSame(['bet', 'trophy'], $facts->nonTransactionalTables);
        [$sql, $params] = $engineQuery;
        $this->assertStringContainsString('information_schema.TABLES', $sql);
        $this->assertStringContainsString('TABLE_SCHEMA = DATABASE()', $sql);
        $this->assertStringContainsString("ENGINE <> 'InnoDB'", $sql);
        $this->assertSame(
            ['bet', 'bet_attribute', 'result', 'result_attribute', 'alternative_championship', 'trophy', 'user'],
            $params
        );
    }

    public function test_saved_summary_of_the_closing_year_is_found_and_compared_with_the_live_build(): void
    {
        $saved = new SeasonSummary(2026, self::summary(204), SeasonSummary::SOURCE_LIVE, new \DateTimeImmutable());

        $fresh = $this->load($saved, self::summary(204));
        $stale = $this->load($saved, self::summary(205));
        $missing = $this->load(null, self::summary(204));

        $this->assertSame([true, false], [$fresh->archiveExists, $fresh->archiveStale]);
        $this->assertSame([true, true], [$stale->archiveExists, $stale->archiveStale]);
        $this->assertSame([false, false], [$missing->archiveExists, $missing->archiveStale]);
    }

    private function load(?SeasonSummary $saved, array $live): \App\Season\SeasonFacts
    {
        $connection = $this->createStub(Connection::class);
        // closingYear = currentYear = 2026, minden más 0
        $connection->method('fetchOne')->willReturnCallback(static fn (string $sql) => str_contains($sql, 'YEAR(MAX') ? '2026' : '0');
        $connection->method('fetchAssociative')->willReturn([
            'bets' => '1', 'bet_attributes' => '1', 'results' => '1', 'result_attributes' => '1',
            'trophies' => '0', 'alternatives' => '0', 'users' => '3',
        ]);
        $connection->method('fetchFirstColumn')->willReturn([]);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getConnection')->willReturn($connection);
        $em->method('find')->willReturnCallback(static fn (string $class, $id) => $class === SeasonSummary::class && $id === 2026 ? $saved : null);

        $builder = $this->createStub(SeasonSummaryBuilder::class);
        $builder->method('build')->willReturn($live);

        return (new SeasonFactsProvider($em, new SeasonSummaryStatus($connection), $builder))->load(new \DateTimeImmutable('2027-02-01'));
    }

    private function provider(EntityManagerInterface $em): SeasonFactsProvider
    {
        return new SeasonFactsProvider($em, new SeasonSummaryStatus($em->getConnection()), $this->createStub(SeasonSummaryBuilder::class));
    }

    private static function summary(int $points): array
    {
        return [
            'schemaVersion' => 1,
            'year' => 2026,
            'standings' => [['key' => 'main', 'rows' => [['place' => 1, 'name' => 'Karlitosz', 'points' => $points, 'trophies' => null]]]],
            'trophies' => null,
            'bestOf' => [],
        ];
    }
}
