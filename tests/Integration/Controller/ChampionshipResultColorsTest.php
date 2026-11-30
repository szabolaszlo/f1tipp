<?php

namespace App\Tests\Integration\Controller;

use App\Cache\FileCache;
use App\Championship\ChampionshipApiFetcher;
use App\Championship\ChampionshipStandingsStore;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Az oldalsáv pilóta-VB widgetje (/module/championship_result) csak a tárolóból olvas: a látogató kérése soha nem
 * hív RapidAPI-t, üres tárolónál "nem elérhető" (200). A RapidAPI-t csak a cron hívja.
 */
class ChampionshipResultColorsTest extends WebTestCase
{
    private const STANDINGS = [
        'event' => 1,
        'driverStandings' => [[
            'position' => 1, 'points' => 421, 'wins' => 8,
            'Driver' => ['driverId' => 1, 'givenName' => 'Max', 'familyName' => 'Verstappen', 'code' => 'VER', 'permanentNumber' => 1, 'image' => ''],
        ], [
            'position' => 2, 'points' => 10, 'wins' => 0,
            'Driver' => ['driverId' => 2, 'givenName' => 'Jack', 'familyName' => 'Doohan', 'code' => 'DOO', 'permanentNumber' => 7, 'image' => ''],
        ]],
        'constructStandings' => [[
            'position' => 1, 'points' => 833, 'Constructor' => ['name' => 'McLaren Racing'],
        ]],
    ];

    /** @var string|null ideiglenes könyvtár: a tároló és a FileCache itt dolgozik, nem a dev/éles közös var/cache-ben */
    private $tmpDir;
    private KernelBrowser $client;
    private ChampionshipStandingsStore $store;
    private array $sharedBefore;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->sharedBefore = $this->sharedState();

        $this->tmpDir = sys_get_temp_dir() . '/f1tipp-test-' . uniqid();
        $fileCache = new FileCache(new ParameterBag(['app.file_cache_dir' => $this->tmpDir . '/file-cache']));
        $this->store = new ChampionshipStandingsStore($this->tmpDir . '/championship', $fileCache);
        static::getContainer()->set(FileCache::class, $fileCache);
        static::getContainer()->set(ChampionshipStandingsStore::class, $this->store);
    }

    private function fetcherExpecting(int $calls, ?string $response = null): void
    {
        $fetcher = $this->createMock(ChampionshipApiFetcher::class);
        $fetcher->expects($this->exactly($calls))->method('fetch')->willReturn($response);
        static::getContainer()->set(ChampionshipApiFetcher::class, $fetcher);
    }

    private function widget(): array
    {
        $this->client->request('GET', '/module/championship_result');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        return json_decode($this->client->getResponse()->getContent(), true);
    }

    public function test_standings_include_team_colors(): void
    {
        $this->fetcherExpecting(0);
        $this->store->save(self::STANDINGS);

        $data = $this->widget();

        self::assertTrue($data['available']);
        self::assertSame('resultsOfChampionship', $data['id']);
        self::assertSame('#3671C6', $data['driverStandings'][0]['teamColor']);
        self::assertSame('#6b6b78', $data['driverStandings'][1]['teamColor']);
        self::assertSame('#FF8000', $data['constructStandings'][0]['teamColor']);
    }

    public function test_empty_store_answers_unavailable_without_calling_the_api(): void
    {
        $this->fetcherExpecting(0);

        self::assertSame(['id' => 'resultsOfChampionship', 'available' => false], $this->widget());
    }

    public function test_incomplete_store_does_not_fail(): void
    {
        $this->fetcherExpecting(0);
        $this->store->save(['event' => 1]);

        $data = $this->widget();

        self::assertTrue($data['available']);
    }

    public function test_cron_answers_503_and_keeps_store_when_api_fails(): void
    {
        $this->fetcherExpecting(1, null);
        $this->store->save(self::STANDINGS);

        $this->client->request('GET', '/cron/championship_result_cache_warmer');

        self::assertSame(503, $this->client->getResponse()->getStatusCode());
        self::assertSame(self::STANDINGS, $this->store->get());
    }

    /**
     * A dev/éles közös tároló és FileCache fájljai (útvonal => módosítási idő): a teszt egyiket sem írhatja.
     * Adaptert szándékosan nem példányosít: a FilesystemAdapter konstruktora létrehozná a mappát, a phpunit pedig
     * root-ként fut, így a php-fpm (www-data) utána nem tudna beleírni.
     */
    /**
     * A közös var/cache/championship minden fájlja, és a var/cache/file-cache-ből csak a régi kulcs fájlja: a
     * file-cache többi fájlját egy nyitott dev fül (online-jelzés, modulok) a teszt alatt is írhatja.
     * Csak olvas, mappát nem hoz létre (a docker exec rootként futna).
     */
    private function sharedState(): array
    {
        $root = static::getContainer()->getParameter('kernel.project_dir') . '/var/cache';
        $files = [];
        foreach (['championship', 'file-cache'] as $dir) {
            if (!is_dir($root . '/' . $dir)) {
                $files[$dir] = 'nincs';
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($dir === 'file-cache' && !self::isLegacyKeyFile($file->getPathname())) {
                    continue;
                }
                $files[$file->getPathname()] = $file->getMTime();
            }
        }
        ksort($files);

        return $files;
    }

    /** a FilesystemAdapter fájljának 2. sora a kulcs */
    private static function isLegacyKeyFile(string $path): bool
    {
        $handle = @fopen($path, 'r');
        if ($handle === false) {
            return false;
        }
        fgets($handle);
        $key = rtrim((string) fgets($handle), "\n");
        fclose($handle);

        return rawurldecode($key) === ChampionshipStandingsStore::LEGACY_FILE_CACHE_KEY;
    }

    protected function tearDown(): void
    {
        self::assertSame($this->sharedBefore, $this->sharedState(), 'a teszt nem írhat a dev/éles közös var/cache könyvtárakba');
        if ($this->tmpDir !== null) {
            (new Filesystem())->remove($this->tmpDir);
        }
        parent::tearDown();
    }
}
