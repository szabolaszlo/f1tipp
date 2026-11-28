<?php

/**
 * Created by PhpStorm.
 * User: Carlos
 * Date: 2016. 12. 26.
 * Time: 20:41
 */

namespace App\Controller\Module;

use App\Results\WeekendResultTables;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Class Results
 * @package App\Controller\Page\Results
 */
class ResultsController extends AbstractController
{
    #[Route(path: '/module/results', name: 'results', methods: ['GET'])]
    public function indexAction(WeekendResultTables $weekendResultTables): Response
    {
        return $this->render('controller/module/results.html.twig', [
            'id' => 'results',
        ] + $weekendResultTables->load($this->getUser()));
    }
}
