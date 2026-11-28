<?php

namespace App\Cache;

use App\Controller\Module\ResultsOfChampionshipController;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Mindhárom cache-réteg ürítése az EasyAdminon kívüli írások után (CLAUDE.md, Caching): a Doctrine 2LC régiói,
 * a ResultCache és a FileCache. A pilóta-VB állása (RapidAPI) megmarad: nem a mi adatunk, és ürítés után a cronig
 * élesen minden oldalbetöltés a RapidAPI-t hívná.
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

        $championship = $this->fileCache->get(ResultsOfChampionshipController::RESULTS_CACHE_KEY);
        $this->fileCache->clearAll();
        if (is_array($championship) && $championship !== []) {
            $this->fileCache->save(ResultsOfChampionshipController::RESULTS_CACHE_KEY, $championship);
        }
    }
}
