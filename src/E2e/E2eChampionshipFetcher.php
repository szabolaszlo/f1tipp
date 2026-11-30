<?php

namespace App\E2e;

use App\Championship\ChampionshipApiFetcher;

/**
 * E2E: a RapidAPI helyett a pilóta-VB forgatókönyvek által írt fájlokat adja (config/services_e2e.yaml köti be a
 * ChampionshipApiFetcher helyére). Hiányzó fájl = elérhetetlen API. Minden hívást naplóz (calls.log), így az e2e
 * ellenőrizheti, hogy a látogatás nem hívott API-t.
 */
class E2eChampionshipFetcher implements ChampionshipApiFetcher
{
    private const CALLS_FILE = 'calls.log';

    public function __construct(private readonly string $dir)
    {
    }

    public function fetch(string $url): ?string
    {
        if (!preg_match('#/rankings/(drivers|teams)\?season=(\d{4})$#', $url, $m)) {
            throw new \LogicException(sprintf('E2E: unexpected external request: %s', $url));
        }

        $this->ensureDir();
        file_put_contents($this->dir . '/' . self::CALLS_FILE, $url . "\n", FILE_APPEND | LOCK_EX);

        $path = sprintf('%s/%s-%s.json', $this->dir, $m[1], $m[2]);
        if (!is_file($path)) {
            return null;
        }

        $content = file_get_contents($path);

        return $content === false ? null : $content;
    }

    /** @param array<string, string> $files fájlnév (pl. drivers-2026.json) => tartalom; a többi API-fájl törlődik */
    public function writeApi(array $files): void
    {
        $this->reset();
        $this->ensureDir();
        foreach ($files as $name => $content) {
            file_put_contents($this->dir . '/' . $name, $content);
        }
    }

    /** API-fájlok és hívásnapló törlése (minden seed elején): elérhetetlen API, nulla hívás */
    public function reset(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
    }

    /** @return list<string> a hívott URL-ek, sorrendben */
    public function calls(): array
    {
        $path = $this->dir . '/' . self::CALLS_FILE;

        return is_file($path) ? array_values(array_filter(explode("\n", (string) file_get_contents($path)))) : [];
    }

    private function ensureDir(): void
    {
        if (!is_dir($this->dir) && !mkdir($this->dir, 0777, true) && !is_dir($this->dir)) {
            throw new \RuntimeException(sprintf('E2E: cannot create %s', $this->dir));
        }
    }
}
