<?php

namespace App\Entity;

use App\Repository\SeasonSummaryRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Egy lezárt (vagy kigenerált) év összesítője az Eredmények oldalhoz: év => JSON (SummarySchema, 1-es séma).
 * Az élő évből az admin generálja (source = live), a régi évek egyszeri konverzióból jöttek (source = information).
 *
 * A `data` szándékosan `text` (LONGTEXT), nem Doctrine `json`: a doctrine.yaml server_version-je 5.7.9, amire a `json`
 * típus JSON oszlopot generálna, ami a lokális MySQL 5.6-on nem létezik (élesen MariaDB 10.11 fut). A kódolást ezért
 * az entity végzi, ékezetes nevekkel olvashatóan (JSON_UNESCAPED_UNICODE).
 */
#[ORM\Entity(repositoryClass: SeasonSummaryRepository::class)]
#[ORM\Cache(usage: 'NONSTRICT_READ_WRITE')]
#[ORM\Table(name: 'season_summary')]
class SeasonSummary
{
    public const SOURCE_LIVE = 'live';
    public const SOURCE_INFORMATION = 'information';

    #[ORM\Id]
    #[ORM\Column(name: 'year', type: 'smallint', options: ['unsigned' => true])]
    private int $year;

    #[ORM\Column(name: 'data', type: 'text')]
    private string $data;

    #[ORM\Column(name: 'source', type: 'string', length: 32)]
    private string $source;

    #[ORM\Column(name: 'generated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $generatedAt;

    public function __construct(int $year, array $data, string $source, \DateTimeImmutable $generatedAt)
    {
        $this->year = $year;
        $this->replace($data, $source, $generatedAt);
    }

    public function replace(array $data, string $source, \DateTimeImmutable $generatedAt): void
    {
        $this->data = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->source = $source;
        $this->generatedAt = $generatedAt;
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function getData(): array
    {
        return json_decode($this->data, true, 512, JSON_THROW_ON_ERROR);
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getGeneratedAt(): \DateTimeImmutable
    {
        return $this->generatedAt;
    }
}
