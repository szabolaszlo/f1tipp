<?php

namespace App\SeasonSummary;

/**
 * A mentett év válaszának ETag-je a kirajzolt HTML-ből: így az adat, a sablon, a fordítás vagy a CSS-osztályok
 * bármely változása (pl. egy deploy után) új ETag-et ad, és a böngésző nem a régi markupot kapja vissza 304-gyel.
 */
final class SummaryEtag
{
    public static function of(string $renderedHtml): string
    {
        return md5($renderedHtml);
    }
}
