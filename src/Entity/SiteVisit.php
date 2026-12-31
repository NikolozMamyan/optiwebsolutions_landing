<?php

namespace App\Entity;

use App\Repository\SiteVisitRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une page vue ou une action sur le site public. Aucune adresse IP, aucun cookie :
 * « visitor » est une empreinte dont le sel est tiré au hasard chaque jour, puis oublié.
 */
#[ORM\Entity(repositoryClass: SiteVisitRepository::class, readOnly: true)]
#[ORM\Index(name: 'IDX_SITE_VISIT_DAY', columns: ['day', 'kind'])]
#[ORM\Index(name: 'IDX_SITE_VISIT_KEY', columns: ['view_key'])]
class SiteVisit
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16)]
    private string $viewKey;

    #[ORM\Column(length: 16)]
    private string $visitor;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $day;

    #[ORM\Column(type: 'smallint')]
    private int $hour;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $visitedAt;

    /** « view » pour une page vue, sinon le nom de l'action. */
    #[ORM\Column(length: 12)]
    private string $kind;

    #[ORM\Column(length: 190)]
    private string $path;

    /** Renseigné sur la page d'arrivée uniquement. */
    #[ORM\Column(length: 12, nullable: true)]
    private ?string $channel = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $referrer = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $campaign = null;

    #[ORM\Column(length: 8)]
    private string $device;

    #[ORM\Column(length: 20)]
    private string $browser;

    #[ORM\Column(length: 20)]
    private string $platform;

    #[ORM\Column(length: 2)]
    private string $locale;

    #[ORM\Column(type: 'smallint', options: ['default' => 0])]
    private int $seconds = 0;
}
