<?php

namespace App\Tests\Unit\Championship;

use App\Cache\FileCache;
use App\Championship\ChampionshipStandingsStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A pilóta-VB állás saját tárolója: a FileCache::clearAll() (admin mentés, újraszámolás, cache-ürítés) nem törli,
 * és üres tárolónál egyszer átveszi a régi FileCache-kulcsot (deploy utáni átállás).
 */
class ChampionshipStandingsStoreTest extends TestCase
{
    private const STANDINGS = [
        'event' => 1,
        'driverStandings' => [['position' => 1, 'points' => 300, 'wins' => 6, 'Driver' => ['familyName' => 'Verstappen']]],
        'constructStandings' => [['position' => 1, 'points' => 500, 'Constructor' => ['name' => 'McLaren']]],
    ];

    private string $dir;
    private FileCache $fileCache;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/f1tipp-test-' . bin2hex(random_bytes(4));
        $this->fileCache = new FileCache(new ParameterBag(['app.file_cache_dir' => $this->dir . '/file-cache']));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    private function store(): ChampionshipStandingsStore
    {
        return new ChampionshipStandingsStore($this->dir . '/championship', $this->fileCache);
    }

    public function test_empty_store_returns_null(): void
    {
        self::assertNull($this->store()->get());
    }

    public function test_saved_standings_are_returned(): void
    {
        self::assertTrue($this->store()->save(self::STANDINGS));

        self::assertSame(self::STANDINGS, $this->store()->get());
    }

    public function test_file_cache_clear_all_keeps_standings(): void
    {
        $this->store()->save(self::STANDINGS);

        $this->fileCache->clearAll();

        self::assertSame(self::STANDINGS, $this->store()->get());
    }

    public function test_takes_over_legacy_file_cache_key_once(): void
    {
        $this->fileCache->save(ChampionshipStandingsStore::LEGACY_FILE_CACHE_KEY, self::STANDINGS);

        self::assertSame(self::STANDINGS, $this->store()->get());

        // átmásolta: a régi kulcs törlése után is megvan
        $this->fileCache->clearAll();
        self::assertSame(self::STANDINGS, $this->store()->get());
    }

    public function test_empty_legacy_value_is_not_taken_over(): void
    {
        // a FileCache miss-értéke []: ezt nem szabad állásként átvenni (egy elmentett [] a második olvasáskor jönne vissza)
        $store = $this->store();

        self::assertNull($store->get());
        self::assertNull($store->get());
    }

    public function test_clear_empties_store(): void
    {
        $store = $this->store();
        $store->save(self::STANDINGS);

        $store->clear();

        self::assertNull($store->get());
    }
}
