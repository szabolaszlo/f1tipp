<?php

namespace App\LiveUpdate;

use Psr\Cache\CacheItemPoolInterface;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * Az élő frissítés (assets/js/module_reload.js) csoportonkénti revíziói.
 *
 * A kliens 3 s-onként lekéri őket (/module/entity_counts), és egy modult akkor tölt újra, ha a modul
 * csoportjainak revízióösszege eltér a modul data-module-count attribútumától. Az attribútumot a szerver a
 * renderelés előtt ugyanebből tölti ki (Twig: liveUpdateCount()), így a betöltés és az első lekérdezés
 * között történt változás sem vész el.
 *
 * A revízió ezredmásodperces időbélyeg; növeléskor max(most, előző + 1), így akkor is változik, ha az óra
 * visszalép, vagy két növelés ugyanabba az ezredmásodpercbe esik. Két egyidejű növelésből az egyik
 * elveszhet, de mindkettő eltér az előző értéktől, így a lap a változást észreveszi.
 *
 * Növeli: a LiveRevisionListener (Doctrine flush után) és a FileCache::clearAll() (minden Doctrine-t
 * megkerülő írás ezzel zárul). A pool (live_revisions.cache) saját: sem a FileCache::clearAll(), sem a
 * ResultCache::deleteAll() nem üríti, csak a var/cache törlése. Ilyenkor a hiányzó revízió az aktuális
 * időbélyeggel jön létre és mentődik, így minden nyitott lap pontosan egyszer újratölt.
 *
 * A lekérdezés nem futtat SQL-t.
 */
class LiveRevisions implements RuntimeExtensionInterface
{
    public const GROUPS = ['results', 'bets', 'trophies', 'messages'];

    private const KEY_PREFIX = 'live_revision_';

    private readonly \Closure $nowMs;

    public function __construct(
        private readonly CacheItemPoolInterface $liveRevisionsCache,
        ?\Closure $nowMs = null,
    ) {
        $this->nowMs = $nowMs ?? static fn (): int => (int) floor(microtime(true) * 1000);
    }

    /**
     * @return array<string, int>
     */
    public function all(): array
    {
        $revisions = [];
        foreach (self::GROUPS as $group) {
            $revisions[$group] = $this->get($group);
        }

        return $revisions;
    }

    /**
     * A megadott csoportok revízióinak összege (egy modul data-module-count értéke).
     */
    public function sum(string ...$groups): int
    {
        return array_sum(array_map(fn (string $group): int => $this->get($group), $groups));
    }

    public function bump(string ...$groups): void
    {
        foreach (array_unique($groups) as $group) {
            $item = $this->liveRevisionsCache->getItem($this->key($group));
            $previous = $item->isHit() ? (int) $item->get() : 0;
            $item->set(max(($this->nowMs)(), $previous + 1));
            $this->liveRevisionsCache->save($item);
        }
    }

    public function bumpAll(): void
    {
        $this->bump(...self::GROUPS);
    }

    private function get(string $group): int
    {
        $item = $this->liveRevisionsCache->getItem($this->key($group));
        if ($item->isHit()) {
            return (int) $item->get();
        }

        // Ha a pool nem írható (betelt tárhely, rossz jogosultság), minden hívás új időbélyeget adna, és minden nyitott
        // lap 3 s-onként minden modult újratöltene. Ilyenkor stabil 0: az élő frissítés áll, amíg az írás újra nem megy
        // (akkor minden lap egyszer újratölt).
        $revision = ($this->nowMs)();
        $item->set($revision);

        return $this->liveRevisionsCache->save($item) ? $revision : 0;
    }

    private function key(string $group): string
    {
        if (!in_array($group, self::GROUPS, true)) {
            throw new \InvalidArgumentException(sprintf(
                'Unknown live update group "%s". Valid: %s',
                $group,
                implode(', ', self::GROUPS)
            ));
        }

        return self::KEY_PREFIX . $group;
    }
}
