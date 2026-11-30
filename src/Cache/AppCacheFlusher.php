<?php

namespace App\Cache;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Mindhárom cache-réteg ürítése az EasyAdminon kívüli írások után (CLAUDE.md, Caching): a Doctrine 2LC régiói,
 * a ResultCache és a FileCache. A pilóta-VB állása nem a FileCache-ben van (ChampionshipStandingsStore), így megmarad.
 */
class AppCacheFlusher
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly FileCache $fileCache,
    ) {
    }

    public function flushAll(): void
    {
        $this->em->clear();

        $cache = $this->em->getCache();
        if ($cache) {
            $cache->evictEntityRegions();
            $cache->evictCollectionRegions();
            $cache->evictQueryRegions();
        }

        ResultCache::of($this->em)->deleteAll();

        $this->fileCache->clearAll();
    }
}
