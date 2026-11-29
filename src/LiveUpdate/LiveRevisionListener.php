<?php

namespace App\LiveUpdate;

use App\Entity\AlternativeChampionship;
use App\Entity\Bet;
use App\Entity\BetAttribute;
use App\Entity\ChampionshipPoint;
use App\Entity\Driver;
use App\Entity\Event;
use App\Entity\Message;
use App\Entity\Result;
use App\Entity\ResultAttribute;
use App\Entity\Trophy;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A Doctrine-flush után növeli az élő frissítés érintett csoportjainak revízióját (LiveRevisions).
 *
 * onFlush: kigyűjti a beszúrt, módosított és törölt entitások, valamint a módosult kollekciók tulajdonosainak
 * csoportjait. postFlush: növeli őket. A kérés vagy a parancs végén (kernel.terminate / console.terminate) a kérés
 * összes flushának csoportjait még egyszer növeli, mert a postFlush-kori növelés két esetben túl korai:
 * - nyitott külső tranzakció (wrapInTransaction, beginTransaction): a növelés a commit ELŐTT történt;
 * - a flush után a kérés még cache-eket ürít (EasyAdminSubscriber: ResultCache-kulcsok, 2LC; a sorrend-cache
 *   a FileCache::clearAll() után is).
 * Ha egy lap ebben a résben kérdez, a régi tartalmat tölti be az új revízióval, és a módosítás elveszne. A második
 * növelés után a lap még egyszer újratölt, ez a nem cél (tartalomszintű pontosság) ára.
 *
 * A Doctrine-t megkerülő írások (DBAL, raw SQL) nem jutnak ide: azok a FileCache::clearAll()-lal zárulnak,
 * ami minden csoportot növel.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
class LiveRevisionListener implements EventSubscriberInterface
{
    /**
     * Entitás → csoportok. Az Event alosztályai (Qualify, Race, SprintQualify) az instanceof miatt az Eventhez tartoznak.
     * Ami nincs itt (Feed, Information, Setting, Prize, PrizeDraw, SeasonSummary), az egy élő modult sem érint.
     */
    private const GROUPS = [
        Bet::class => ['bets'],
        BetAttribute::class => ['bets'],
        Result::class => ['results'],
        ResultAttribute::class => ['results'],
        AlternativeChampionship::class => ['results'],
        ChampionshipPoint::class => ['results'],
        Trophy::class => ['trophies'],
        Message::class => ['messages'],
        Event::class => ['results', 'trophies'],
        Driver::class => ['results', 'trophies'],
        User::class => ['results', 'trophies', 'messages'],
    ];

    /** @var array<string, true> az aktuális flush csoportjai */
    private array $collected = [];

    /** @var array<string, true> a kérés flushainak csoportjai, a terminate-kor újra nőnek */
    private array $deferred = [];

    public function __construct(private readonly LiveRevisions $liveRevisions)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::TERMINATE => 'onTerminate',
            ConsoleEvents::TERMINATE => 'onTerminate',
        ];
    }

    /**
     * @return list<string>
     */
    public static function groupsFor(object $entity): array
    {
        foreach (self::GROUPS as $class => $groups) {
            if ($entity instanceof $class) {
                return $groups;
            }
        }

        return [];
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $uow = $args->getObjectManager()->getUnitOfWork();

        $this->collected = [];
        $entities = [
            ...$uow->getScheduledEntityInsertions(),
            ...$uow->getScheduledEntityUpdates(),
            ...$uow->getScheduledEntityDeletions(),
        ];
        foreach ([...$uow->getScheduledCollectionUpdates(), ...$uow->getScheduledCollectionDeletions()] as $collection) {
            $owner = $collection->getOwner();
            if ($owner !== null) {
                $entities[] = $owner;
            }
        }

        foreach ($entities as $entity) {
            foreach (self::groupsFor($entity) as $group) {
                $this->collected[$group] = true;
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ($this->collected === []) {
            return;
        }

        $groups = $this->collected;
        $this->collected = [];
        $this->liveRevisions->bump(...array_keys($groups));
        $this->deferred += $groups;
    }

    public function onTerminate(): void
    {
        if ($this->deferred === []) {
            return;
        }

        $groups = $this->deferred;
        $this->deferred = [];
        $this->liveRevisions->bump(...array_keys($groups));
    }
}
