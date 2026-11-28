<?php

namespace App\SeasonSummary;

/**
 * Az évi összesítő JSON-jának (1-es séma) ellenőrzése és tartalmi összevetése.
 *
 * Szerkezet: {schemaVersion, year, standings: [{key: main|alternative, rows: [{place, name, points, trophies?}]}],
 * trophies: null|{values, rows}, bestOf: [{key: qualify|race|weekend, rows: [{names: [..], points}]}]}
 */
final class SummarySchema
{
    public const VERSION = 1;

    /** az összevetésben számító kulcsok (az év és a sémaverzió nem tartalom) */
    private const CONTENT_KEYS = ['standings', 'trophies', 'bestOf'];

    /**
     * @throws \InvalidArgumentException ha az adat nem az 1-es séma szerinti
     */
    public static function assertValid(array $data): void
    {
        if (($data['schemaVersion'] ?? null) !== self::VERSION) {
            throw new \InvalidArgumentException('Ismeretlen sémaverzió: ' . var_export($data['schemaVersion'] ?? null, true));
        }

        $standings = $data['standings'] ?? null;
        if (!is_array($standings) || !in_array('main', array_column($standings, 'key'), true)) {
            throw new \InvalidArgumentException('Hiányzik a "main" pontverseny.');
        }
        foreach ($standings as $block) {
            foreach (self::rows($block) as $row) {
                if (!is_array($row) || !isset($row['place'], $row['name'], $row['points'])) {
                    throw new \InvalidArgumentException('Hiányos pontverseny-sor a(z) "' . ($block['key'] ?? '?') . '" blokkban.');
                }
            }
        }

        $trophies = $data['trophies'] ?? null;
        if ($trophies !== null && (!is_array($trophies) || !is_array($trophies['values'] ?? null) || !is_array($trophies['rows'] ?? null))) {
            throw new \InvalidArgumentException('A "trophies" se nem null, se nem {values, rows}.');
        }

        $bestOf = $data['bestOf'] ?? [];
        if (!is_array($bestOf)) {
            throw new \InvalidArgumentException('A "bestOf" nem lista.');
        }
        foreach ($bestOf as $block) {
            foreach (self::rows($block) as $row) {
                if (!is_array($row) || !is_array($row['names'] ?? null) || $row['names'] === [] || !isset($row['points'])) {
                    throw new \InvalidArgumentException('Hiányos legjobbak-sor a(z) "' . ($block['key'] ?? '?') . '" blokkban.');
                }
            }
        }
    }

    /**
     * Igaz, ha a két összesítő tartalma (standings, trophies, bestOf) szigorúan egyezik.
     */
    public static function sameContent(array $a, array $b): bool
    {
        foreach (self::CONTENT_KEYS as $key) {
            if (($a[$key] ?? null) !== ($b[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private static function rows(mixed $block): array
    {
        if (!is_array($block) || !is_array($block['rows'] ?? null)) {
            throw new \InvalidArgumentException('Hiányos blokk: nincs "rows" lista.');
        }

        return $block['rows'];
    }
}
