<?php

namespace App\Twig;

use App\Entity\Message;
use App\LiveUpdate\LiveRevisionSnapshot;
use Doctrine\ORM\EntityManagerInterface;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use Twig\Extension\RuntimeExtensionInterface;

class MessageWallRuntimeExtension implements RuntimeExtensionInterface
{
    /**
     * @var EntityManagerInterface
     */
    protected EntityManagerInterface $entityManager;

    /**
     * @var Environment
     */
    protected Environment $twig;

    /**
     * @param EntityManagerInterface $entitryManager
     * @param Environment $twig
     */
    public function __construct(
        EntityManagerInterface $entitryManager,
        Environment $twig,
        private readonly LiveRevisionSnapshot $liveRevisions,
    ) {
        $this->entityManager = $entitryManager;
        $this->twig = $twig;
    }

    /**
     * @param $isUserLogged
     * @return string
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function renderMessageWall($isUserLogged): string
    {
        if ($isUserLogged) {
            // az élő frissítés kiinduló értéke az üzenetek ELŐTT (a kérés eleji pillanatképből; kérés nélkül, pl.
            // konzolból, itt készül): egy közben érkező üzenet így legfeljebb egy felesleges újratöltést okoz,
            // nem vész el (assets/js/module_reload.js)
            $liveCount = $this->liveRevisions->sum('messages');

            return $this->twig->render(
                'controller/module/message_wall/message_wall.html.twig',
                [
                    'id' => 'messageWall',
                    'liveCount' => $liveCount,
                    'messages' => $this->entityManager->getRepository(Message::class)->getMessages()
                ]
            );
        } else {
            return '';
        }
    }
}
