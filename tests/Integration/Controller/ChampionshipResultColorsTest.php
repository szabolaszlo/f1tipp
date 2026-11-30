<?php

namespace App\Tests\Integration\Controller;

use App\Cache\FileCache;
use App\Championship\ChampionshipApiFetcher;
use App\Championship\ChampionshipStandingsStore;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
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

    /** a dev/éles közös tároló és FileCache-kulcs állapota: a teszt egyiket sem írhatja */
    private function sharedState(): array
    {
        $root = static::getContainer()->getParameter('kernel.project_dir') . '/var/cache';

        return [
            (new FilesystemAdapter('', 0, $root . '/championship'))->getItem('standings')->isHit(),
            (new FilesystemAdapter('', 0, $root . '/file-cache'))->getItem(ChampionshipStandingsStore::LEGACY_FILE_CACHE_KEY)->isHit(),
        ];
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
