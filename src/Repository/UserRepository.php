<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method User|null find($id, $lockMode = null, $lockVersion = null)
 * @method User|null findOneBy(array $criteria, array $orderBy = null)
 * @method User[]    findAll()
 * @method User[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class UserRepository extends ServiceEntityRepository
{
    /**
     * UserRepository constructor.
     * @param ManagerRegistry $registry
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * @return User[]
     */
    public function getAlternativeChampionshipUsers()
    {
        return $this->createQueryBuilder('user')
            ->setCacheable(true)
            ->where('user.isAlterChamps = 1')
            ->orderBy('user.alternativePointSummary', 'DESC')
            // holtversenyben determinisztikus sorrend (a Kupák oldal és a szezon-összesítő bemenete)
            ->addOrderBy('user.name', 'ASC')
            ->addOrderBy('user.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * A bajnokság tagjainak száma, élőben (a Nyeremény modul nyitott nevezésnél). Skalár eredmény, így nem
     * kerül a second-level query cache-be: a user mentése után rögtön a friss szám látszik.
     */
    public function countAlternativeChampionshipUsers(): int
    {
        return (int) $this->createQueryBuilder('user')
            ->select('COUNT(user.id)')
            ->where('user.isAlterChamps = 1')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
