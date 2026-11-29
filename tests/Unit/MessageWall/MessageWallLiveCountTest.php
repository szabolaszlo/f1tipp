<?php

namespace App\Tests\Unit\MessageWall;

use App\Entity\Message;
use App\LiveUpdate\LiveRevisions;
use App\LiveUpdate\LiveRevisionSnapshot;
use App\Repository\Message as MessageRepository;
use App\Twig\MessageWallRuntimeExtension;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * Az üzenőfal élő frissítésének kiinduló értéke (data-module-count) az üzenetek lekérdezése ELŐTT
 * értékelődik ki. Ha egy üzenet a kettő közé esik, a lap a régi revíziót kapja, így az első lekérdezés
 * újratölti a listát. Fordított sorrendben az új üzenet a következő változásig nem látszana.
 * (Ezredmásodperces versenyhelyzet: e2e-vel nem idézhető elő.)
 */
class MessageWallLiveCountTest extends TestCase
{
    private int $now = 1000;

    public function testLiveCountIsTakenBeforeTheMessagesAreLoaded(): void
    {
        $revisions = new LiveRevisions(new ArrayAdapter(), fn (): int => $this->now);
        $before = $revisions->sum('messages');

        // a lekérdezés közben egy másik kérés új üzenetet ment (a revízió nő)
        $repository = $this->createMock(MessageRepository::class);
        $repository->method('getMessages')->willReturnCallback(function () use ($revisions): array {
            $this->now = 5000;
            $revisions->bump('messages');

            return [new Message()];
        });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(Message::class)->willReturn($repository);

        $twig = new Environment(new ArrayLoader([
            'controller/module/message_wall/message_wall.html.twig' => '{{ liveCount }}|{{ messages|length }}',
        ]));

        $html = (new MessageWallRuntimeExtension($em, $twig, new LiveRevisionSnapshot($revisions)))->renderMessageWall(true);

        $this->assertSame($before . '|1', $html);
        $this->assertSame(5000, $revisions->sum('messages'));
    }

    public function testLoggedOutUserGetsNoWall(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('getRepository');

        $extension = new MessageWallRuntimeExtension(
            $em,
            new Environment(new ArrayLoader([])),
            new LiveRevisionSnapshot(new LiveRevisions(new ArrayAdapter()))
        );

        $this->assertSame('', $extension->renderMessageWall(false));
    }
}
