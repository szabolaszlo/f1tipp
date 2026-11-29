<?php

namespace App\LiveUpdate;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * Az élő frissítés revíziói a kérés elején, egyszer kiolvasva: ebből jön a modulok kiinduló data-module-count
 * értéke (Twig: liveUpdateCount()) és a /module/entity_counts válasza.
 *
 * Miért a kérés elején: a kiinduló értéknek a modul adatai ELŐTT kell kiolvasódnia, különben egy közbeeső
 * változás elveszik (a lap az elavult tartalmat a friss revízióval tárolja). A template-beli sorrend erre nem
 * elég: a firewall a belépett usert, a body (pl. a pontgrafikon) a VB-usereket már a sidebar előtt betölti, és
 * a Doctrine identity map a sidebar VB-jének ugyanazokat, a régi pontokkal adja vissza. A pillanatkép ezért a
 * firewall (priority 8) előtt készül. Egy közbeeső változás így legfeljebb egy felesleges újratöltést okoz.
 *
 * Kérés nélkül (konzol, teszt) az első olvasás készíti a pillanatképet.
 */
#[AsEventListener(event: KernelEvents::REQUEST, method: 'onKernelRequest', priority: 64)]
class LiveRevisionSnapshot implements RuntimeExtensionInterface, ResetInterface
{
    /** @var array<string, int>|null */
    private ?array $revisions = null;

    public function __construct(private readonly LiveRevisions $liveRevisions)
    {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->revisions = $this->liveRevisions->all();
        }
    }

    /**
     * @return array<string, int>
     */
    public function all(): array
    {
        return $this->revisions ??= $this->liveRevisions->all();
    }

    /**
     * A megadott csoportok revízióinak összege (egy modul data-module-count értéke).
     */
    public function sum(string ...$groups): int
    {
        $revisions = $this->all();

        return array_sum(array_map(static function (string $group) use ($revisions): int {
            if (!array_key_exists($group, $revisions)) {
                throw new \InvalidArgumentException(sprintf(
                    'Unknown live update group "%s". Valid: %s',
                    $group,
                    implode(', ', LiveRevisions::GROUPS)
                ));
            }

            return $revisions[$group];
        }, $groups));
    }

    public function reset(): void
    {
        $this->revisions = null;
    }
}
