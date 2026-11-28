<?php

namespace App\SeasonSummary;

/**
 * Az Eredmények oldal évfülei. Az élő év a legutolsó eredményes esemény éve (a lezárandó szezon), ha még nincs
 * eredmény, az események legnagyobb éve: így a következő szezon előre felvitt eseményei nem nyitnak külön fület,
 * és januárban sem a böngésző órája dönt.
 */
final class SeasonYears
{
    public static function liveYear(?int $closingYear, ?int $currentYear): ?int
    {
        return $closingYear ?? $currentYear;
    }

    /**
     * @param list<int> $savedYears a mentett összesítők évei
     * @return list<int> növekvő, ismétlés nélkül
     */
    public static function tabs(array $savedYears, ?int $liveYear): array
    {
        $years = $liveYear === null ? $savedYears : [...$savedYears, $liveYear];
        $years = array_values(array_unique(array_map('intval', $years)));
        sort($years);

        return $years;
    }
}
