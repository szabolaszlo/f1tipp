<?php

namespace App\E2e;

use App\Cache\FileCache;
use App\Championship\ChampionshipStandingsStore;

/**
 * E2E pilóta-VB állapotok (championship_standings.feature): a tároló tartalma és a RapidAPI fájlból adott válasza.
 * Az alapállást (Verstappen 300, McLaren 500) minden seed az E2eFixtures::clearCaches()-ben írja a tárolóba.
 */
class E2eChampionship
{
    private const QUOTA_ERROR = '{"errors":{"requests":"You have reached the request limit for the day"},"response":[]}';

    public const STORE_STATES = ['default', 'empty', 'legacy', 'readonly'];
    public const API_STATES = ['ok', 'preseason', 'down', 'garbage', 'no-response', 'quota', 'drivers-only', 'empty-teams'];

    public function __construct(
        private readonly ChampionshipStandingsStore $store,
        private readonly FileCache $fileCache,
        private readonly E2eChampionshipFetcher $fetcher,
        private readonly string $championshipDir,
    ) {
    }

    /**
     * Minden seed elején (E2eFixtures::clearCaches): a tároló újra írható, a fájlos RapidAPI elérhetetlen, a
     * hívásnapló üres. Az alapállást a hívó írja be.
     */
    public function reset(): void
    {
        $this->setWritable(true);
        $this->fetcher->reset();
    }

    /**
     * legacy: üres tároló, az alapállás a régi FileCache-kulcson (deploy előtti állapot);
     * readonly: alapállás, de a tároló mappája nem írható (jogosultság, betelt tárhely)
     */
    public function store(string $state): void
    {
        match ($state) {
            'default' => $this->store->save(E2eFixtures::championshipStandings()),
            'empty' => $this->empty(),
            'legacy' => $this->legacy(),
            'readonly' => $this->readonly(),
            default => throw new \InvalidArgumentException(sprintf('Unknown store state "%s". Valid: %s', $state, implode(', ', self::STORE_STATES))),
        };
    }

    public function api(string $state, int $year): void
    {
        $drivers = fn (array $rows) => json_encode(['response' => array_map(fn (array $r) => [
            'position' => $r[0], 'points' => $r[1], 'wins' => $r[2],
            'driver' => ['id' => $r[0], 'name' => $r[3], 'abbr' => $r[4], 'number' => $r[0], 'image' => ''],
        ], $rows)], JSON_THROW_ON_ERROR);
        $teams = fn (array $rows) => json_encode(['response' => array_map(fn (array $r) => [
            'position' => $r[0], 'points' => $r[1], 'team' => ['name' => $r[2]],
        ], $rows)], JSON_THROW_ON_ERROR);

        $current = $drivers([[1, 320, 7, 'Lando Norris', 'NOR'], [2, 300, 6, 'Max Verstappen', 'VER']]);
        $currentTeams = $teams([[1, 610, 'McLaren Racing'], [2, 400, 'Red Bull Racing']]);

        $files = match ($state) {
            'ok' => ["drivers-$year.json" => $current, "teams-$year.json" => $currentTeams],
            'preseason' => [
                "drivers-$year.json" => '{"response":[]}',
                'drivers-' . ($year - 1) . '.json' => $drivers([[1, 290, 6, 'Oscar Piastri', 'PIA'], [2, 280, 5, 'Lando Norris', 'NOR']]),
                'teams-' . ($year - 1) . '.json' => $teams([[1, 580, 'McLaren Racing']]),
            ],
            'down' => [],
            'garbage' => ["drivers-$year.json" => '<html><body>502 Bad Gateway</body></html>', "teams-$year.json" => $currentTeams],
            // "errors" nélkül, hogy a hiányzó listát magát ellenőrizze (a kitöltött "errors" a "quota" állapot)
            'no-response' => ["drivers-$year.json" => '{"get":"rankings/drivers","results":0}', "teams-$year.json" => $currentTeams],
            // a RapidAPI (api-sports) kvóta- és kulcshibája: üres lista, a hiba az "errors" mezőben
            'quota' => [
                "drivers-$year.json" => self::QUOTA_ERROR,
                'drivers-' . ($year - 1) . '.json' => self::QUOTA_ERROR,
                "teams-$year.json" => self::QUOTA_ERROR,
            ],
            'drivers-only' => ["drivers-$year.json" => $current],
            'empty-teams' => ["drivers-$year.json" => $current, "teams-$year.json" => '{"errors":[],"response":[]}'],
            default => throw new \InvalidArgumentException(sprintf('Unknown API state "%s". Valid: %s', $state, implode(', ', self::API_STATES))),
        };

        $this->fetcher->writeApi($files);
    }

    /** @return list<string> */
    public function calls(): array
    {
        return $this->fetcher->calls();
    }

    /** üres tároló, és régi kulcs sincs, amit átvehetne */
    private function empty(): void
    {
        $this->fileCache->clearAll();
        $this->store->clear();
    }

    private function readonly(): void
    {
        $this->store->save(E2eFixtures::championshipStandings());
        $this->setWritable(false);
    }

    /**
     * Csak a tároló mappáját és az első szintű almappáit (FilesystemAdapter: "@") teszi írásvédetté: az adapter ott
     * hozza létre az ideiglenes fájlt, ezért az írás elbukik. Ha egy Symfony-frissítés ezt megváltoztatja, a
     * "readonly" forgatókönyv hangosan elbukik (a cron OK-t ad), nem csendben megy át.
     */
    private function setWritable(bool $writable): void
    {
        if (!is_dir($this->championshipDir)) {
            return;
        }
        $dirs = [$this->championshipDir, ...(glob($this->championshipDir . '/*', GLOB_ONLYDIR) ?: [])];
        foreach ($dirs as $dir) {
            chmod($dir, $writable ? 0777 : 0555);
        }
    }

    private function legacy(): void
    {
        $this->empty();
        $this->fileCache->save(ChampionshipStandingsStore::LEGACY_FILE_CACHE_KEY, E2eFixtures::championshipStandings());
    }
}
