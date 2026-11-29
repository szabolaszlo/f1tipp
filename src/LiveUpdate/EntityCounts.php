<?php

namespace App\LiveUpdate;

use App\Entity\Bet;
use App\Entity\Message;
use App\Entity\Result;
use App\Entity\Trophy;
use Doctrine\Persistence\ManagerRegistry;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * Az élő frissítés (assets/js/module_reload.js) darabszámai.
 *
 * A kliens 3 s-onként lekéri őket (/module/entity_counts), és egy modult akkor tölt újra, ha a modul
 * entitásainak összege eltér a modul data-module-count attribútumától. Az attribútumot a szerver a
 * renderelés előtt ugyanebből tölti ki (Twig: liveUpdateCount()), így a betöltés és az első lekérdezés
 * között történt változás sem vész el.
 *
 * Szándékosan nincs cache-elve: a lekérdezések COUNT-ok, és mindig a friss állapot kell.
 */
class EntityCounts implements RuntimeExtensionInterface
{
    public const ENTITIES = [
        'results' => Result::class,
        'bets' => Bet::class,
        'trophies' => Trophy::class,
        'messages' => Message::class,
    ];

    public function __construct(private readonly ManagerRegistry $doctrine)
    {
    }

    /**
     * @return array<string, int>
     */
    public function all(): array
    {
        $counts = [];
        foreach (array_keys(self::ENTITIES) as $entity) {
            $counts[$entity] = $this->count($entity);
        }

        return $counts;
    }

    /**
     * A megadott entitások darabszámának összege (egy modul data-module-count értéke).
     */
    public function sum(string ...$entities): int
    {
        return array_sum(array_map(fn (string $entity) => $this->count($entity), $entities));
    }

    private function count(string $entity): int
    {
        if (!isset(self::ENTITIES[$entity])) {
            throw new \InvalidArgumentException(sprintf(
                'Unknown live update entity "%s". Valid: %s',
                $entity,
                implode(', ', array_keys(self::ENTITIES))
            ));
        }

        return (int) $this->doctrine->getRepository(self::ENTITIES[$entity])
            ->createQueryBuilder('e')
            ->select('count(e.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
