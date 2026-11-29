<?php

namespace App\Tests\Integration\LiveUpdate;

use App\LiveUpdate\LiveRevisionSnapshot;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Http\Firewall;

/**
 * A pillanatkép a firewall ELŐTT készül: a firewall a belépett usert már betölti az identity mapbe, és ami
 * utána töltődik be, az a revízióhoz képest elavult lehet (lásd LiveRevisionSnapshotTest).
 */
class LiveRevisionSnapshotWiringTest extends KernelTestCase
{
    public function testSnapshotIsTakenBeforeTheFirewall(): void
    {
        self::bootKernel(['debug' => true]);
        $dispatcher = self::getContainer()->get('event_dispatcher');

        $snapshotPriority = null;
        $firewallPriority = null;
        foreach ($dispatcher->getListeners(KernelEvents::REQUEST) as $listener) {
            $target = is_array($listener) ? $listener[0] : $listener;
            $target = $target instanceof \Closure ? (new \ReflectionFunction($target))->getClosureThis() : $target;
            $priority = $dispatcher->getListenerPriority(KernelEvents::REQUEST, $listener);
            if ($target instanceof LiveRevisionSnapshot) {
                $snapshotPriority = $priority;
            }
            if ($target instanceof Firewall) {
                $firewallPriority = $priority;
            }
        }

        $this->assertNotNull($snapshotPriority, 'A LiveRevisionSnapshot nincs a kernel.request listenerei között.');
        $this->assertNotNull($firewallPriority, 'A firewall nincs a kernel.request listenerei között.');
        $this->assertGreaterThan($firewallPriority, $snapshotPriority);
    }
}
