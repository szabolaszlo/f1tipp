<?php

namespace App\Tests\Unit\Championship;

use App\Cache\FileCache;
use App\Championship\ChampionshipApiFetcher;
use App\Championship\ChampionshipStandingsStore;
use App\Championship\ChampionshipStandingsUpdater;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A cron (/cron/championship_result_cache_warmer) frissítése: idei pilóta- és konstruktőri tabella (ha az idei
 * pilótatabella üres, a tavalyi), leképezve a widget adatformájára. Csak akkor ír, ha mindkét lista érvényes.
 */
class ChampionshipStandingsUpdaterTest extends TestCase
{
    private const DRIVERS = '{"response":[{"position":1,"points":320,"wins":7,"driver":{"id":20,"name":"Lando Norris","abbr":"NOR","number":4,"image":"i.png"}}]}';
    private const TEAMS = '{"response":[{"position":1,"points":610,"team":{"name":"McLaren Racing"}}]}';
    private const OLD = ['event' => 1, 'driverStandings' => [], 'constructStandings' => [], 'old' => true];

    private string $dir;
    private ChampionshipStandingsStore $store;
    /** @var list<string> */
    private array $calls = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/f1tipp-test-' . bin2hex(random_bytes(4));
        $fileCache = new FileCache(new ParameterBag(['app.file_cache_dir' => $this->dir . '/file-cache']));
        $this->store = new ChampionshipStandingsStore($this->dir . '/championship', $fileCache);
        $this->store->save(self::OLD);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    /** @param array<string, ?string> $responses URL => válasz (null = hálózati / HTTP hiba) */
    private function updater(array $responses): ChampionshipStandingsUpdater
    {
        $fetcher = new class($responses, $this->calls) implements ChampionshipApiFetcher {
            public function __construct(private array $responses, private array &$calls)
            {
            }

            public function fetch(string $url): ?string
            {
                $this->calls[] = $url;

                return $this->responses[$url] ?? null;
            }
        };

        return new ChampionshipStandingsUpdater($fetcher, $this->store);
    }

    private static function drivers(int $year): string
    {
        return sprintf(ChampionshipStandingsUpdater::DRIVER_URL, $year);
    }

    private static function teams(int $year): string
    {
        return sprintf(ChampionshipStandingsUpdater::CONSTRUCT_URL, $year);
    }

    public function test_saves_mapped_standings_on_success(): void
    {
        $ok = $this->updater([self::drivers(2026) => self::DRIVERS, self::teams(2026) => self::TEAMS])->refresh(2026);

        self::assertTrue($ok);
        self::assertSame([
            'event' => 1,
            'driverStandings' => [[
                'position' => 1, 'points' => 320, 'wins' => 7,
                'Driver' => ['driverId' => 20, 'givenName' => 'Lando', 'familyName' => 'Norris', 'code' => 'NOR', 'permanentNumber' => 4, 'image' => 'i.png'],
            ]],
            'constructStandings' => [['position' => 1, 'points' => 610, 'Constructor' => ['name' => 'McLaren Racing']]],
        ], $this->store->get());
        self::assertSame([self::drivers(2026), self::teams(2026)], $this->calls);
    }

    public function test_falls_back_to_previous_season_when_current_is_empty(): void
    {
        $ok = $this->updater([
            self::drivers(2026) => '{"response":[]}',
            self::drivers(2025) => self::DRIVERS,
            self::teams(2025) => self::TEAMS,
        ])->refresh(2026);

        self::assertTrue($ok);
        self::assertSame('Norris', $this->store->get()['driverStandings'][0]['Driver']['familyName']);
        self::assertSame([self::drivers(2026), self::drivers(2025), self::teams(2025)], $this->calls);
    }

    public function test_driver_error_saves_nothing(): void
    {
        self::assertFalse($this->updater([self::teams(2026) => self::TEAMS])->refresh(2026));
        self::assertSame(self::OLD, $this->store->get());
    }

    public function test_team_error_saves_nothing(): void
    {
        self::assertFalse($this->updater([self::drivers(2026) => self::DRIVERS])->refresh(2026));
        self::assertSame(self::OLD, $this->store->get());
    }

    public function test_non_json_saves_nothing(): void
    {
        self::assertFalse($this->updater([self::drivers(2026) => '<html>', self::teams(2026) => self::TEAMS])->refresh(2026));
        self::assertSame(self::OLD, $this->store->get());
    }

    public function test_failed_store_write_reports_failure(): void
    {
        // pl. jogosultság vagy betelt tárhely: a cron ne adjon "OK"-t, ha az állás nem került a tárolóba
        $store = $this->createMock(ChampionshipStandingsStore::class);
        $store->expects($this->once())->method('save')->willReturn(false);
        $fetcher = new class implements ChampionshipApiFetcher {
            public function fetch(string $url): ?string
            {
                return str_contains($url, 'drivers')
                    ? '{"response":[{"position":1,"points":320,"wins":7,"driver":{"id":20,"name":"Lando Norris","abbr":"NOR","number":4,"image":"i.png"}}]}'
                    : '{"response":[{"position":1,"points":610,"team":{"name":"McLaren Racing"}}]}';
            }
        };

        self::assertFalse((new ChampionshipStandingsUpdater($fetcher, $store))->refresh(2026));
    }

    public function test_api_error_with_empty_list_saves_nothing(): void
    {
        // a RapidAPI (api-sports) kvóta- vagy kulcshibánál üres listát ad, a hibát az "errors" mezőben
        $quota = '{"errors":{"requests":"You have reached the request limit for the day"},"response":[]}';
        $ok = $this->updater([self::drivers(2026) => $quota, self::drivers(2025) => $quota, self::teams(2026) => self::TEAMS])->refresh(2026);

        self::assertFalse($ok);
        self::assertSame(self::OLD, $this->store->get());
        self::assertSame([self::drivers(2026)], $this->calls);
    }

    public function test_empty_previous_season_saves_nothing(): void
    {
        $ok = $this->updater([
            self::drivers(2026) => '{"response":[]}',
            self::drivers(2025) => '{"response":[]}',
            self::teams(2025) => self::TEAMS,
        ])->refresh(2026);

        self::assertFalse($ok);
        self::assertSame(self::OLD, $this->store->get());
    }

    public function test_empty_team_list_saves_nothing(): void
    {
        $ok = $this->updater([self::drivers(2026) => self::DRIVERS, self::teams(2026) => '{"response":[]}'])->refresh(2026);

        self::assertFalse($ok);
        self::assertSame(self::OLD, $this->store->get());
    }

    /** "errors" mező nélkül, hogy ne az "errors"-ellenőrzés utasítsa el */
    public static function invalidResponseLists(): array
    {
        return [
            'nincs response' => ['{"get":"rankings/drivers","results":0}'],
            'a response nem lista' => ['{"response":"unavailable"}'],
        ];
    }

    /** @dataProvider invalidResponseLists */
    public function test_missing_response_list_saves_nothing(string $body): void
    {
        $ok = $this->updater([self::drivers(2026) => $body, self::teams(2026) => self::TEAMS])->refresh(2026);

        self::assertFalse($ok);
        self::assertSame(self::OLD, $this->store->get());
        self::assertSame([self::drivers(2026)], $this->calls);
    }
}
