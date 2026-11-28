<?php

namespace App\Controller\Module;

use App\Entity\Result;
use App\Repository\SeasonSummaryRepository;
use App\Results\WeekendResultTables;
use App\Season\SeasonFactsProvider;
use App\SeasonSummary\SeasonSummaryBuilder;
use App\SeasonSummary\SeasonYears;
use App\SeasonSummary\SummaryEtag;
use App\SeasonSummary\SummarySchema;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Az Eredmények oldal évei: a mentett összesítők (season_summary) és az élő év.
 */
class SeasonController extends AbstractController
{
    public function __construct(
        private readonly SeasonSummaryRepository $summaries,
        private readonly SeasonFactsProvider $seasonFacts,
    ) {
    }

    /** az évfülek: a mentett évek ∪ az élő év, növekvő; alapból az utolsó van kiválasztva */
    #[Route(path: '/api/seasons', name: 'api_seasons', methods: ['GET'])]
    public function seasons(): JsonResponse
    {
        $years = SeasonYears::tabs($this->summaries->findYears(), $this->liveYear());

        return $this->json(['years' => $years, 'selected' => $years === [] ? null : end($years)]);
    }

    /**
     * Mentett év: csak az összesítő (no-cache + a kirajzolt HTML-ből számolt ETag: mindig újraellenőrzött, változatlanul 304). Az élő év mentés nélkül: az élő összesítő,
     * alatta a hétvégi táblák (cache-fejléc nélkül, mint a /module/results). Minden más év: 404.
     */
    #[Route(path: '/module/season/{year}', name: 'season', requirements: ['year' => '\d{4}'], methods: ['GET'])]
    public function season(
        int $year,
        Request $request,
        SeasonSummaryBuilder $builder,
        WeekendResultTables $weekendResultTables,
        EntityManagerInterface $em,
    ): Response {
        $saved = $this->summaries->find($year);

        if ($saved !== null) {
            // no-cache + ETag: a böngésző minden alkalommal újraellenőriz (mentés/törlés után azonnal friss), változatlan
            // tartalomnál 304-et kap. Az ETag a kirajzolt HTML-ből készül (pár ms), így egy sablonváltozás is látszik.
            // (A session-listener a választ úgyis private, max-age=0-ra írja, mert minden látogató kap sessiont.)
            $response = $this->render('controller/module/season.html.twig', $this->summaryView($year, $saved->getData(), true));
            $response->headers->addCacheControlDirective('no-cache');
            $response->setEtag(SummaryEtag::of((string) $response->getContent()));
            $response->isNotModified($request);

            return $response;
        }

        if ($year !== $this->liveYear()) {
            throw new NotFoundHttpException(sprintf('Nincs összesítő a(z) %d. évre.', $year));
        }

        // új szezon, még nincs eredmény: csak a hétvégi táblák helye ("nincs eredmény" üzenet)
        $hasResults = (int) $em->getRepository(Result::class)->getResultCount() > 0;

        return $this->render('controller/module/season.html.twig', [
            'id' => 'results',
            'live' => true,
        ] + ($hasResults ? $this->summaryView($year, $builder->build($year), false) : ['year' => $year])
            + $weekendResultTables->load($this->getUser()));
    }

    private function liveYear(): ?int
    {
        ['closingYear' => $closingYear, 'currentYear' => $currentYear] = $this->seasonFacts->years();

        return SeasonYears::liveYear($closingYear, $currentYear);
    }

    /** a _summary változói; a nem 1-es sémájú vagy hiányos adat hibapanelt kap, nem félig kirajzolt tartalmat */
    private function summaryView(int $year, array $data, bool $archived): array
    {
        try {
            SummarySchema::assertValid($data);
        } catch (\InvalidArgumentException) {
            return ['year' => $year, 'summary' => null, 'unreadable' => true, 'archived' => $archived];
        }

        return ['year' => $year, 'summary' => $data, 'unreadable' => false, 'archived' => $archived];
    }
}
