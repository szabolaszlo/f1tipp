<?php

/**
 * Created by PhpStorm.
 * User: Carlos
 * Date: 2017. 03. 25.
 * Time: 11:06
 */

namespace App\Controller\Module;

use App\Championship\ChampionshipStandingsStore;
use App\Championship\ChampionshipStandingsUpdater;
use App\Display\TeamColorProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Az oldalsáv pilóta- és konstruktőri VB-je (ChampionshipResult.vue, minden oldalon).
 *
 * A widget csak a tárolóból olvas, a RapidAPI-t csak a cron hívja: a látogató kérése így soha nem vár külső
 * API-ra (elérhetetlen API mellett korábban 6 s volt kérésenként, minden kérésnél újra).
 */
class ResultsOfChampionshipController extends AbstractController
{
    /** üres tárolónál "nem elérhető" (200: várt állapot a cron első futásáig, nem szerverhiba) */
    #[Route(path: 'module/championship_result', name: 'championship_result', methods: ['GET'])]
    public function indexAction(ChampionshipStandingsStore $store, TeamColorProvider $teamColors): JsonResponse
    {
        $data = $store->get();

        if ($data === null) {
            return new JsonResponse(['id' => 'resultsOfChampionship', 'available' => false]);
        }

        foreach ($data['driverStandings'] ?? [] as $i => $standing) {
            $data['driverStandings'][$i]['teamColor'] = $teamColors->colorForDriver((string)($standing['Driver']['code'] ?? ''));
        }

        foreach ($data['constructStandings'] ?? [] as $i => $standing) {
            $data['constructStandings'][$i]['teamColor'] = $teamColors->colorForTeam((string)($standing['Constructor']['name'] ?? ''));
        }

        $data['id'] = 'resultsOfChampionship';
        $data['available'] = true;

        return new JsonResponse($data);
    }

    /** élesben a Nethely cronja hívja 15 percenként; API-hibánál 503, és a korábbi állás marad */
    #[Route(path: 'cron/championship_result_cache_warmer', name: 'championship_result_cache_warmer', methods: ['GET'])]
    public function getResultsAction(ChampionshipStandingsUpdater $updater): Response
    {
        if (!$updater->refresh((int) date('Y'))) {
            return new Response('RapidAPI error', Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return new Response('OK', 200);
    }
}
