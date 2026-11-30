<?php

namespace App\Championship;

/**
 * A pilóta-VB forrás (RapidAPI) letöltése. Élesben RapidApiFetcher, e2e-ben App\E2e\E2eChampionshipFetcher
 * (config/services_e2e.yaml). Csak a cron hívja (ChampionshipStandingsUpdater), látogatói kérés soha.
 */
interface ChampionshipApiFetcher
{
    /** a nyers választörzs, vagy null bármilyen hálózati vagy HTTP hibánál */
    public function fetch(string $url): ?string;
}
