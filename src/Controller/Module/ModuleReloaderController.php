<?php

namespace App\Controller\Module;

use App\LiveUpdate\EntityCounts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Class ModuleReloaderController
 * @package App\Controller\Module
 */
class ModuleReloaderController extends AbstractController
{
    public function __construct(private readonly EntityCounts $entityCounts)
    {
    }

    #[Route(path: '/module/entity_counts', name: 'entity_counts', methods: ['GET'])]
    public function entityCountsAction(): Response
    {
        return $this->json($this->entityCounts->all(), 200);
    }
}
