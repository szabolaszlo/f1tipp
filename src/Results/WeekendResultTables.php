<?php

namespace App\Results;

use App\Cache\FileCache;
use App\Entity\Result;
use App\LegacyService\ResultTable\ResultTable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Az Eredmények oldal hétvégi táblái (hétvégénként az összesítő és az eseménytáblák), a FileCache-ben
 * az eredmények számával kulcsolva. A /module/results és az élő év /module/season/{év} nézete is ezt használja.
 */
class WeekendResultTables
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ResultTable $resultTable,
        private readonly FileCache $cache,
    ) {
    }

    /**
     * @return array{weekends: array, weekendNames: array<int, string>}
     */
    public function load(?UserInterface $user): array
    {
        // a kulcshoz elég a COUNT, a teljes listát csak cache-miss esetén töltjük be
        $resultRepository = $this->em->getRepository(Result::class);
        $cacheKey = 'results_v3_' . $resultRepository->getResultCount();

        $cacheData = $this->cache->get($cacheKey);

        $weekends = $cacheData[0] ?? [];

        $weekendNames = $cacheData[1] ?? [];

        if (empty($weekends)) {
            foreach ($resultRepository->findAll() as $result) {
                $weekends[$result->getEvent()->getWeekendOrder()][] = $this->resultTable
                    ->getTable($user, $result->getEvent(), 'full')
                    ->renderTable($result->getEvent());

                $weekendNames[$result->getEvent()->getWeekendOrder()] = $result->getEvent()->getName();

                if ($result->getEvent()->getType() == 'race') {
                    $weekends[$result->getEvent()->getWeekendOrder()]['summary'] =
                        $this->resultTable->getTable($user, $result->getEvent(), 'summary')->renderTable(
                            $result->getEvent(),
                        );
                }
            }

            $this->cache->save($cacheKey, [0 => $weekends, 1 => $weekendNames]);
        }

        return ['weekends' => $weekends, 'weekendNames' => $weekendNames];
    }
}
