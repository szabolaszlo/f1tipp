<?php

namespace App\Tests\Unit\LiveUpdate;

use App\Entity\AlternativeChampionship;
use App\Entity\Bet;
use App\Entity\BetAttribute;
use App\Entity\ChampionshipPoint;
use App\Entity\Driver;
use App\Entity\Event;
use App\Entity\Feed;
use App\Entity\Information;
use App\Entity\Message;
use App\Entity\Prize;
use App\Entity\PrizeDraw;
use App\Entity\Qualify;
use App\Entity\Race;
use App\Entity\Result;
use App\Entity\ResultAttribute;
use App\Entity\SeasonSummary;
use App\Entity\Setting;
use App\Entity\SprintQualify;
use App\Entity\Trophy;
use App\Entity\User;
use App\LiveUpdate\LiveRevisionListener;
use App\LiveUpdate\LiveRevisions;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\PersistentCollection;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * A Doctrine-figyelő: melyik entitás melyik élő frissítési csoportot növeli, a flush után, és a kérés végén még
 * egyszer (különben a commit előtti növelés, vagy a flush utáni cache-ürítés előtt egy épp lekérdező lap a régi
 * tartalmat töltené be az új revízióval, és a módosítás elveszne). Az e2e ezeket a réseket nem tudja kiváltani.
 */
class LiveRevisionListenerTest extends TestCase
{
    private int $now = 1000;
    private LiveRevisions $revisions;
    private LiveRevisionListener $listener;

    protected function setUp(): void
    {
        $this->revisions = new LiveRevisions(new ArrayAdapter(), fn (): int => $this->now);
        $this->revisions->all();
        $this->listener = new LiveRevisionListener($this->revisions);
    }

    /**
     * @dataProvider entityGroups
     */
    public function testGroupsFor(object $entity, array $groups): void
    {
        $this->assertSame($groups, LiveRevisionListener::groupsFor($entity));
    }

    public static function entityGroups(): iterable
    {
        yield 'Bet' => [new Bet(), ['bets']];
        yield 'BetAttribute' => [new BetAttribute(), ['bets']];
        yield 'Result' => [new Result(), ['results']];
        yield 'ResultAttribute' => [new ResultAttribute(), ['results']];
        yield 'AlternativeChampionship' => [new AlternativeChampionship(), ['results']];
        yield 'ChampionshipPoint' => [new ChampionshipPoint(), ['results']];
        yield 'Trophy' => [new Trophy(), ['trophies']];
        yield 'Message' => [new Message(), ['messages']];
        yield 'Qualify' => [new Qualify(), ['results', 'trophies']];
        yield 'Race' => [new Race(), ['results', 'trophies']];
        yield 'SprintQualify' => [new SprintQualify(), ['results', 'trophies']];
        yield 'Driver' => [new Driver(), ['results', 'trophies']];
        yield 'User' => [new User(), ['results', 'trophies', 'messages']];
        yield 'Feed' => [new Feed(), []];
        yield 'Information' => [new Information(), []];
        yield 'Setting' => [new Setting(), []];
        yield 'Prize' => [new Prize(), []];
        yield 'PrizeDraw' => [new PrizeDraw(), []];
        yield 'SeasonSummary' => [(new \ReflectionClass(SeasonSummary::class))->newInstanceWithoutConstructor(), []];
        yield 'other object' => [new \stdClass(), []];
    }

    public function testEventSubclassesAreEvents(): void
    {
        $this->assertTrue(is_subclass_of(Qualify::class, Event::class));
        $this->assertTrue(is_subclass_of(Race::class, Event::class));
        $this->assertTrue(is_subclass_of(SprintQualify::class, Event::class));
    }

    public function testPostFlushBumpsCollectedGroupsOnce(): void
    {
        $em = $this->entityManager(insertions: [new Bet()], updates: [new Result()]);
        $before = $this->revisions->all();

        $this->flush($em);

        $after = $this->revisions->all();
        $this->assertSame(2000, $after['bets']);
        $this->assertSame(2000, $after['results']);
        $this->assertSame($before['trophies'], $after['trophies']);
        $this->assertSame($before['messages'], $after['messages']);
    }

    public function testDeletionCounts(): void
    {
        $em = $this->entityManager(deletions: [new Message()]);

        $this->flush($em);

        $this->assertSame(2000, $this->revisions->all()['messages']);
    }

