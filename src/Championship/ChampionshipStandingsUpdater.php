<?php

namespace App\Championship;

use App\Display\DriverName;

/**
 * A pilóta-VB állás frissítése a RapidAPI-ból; csak a cron hívja (/cron/championship_result_cache_warmer).
 *
 * Az aktuális szezon; az első futam előtt (üres pilótatabella) a tavalyi. Hibás vagy hiányos API-válasznál
 * (hálózati hiba, nem JSON, nincs "response" lista, kitöltött "errors" mező – a RapidAPI így jelzi a kvóta- és
 * kulcshibát, üres listával –, üres tabella) semmit nem ír: a korábbi állás marad a következő sikeres futásig,
 * félig frissített állapot nincs.
 */
class ChampionshipStandingsUpdater
{
    public const DRIVER_URL = 'https://api-formula-1.p.rapidapi.com/rankings/drivers?season=%d';
    public const CONSTRUCT_URL = 'https://api-formula-1.p.rapidapi.com/rankings/teams?season=%d';

    public function __construct(
        private readonly ChampionshipApiFetcher $fetcher,
        private readonly ChampionshipStandingsStore $store,
    ) {
    }

    /** @return bool true, ha az új állás mentve; false, ha az API hibát adott vagy a mentés nem sikerült */
    public function refresh(int $currentYear): bool
    {
        $season = $currentYear;
        $drivers = $this->fetchRanking(sprintf(self::DRIVER_URL, $season));

        if ($drivers === []) {
            $season--;
            $drivers = $this->fetchRanking(sprintf(self::DRIVER_URL, $season));
        }

        if ($drivers === null || $drivers === []) {
            return false;
        }

        $teams = $this->fetchRanking(sprintf(self::CONSTRUCT_URL, $season));

        if ($teams === null || $teams === []) {
            return false;
        }

        $driverStandings = [];
        foreach ($drivers as $item) {
            $name = DriverName::split((string) $item['driver']['name']);
            $driverStandings[] = [
                'position' => $item['position'],
                'points' => $item['points'],
                'wins' => $item['wins'],
                'Driver' => [
                    'driverId' => $item['driver']['id'],
                    'givenName' => $name['givenName'],
                    'familyName' => $name['familyName'],
                    'code' => $item['driver']['abbr'],
                    'permanentNumber' => $item['driver']['number'],
                    'image' => $item['driver']['image'],
                ],
            ];
        }

        $constructStandings = [];
        foreach ($teams as $item) {
            $constructStandings[] = [
                'position' => $item['position'],
                'points' => $item['points'],
                'Constructor' => [
                    'name' => $item['team']['name'],
                ],
            ];
        }

        return $this->store->save([
            'event' => 1,
            'driverStandings' => $driverStandings,
            'constructStandings' => $constructStandings,
        ]);
    }

    /** @return array|null a "response" lista, vagy null, ha az API hibát vagy érvénytelen választ adott */
    private function fetchRanking(string $url): ?array
    {
        $body = $this->fetcher->fetch($url);
        if ($body === null) {
            return null;
        }

        $data = json_decode($body, true);

        if (!is_array($data) || !empty($data['errors'])) {
            return null;
        }

        return is_array($data['response'] ?? null) ? $data['response'] : null;
    }
}
