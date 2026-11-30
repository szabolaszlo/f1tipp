<?php

namespace App\Championship;

use App\Cache\FileCache;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;

/**
 * Az oldalsáv pilóta- és konstruktőri VB állása (RapidAPI), saját mappában.
 *
 * Nem a FileCache-ben van: a FileCache::clearAll() (eredmény módosítása, újraszámolás, bajnoki pont mentése,
 * kézi cache-ürítés) nem törölheti, mert az állást csak a cron tölti újra (ChampionshipStandingsUpdater), a
 * látogató kérése soha nem hív API-t. A mappa a kernel cache-könyvtárán kívül van (app.championship_dir), így a
 * deploy utáni var/cache/prod törlés sem érinti.
 */
class ChampionshipStandingsStore
{
    /** a régi tárolás FileCache-kulcsa; üres tárolónál egyszer átvesszük (deploy utáni átállás, a 2027-es szezonban törölhető) */
    public const LEGACY_FILE_CACHE_KEY = 'result_of_championship';

    private const KEY = 'standings';

    private readonly FilesystemAdapter $adapter;

    public function __construct(string $championshipDir, private readonly FileCache $fileCache)
    {
        $this->adapter = new FilesystemAdapter('', 0, $championshipDir);
    }

    /** a tárolt állás, vagy null, ha még nincs */
    public function get(): ?array
    {
        $item = $this->adapter->getItem(self::KEY);
        if ($item->isHit() && is_array($item->get()) && $item->get() !== []) {
            return $item->get();
        }

        $legacy = $this->fileCache->get(self::LEGACY_FILE_CACHE_KEY);
        if (is_array($legacy) && $legacy !== []) {
            $this->save($legacy);

            return $legacy;
        }

        return null;
    }

    /** @return bool false, ha az írás nem sikerült (jogosultság, betelt tárhely) */
    public function save(array $standings): bool
    {
        return $this->adapter->save($this->adapter->getItem(self::KEY)->set($standings));
    }

    /** csak e2e: üres tároló */
    public function clear(): void
    {
        $this->adapter->clear();
    }
}