    public function testCollectionOwnerCounts(): void
    {
        $collection = $this->collectionOwnedBy(new Bet());
        $em = $this->entityManager(collectionUpdates: [$collection]);

        $this->flush($em);

        $after = $this->revisions->all();
        $this->assertSame(2000, $after['bets']);
        $this->assertSame(1000, $after['results']);
    }

    public function testDeletedCollectionOwnerCounts(): void
    {
        $collection = $this->collectionOwnedBy(new Result());
        $em = $this->entityManager(collectionDeletions: [$collection]);

        $this->flush($em);

        $this->assertSame(2000, $this->revisions->all()['results']);
    }

    public function testEmptyFlushBumpsNothing(): void
    {
        $em = $this->entityManager();
        $before = $this->revisions->all();

        $this->flush($em);

        $this->assertSame($before, $this->revisions->all());
    }

    public function testUnrelatedEntityBumpsNothing(): void
    {
        $em = $this->entityManager(updates: [new Feed(), new Setting()]);
        $before = $this->revisions->all();

        $this->flush($em);

        $this->assertSame($before, $this->revisions->all());
    }

    public function testSecondFlushDoesNotRepeatTheFirstOne(): void
    {
        $this->flush($this->entityManager(insertions: [new Bet()]));
        $this->now = 3000;
        $this->flush($this->entityManager(insertions: [new Message()]));

        $after = $this->revisions->all();
        $this->assertSame(2000, $after['bets']);
        $this->assertSame(3000, $after['messages']);
    }

    /**
     * A flush után a kérés még cache-eket ürít (EasyAdminSubscriber: ResultCache-kulcsok, 2LC, FileCache). Egy ebbe
     * a résbe eső lekérdezés az elavult tartalmat töltené be az új revízióval: ezért a kérés végén újra nő.
     */
    public function testWithoutOuterTransactionBumpsAgainOnTerminate(): void
    {
        $this->flush($this->entityManager(insertions: [new Bet()]));
        $this->now = 3000;

        $this->listener->onTerminate();

        $after = $this->revisions->all();
        $this->assertSame(3000, $after['bets']);
        $this->assertSame(1000, $after['results']);
    }

    public function testTerminateWithoutFlushBumpsNothing(): void
    {
        $before = $this->revisions->all();
        $this->now = 3000;

        $this->listener->onTerminate();

        $this->assertSame($before, $this->revisions->all());
    }

    public function testInsideOuterTransactionBumpsAgainOnTerminate(): void
    {
        $em = $this->entityManager(insertions: [new Bet()], transactionActive: true);

        $this->flush($em);
        $this->assertSame(2000, $this->revisions->all()['bets']);

        $this->now = 3000;
        $this->listener->onTerminate();
        $after = $this->revisions->all();
        $this->assertSame(3000, $after['bets']);
        $this->assertSame(1000, $after['results']);

        $this->now = 4000;
        $this->listener->onTerminate();
        $this->assertSame(3000, $this->revisions->all()['bets']);
    }

    private function collectionOwnedBy(object $owner): PersistentCollection
    {
        $collection = new PersistentCollection(
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(ClassMetadata::class),
            new ArrayCollection()
        );
        $collection->setOwner($owner, ['inversedBy' => null, 'mappedBy' => 'owner']);

        return $collection;
    }

    private function flush(EntityManagerInterface $em): void
    {
        $this->listener->onFlush(new OnFlushEventArgs($em));
        $this->now = max($this->now, 2000);
        $this->listener->postFlush(new PostFlushEventArgs($em));
    }

    private function entityManager(
        array $insertions = [],
        array $updates = [],
        array $deletions = [],
        array $collectionUpdates = [],
        array $collectionDeletions = [],
        bool $transactionActive = false,
    ): EntityManagerInterface {
        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('getScheduledEntityInsertions')->willReturn($insertions);
        $uow->method('getScheduledEntityUpdates')->willReturn($updates);
        $uow->method('getScheduledEntityDeletions')->willReturn($deletions);
        $uow->method('getScheduledCollectionUpdates')->willReturn($collectionUpdates);
        $uow->method('getScheduledCollectionDeletions')->willReturn($collectionDeletions);

        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn($transactionActive);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getUnitOfWork')->willReturn($uow);
        $em->method('getConnection')->willReturn($connection);

        return $em;
    }
}
