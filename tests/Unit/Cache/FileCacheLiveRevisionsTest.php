<?php

namespace App\Tests\Unit\Cache;

use App\Cache\FileCache;
use App\LiveUpdate\LiveRevisions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Minden Doctrine-t megkerülő írás (újraszámolás, bajnokipont-újrapontozás, szezonváltás, összesítő-mentés,
 * kézi cache-ürítés) a FileCache::clearAll()-lal zárul. Ha a renderelt modulok cache-e kiürül, a megjelenített
 * modulok is elavulhattak, ezért a clearAll() minden élő frissítési revíziót növel.
 */
class FileCacheLiveRevisionsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/f1tipp-filecache-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testClearAllBumpsEveryRevision(): void
    {
        $now = 1000;
        $revisions = new LiveRevisions(new ArrayAdapter(), function () use (&$now): int {
            return $now;
        });
        $before = $revisions->all();
        $cache = new FileCache(new ParameterBag(['app.file_cache_dir' => $this->dir]), $revisions);
        $cache->save('some_module', ['html']);

        $now = 2000;
        $cache->clearAll();

        $this->assertSame([], $cache->get('some_module'));
        $after = $revisions->all();
        foreach (LiveRevisions::GROUPS as $group) {
            $this->assertGreaterThan($before[$group], $after[$group], $group);
        }
    }

    public function testSaveDoesNotBumpRevisions(): void
    {
        $now = 1000;
        $revisions = new LiveRevisions(new ArrayAdapter(), function () use (&$now): int {
            return $now;
        });
        $before = $revisions->all();
        $cache = new FileCache(new ParameterBag(['app.file_cache_dir' => $this->dir]), $revisions);

        $now = 2000;
        $cache->save('online_users', ['x']);

        $this->assertSame($before, $revisions->all());
    }

    public function testClearAllWorksWithoutRevisions(): void
    {
        $cache = new FileCache(new ParameterBag(['app.file_cache_dir' => $this->dir]));
        $cache->save('some_module', ['html']);

        $cache->clearAll();

        $this->assertSame([], $cache->get('some_module'));
    }
}
