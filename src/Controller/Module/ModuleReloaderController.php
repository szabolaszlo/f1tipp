<?php

namespace App\Controller\Module;

use App\LiveUpdate\LiveRevisionSnapshot;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Az élő frissítés lekérdezése (assets/js/module_reload.js, 3 s-onként): a csoportok revíziói, SQL nélkül.
 * A kérés eleji pillanatképből jön (LiveRevisionSnapshot), így a pool kérésenként egyszer olvasódik.
 * Az URL és a kulcsok (results, bets, trophies, messages) a darabszámos időkből maradtak.
 */
class ModuleReloaderController extends AbstractController
{
    public function __construct(private readonly LiveRevisionSnapshot $liveRevisions)
    {
    }

    #[Route(path: '/module/entity_counts', name: 'entity_counts', methods: ['GET'])]
    public function entityCountsAction(): Response
    {
        return $this->json($this->liveRevisions->all(), 200);
    }
}
