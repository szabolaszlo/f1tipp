<?php

namespace App\Twig;

use App\LiveUpdate\LiveRevisionSnapshot;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Class AppExtension
 * @package App\Twig
 */
class AppExtension extends AbstractExtension
{
    /**
     * @return array|TwigFunction|TwigFunction[]
     * Lazy extension: https://symfony.com/doc/4.4/templating/twig_extension.html#creating-lazy-loaded-twig-extensions
     */
    public function getFunctions()
    {
        return [
            new TwigFunction(
                'pointSummaryChartExtension',
                [PointSummaryChartRuntimeExtension::class, 'renderPointSummaryChart'],
                ['is_safe' => ['html']]),
            new TwigFunction(
                'messageWallExtension',
                [MessageWallRuntimeExtension::class, 'renderMessageWall'],
                ['is_safe' => ['html']]),
            new TwigFunction(
                'trophyExtension',
                [TrophyRuntimeExtension::class, 'renderTrophyModule'],
                ['is_safe' => ['html']]),
            new TwigFunction(
                'pointCalculatingInfoExtension',
                [PointCalculatingInfoRuntimeExtension::class, 'renderPointCalculatingInfo'],
                ['is_safe' => ['html']]),
            new TwigFunction(
                'prizeDrawExtension',
                [PrizeDrawRuntimeExtension::class, 'renderPrizeDrawExtension'],
                ['is_safe' => ['html']]),
            new TwigFunction(
                'actualEventsExtension',
                [ActualEventsRuntimeExtension::class, 'renderActualEvents'],
                ['is_safe' => ['html']]),
            new TwigFunction(
                'userChampionshipTableExtension',
                [UserChampionshipTableRuntimeExtension::class, 'renderUserChampionshipTable'],
                ['is_safe' => ['html']]),
            // élő frissítés: a modul data-module-count kiinduló értéke, a kérés eleji pillanatképből
            // (LiveRevisionSnapshot), így a template-beli helye már nem számít
            new TwigFunction(
                'liveUpdateCount',
                [LiveRevisionSnapshot::class, 'sum'])
        ];
    }
}
