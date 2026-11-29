<?php

namespace App\Controller\Module;

use App\LiveUpdate\LiveRevisions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Az élő frissítés lekérdezése (assets/js/module_reload.js, 3 s-onként): a csoportok revíziói, SQL nélkül.
 * Az URL és a kulcsok (results, bets, trophies, messages) a darabszámos időkből maradtak, a JS nem változott.
 */
class ModuleReloaderController extends AbstractController
{
    public function __construct(private readonly LiveRevisions $liveRevisions)
    {
    }

    #[Route(path: '/module/entity_counts', name: 'entity_counts', methods: ['GET'])]
    public function entityCountsAction(): Response
    {
        return $this->json($this->liveRevisions->all(), 200);
    }
}
