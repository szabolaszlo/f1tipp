<?php

namespace App\Controller\Admin;

use App\Cache\AppCacheFlusher;
use App\Entity\SeasonSummary;
use App\Repository\SeasonSummaryRepository;
use App\Season\SeasonFactsProvider;
use App\SeasonSummary\SeasonSummaryBuilder;
use App\SeasonSummary\SeasonSummaryStatus;
use App\SeasonSummary\SeasonYears;
use App\SeasonSummary\SummarySchema;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Karbantartás → Szezon-összesítők (ROLE_SUPER_ADMIN): a mentett évek és az élő év állapota, az élő év
 * generálása (előnézet → mentés) és a mentett évek törlése. Az admin kontextusban a /admin?routeName=season_summary
 * címen érhető el (MenuItem::linkToRoute). A mentés mindig a szerveren, az élő adatokból generál újra: a böngészőből
 * nem jön adat. Minden írás után mindhárom cache-réteg ürül (az írás az EasyAdminon kívül történik).
 */
#[IsGranted('ROLE_SUPER_ADMIN')]
class SeasonSummaryController extends AbstractController
{
    public function __construct(
        private readonly SeasonSummaryRepository $summaries,
        private readonly SeasonFactsProvider $seasonFacts,
        private readonly SeasonSummaryStatus $status,
        private readonly SeasonSummaryBuilder $builder,
    ) {
    }

    #[Route(path: '/admin/maintenance/season_summary', name: 'season_summary', methods: ['GET'])]
    public function indexAction(): Response
    {
        ['closingYear' => $closingYear, 'currentYear' => $currentYear] = $this->seasonFacts->years();
        $liveYear = SeasonYears::liveYear($closingYear, $currentYear);

        $rows = [];
        foreach ($this->summaries->findBy([], ['year' => 'DESC']) as $saved) {
            $rows[$saved->getYear()] = ['year' => $saved->getYear(), 'saved' => $saved];
        }
        if ($liveYear !== null && !isset($rows[$liveYear])) {
            $rows[$liveYear] = ['year' => $liveYear, 'saved' => null];
        }
        krsort($rows);

        foreach ($rows as $year => &$row) {
            $row['live'] = $year === $liveYear;
            $row['missing'] = $row['live'] ? $this->status->missingResults($year) : null;
            // csak az élő (lezárandó) szezonhoz van élő adat: a nullázás után már nincs mivel összevetni
            $row['stale'] = $row['live'] && $closingYear === $year && $row['saved'] !== null
                && $this->status->isStale($row['saved'], $this->builder->build($year));
            $row['can_generate'] = $row['live'] && $row['missing'] === 0;
        }
        unset($row);

        return $this->render('admin/season_summary.html.twig', ['rows' => $rows]);
    }

    #[Route(path: '/admin/maintenance/season_summary/{year}/preview', name: 'season_summary_preview', requirements: ['year' => '\d{4}'], methods: ['GET'])]
    public function previewAction(int $year, AdminUrlGenerator $adminUrlGenerator): Response
    {
        if (($rejection = $this->generationRejection($year)) !== null) {
            $this->addFlash('danger', $rejection);

            return $this->back($adminUrlGenerator);
        }

        $summary = $this->builder->build($year);
        SummarySchema::assertValid($summary);

        return $this->render('admin/season_summary_preview.html.twig', [
            'year' => $year,
            'summary' => $summary,
            'unreadable' => false,
            'archived' => true,
            'exists' => $this->summaries->find($year) !== null,
        ]);
    }

    /**
     * Sorrend: CSRF → élő év és kész évad → felülírás jelölése, ha már van mentett sor → generálás újra a szerveren,
     * ellenőrzés, mentés, cache-ürítés. Az első hibánál üzenettel visszairányít, és semmit nem ír.
     */
    #[Route(path: '/admin/maintenance/season_summary/{year}/save', name: 'season_summary_save', requirements: ['year' => '\d{4}'], methods: ['POST'])]
    public function saveAction(
        int $year,
        Request $request,
        EntityManagerInterface $em,
        AppCacheFlusher $cacheFlusher,
        AdminUrlGenerator $adminUrlGenerator,
    ): RedirectResponse {
        if (!$this->isCsrfTokenValid('season_summary_save', $this->postedString($request, '_token'))) {
            $this->addFlash('danger', new TranslatableMessage('admin_season_summary_flash_bad_request'));

            return $this->back($adminUrlGenerator);
        }

        if (($rejection = $this->generationRejection($year)) !== null) {
            $this->addFlash('danger', $rejection);

            return $this->back($adminUrlGenerator);
        }

        $existing = $this->summaries->find($year);
        if ($existing !== null && $this->postedString($request, 'overwrite') !== '1') {
            $this->addFlash('danger', new TranslatableMessage('admin_season_summary_flash_overwrite_needed'));

            return $this->back($adminUrlGenerator);
        }

        $data = $this->builder->build($year);
        SummarySchema::assertValid($data);

        $now = new \DateTimeImmutable();
        if ($existing !== null) {
            $existing->replace($data, SeasonSummary::SOURCE_LIVE, $now);
        } else {
            $em->persist(new SeasonSummary($year, $data, SeasonSummary::SOURCE_LIVE, $now));
        }
        $em->flush();
        $cacheFlusher->flushAll();

        $this->addFlash('success', new TranslatableMessage('admin_season_summary_flash_saved', ['%year%' => $year]));

        return $this->back($adminUrlGenerator);
    }

    #[Route(path: '/admin/maintenance/season_summary/{year}/delete', name: 'season_summary_delete', requirements: ['year' => '\d{4}'], methods: ['POST'])]
    public function deleteAction(
        int $year,
        Request $request,
        EntityManagerInterface $em,
        AppCacheFlusher $cacheFlusher,
        AdminUrlGenerator $adminUrlGenerator,
    ): RedirectResponse {
        $saved = $this->summaries->find($year);
        if (!$this->isCsrfTokenValid('season_summary_delete', $this->postedString($request, '_token')) || $saved === null) {
            $this->addFlash('danger', new TranslatableMessage('admin_season_summary_flash_bad_request'));

            return $this->back($adminUrlGenerator);
        }

        $em->remove($saved);
        $em->flush();
        $cacheFlusher->flushAll();

        $this->addFlash('success', new TranslatableMessage('admin_season_summary_flash_deleted', ['%year%' => $year]));

        return $this->back($adminUrlGenerator);
    }

    /** null, ha az év generálható: csak az élő év, és csak ha minden eseményéhez van eredmény */
    private function generationRejection(int $year): ?TranslatableMessage
    {
        ['closingYear' => $closingYear, 'currentYear' => $currentYear] = $this->seasonFacts->years();
        if ($year !== SeasonYears::liveYear($closingYear, $currentYear)) {
            return new TranslatableMessage('admin_season_summary_flash_bad_request');
        }
        if ($this->status->missingResults($year) > 0) {
            return new TranslatableMessage('admin_season_summary_flash_not_finished');
        }

        return null;
    }

    private function back(AdminUrlGenerator $adminUrlGenerator): RedirectResponse
    {
        return $this->redirect($adminUrlGenerator->setDashboard(DashboardController::class)->setRoute('season_summary')->generateUrl());
    }

    /** a beküldött mező szövegként; hiányzó vagy nem szöveg mező üres szöveg, nem 400-as hiba */
    private function postedString(Request $request, string $name): string
    {
        $value = $request->request->all()[$name] ?? '';

        return is_string($value) ? $value : '';
    }
}
