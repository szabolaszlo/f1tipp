<?php

namespace App\Controller\Module;

use App\SeasonSummary\TrophyStandings;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SeasonTrophiesController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $doctrine)
    {
    }

    #[Route(path: '/module/season-trophies', name: 'trophies', methods: ['GET'])]
    public function indexAction(): Response
    {
        $users = $this->doctrine
            ->getRepository(\App\Entity\User::class)
            ->getAlternativeChampionshipUsers();

        // a sablon szerkezete: név => {gold, silver, bronze: darabszámnyi elem vagy null, point}
        $userTrophies = [];
        foreach (TrophyStandings::rows($users) as $row) {
            foreach (array_keys(TrophyStandings::VALUES) as $type) {
                $userTrophies[$row['name']][$type] = $row[$type] > 0 ? array_fill(0, $row[$type], true) : null;
            }
            $userTrophies[$row['name']]['point'] = $row['points'];
        }

        return $this->render('controller/module/season_trophies.html.twig',
            [
                'user_trophies' => $userTrophies,
                'trophy_attributes' => TrophyStandings::VALUES,
                'id' => 'trophies'
            ]
        );
    }
}
