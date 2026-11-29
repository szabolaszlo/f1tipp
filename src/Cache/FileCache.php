<?php

namespace App\Cache;

use App\LiveUpdate\LiveRevisions;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

/**
 * Class FileCache
 * @package App\Cache
 */
class FileCache
{
    /**
     * @var FilesystemAdapter
     */
    protected $fileSystemAdapter;

    /**
     * FileCache constructor.
     * @param ParameterBagInterface $parameterBag
     * @param LiveRevisions|null $liveRevisions az élő frissítés revíziói, a clearAll() növeli őket
     */
    public function __construct(ParameterBagInterface $parameterBag, private readonly ?LiveRevisions $liveRevisions = null)
    {
        $this->fileSystemAdapter = new FilesystemAdapter(
            '',
            0,
            $parameterBag->get('app.file_cache_dir'));
    }

    /**
     * @param $key
     * @return |null
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function get($key)
    {
        $cachedItem = $this->fileSystemAdapter->getItem($key);

        if (!$cachedItem->isHit()) {
            return [];
        }

        $cachedValue = $cachedItem->get();

        $unCompressedValue = @gzuncompress($cachedValue);

        if (is_string($unCompressedValue)) {
            return @unserialize($unCompressedValue);
        }

        return [];
    }

    /**
     * @param $key
     * @param $value
     * @throws \Psr\Cache\InvalidArgumentException
     */
    public function save($key, array $value)
    {
        $cachedItem = $this->fileSystemAdapter->getItem($key);
        $cachedItem->set(@gzcompress(@serialize($value)));
        $this->fileSystemAdapter->save($cachedItem);
    }

    /**
     * Minden renderelt modul törlése, és minden élő frissítési revízió növelése.
     *
     * Minden Doctrine-t megkerülő írás (újraszámolás, bajnokipont-újrapontozás, szezonváltás, összesítő-mentés,
     * kézi cache-ürítés) ezzel zárul, és ilyenkor a nyitott lapokon megjelenített modulok is elavulhattak. Ezért
     * a revíziók növelése itt történik: így ezek az írások is frissítik a nyitott lapokat (LiveRevisions).
     */
    public function clearAll()
    {
        $this->fileSystemAdapter->clear();
        $this->fileSystemAdapter->commit();
        $this->liveRevisions?->bumpAll();
    }
}
