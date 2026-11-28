<?php

namespace App\Repository;

use App\Entity\SeasonSummary;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method SeasonSummary|null find($id, $lockMode = null, $lockVersion = null)
 */
class SeasonSummaryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SeasonSummary::class);
    }

    /**
     * A mentett összesítők évei, növekvő sorrendben.
     *
     * @return list<int>
     */
    public function findYears(): array
    {
        return array_map('intval', $this->createQueryBuilder('season_summary')
            ->select('season_summary.year')
            ->orderBy('season_summary.year', 'ASC')
            ->getQuery()
            ->getSingleColumnResult());
    }
}
