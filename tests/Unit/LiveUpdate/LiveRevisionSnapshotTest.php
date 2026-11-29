<?php

namespace App\Tests\Unit\LiveUpdate;

use App\LiveUpdate\LiveRevisions;
use App\LiveUpdate\LiveRevisionSnapshot;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;
use Twig\TwigFunction;

/**
 * A modulok kiinduló data-module-count értéke a kérés elején egyszer kiolvasott revíziókból jön.
 *
 * Ok (code review, 2026-11-29): a sidebar VB a body után renderelődik, és a body (pontgrafikon) addigra
 * betöltötte a VB-usereket. A Doctrine identity map az aside-ban ugyanazokat, a régi pontokkal adja vissza.
 * Ha egy eredménymentés commitja a kettő közé esett, a lap az elavult VB-t a friss revízióval tárolta, és
 * a következő eredményig nem frissült. A kérés eleji pillanatképpel egy közbeeső változás legfeljebb egy
 * felesleges újratöltést okoz. (Ezredmásodperces verseny: e2e-vel nem idézhető elő.)
 */
class LiveRevisionSnapshotTest extends TestCase
{
    private int $now = 1000;
    private LiveRevisions $revisions;

    protected function setUp(): void
    {
        $this->revisions = new LiveRevisions(new ArrayAdapter(), fn (): int => $this->now);
    }

    private function requestEvent(int $type = HttpKernelInterface::MAIN_REQUEST): RequestEvent
    {
        return new RequestEvent($this->createMock(HttpKernelInterface::class), new Request(), $type);
    }

    private function bumpLater(string ...$groups): void
    {
        $this->now += 4000;
        $this->revisions->bump(...$groups);
    }

    public function testChangeDuringRenderingKeepsTheRequestStartRevision(): void
    {
        $snapshot = new LiveRevisionSnapshot($this->revisions);
        $snapshot->onKernelRequest($this->requestEvent());

        // a body renderelése közben egy másik kérés eredményt ment
        $this->bumpLater('results');

        $this->assertSame(1000, $snapshot->sum('results'));
        $this->assertSame(5000, $this->revisions->sum('results'));
    }

    public function testTwigFunctionReadsTheSnapshot(): void
    {
        $snapshot = new LiveRevisionSnapshot($this->revisions);
        $snapshot->onKernelRequest($this->requestEvent());

        $twig = new Environment(new ArrayLoader([
            // mint a base.html.twig: előbb a body (itt: a közbeeső mentés), utána az aside modulja
            'page' => '{{ changeHappens() }}{{ liveUpdateCount("results") }}|{{ liveUpdateCount("bets", "results") }}',
        ]));
        $twig->addFunction(new TwigFunction('changeHappens', function (): string {
            $this->bumpLater('results', 'bets');

            return '';
        }));
        $twig->addFunction(new TwigFunction('liveUpdateCount', [LiveRevisionSnapshot::class, 'sum']));
        $twig->addRuntimeLoader(new FactoryRuntimeLoader([
            LiveRevisionSnapshot::class => fn () => $snapshot,
        ]));

        $this->assertSame('1000|2000', $twig->render('page'));
    }

    public function testWithoutRequestTheFirstReadTakesTheSnapshot(): void
    {
        // konzol vagy teszt: nincs kernel.request, az első olvasás készíti a pillanatképet
        $snapshot = new LiveRevisionSnapshot($this->revisions);
        $first = $snapshot->sum('messages');

        $this->bumpLater('messages');

        $this->assertSame(1000, $first);
        $this->assertSame(1000, $snapshot->sum('messages'));
    }

    public function testAllReturnsEveryGroupFromTheSnapshot(): void
    {
        $snapshot = new LiveRevisionSnapshot($this->revisions);
        $snapshot->onKernelRequest($this->requestEvent());

        $this->bumpLater('trophies');

        $this->assertSame(
            ['results' => 1000, 'bets' => 1000, 'trophies' => 1000, 'messages' => 1000],
            $snapshot->all()
        );
    }

    public function testSubRequestDoesNotRetakeTheSnapshot(): void
    {
        $snapshot = new LiveRevisionSnapshot($this->revisions);
        $snapshot->onKernelRequest($this->requestEvent());

        $this->bumpLater('results');
        $snapshot->onKernelRequest($this->requestEvent(HttpKernelInterface::SUB_REQUEST));

        $this->assertSame(1000, $snapshot->sum('results'));
    }

    public function testNextMainRequestTakesAFreshSnapshot(): void
    {
        $snapshot = new LiveRevisionSnapshot($this->revisions);
        $snapshot->onKernelRequest($this->requestEvent());

        $this->bumpLater('results');
        $snapshot->reset();
        $this->assertSame(5000, $snapshot->sum('results'));

        $this->bumpLater('results');
        $snapshot->onKernelRequest($this->requestEvent());
        $this->assertSame(9000, $snapshot->sum('results'));
    }

    public function testUnknownGroupIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new LiveRevisionSnapshot($this->revisions))->sum('bet');
    }
}
