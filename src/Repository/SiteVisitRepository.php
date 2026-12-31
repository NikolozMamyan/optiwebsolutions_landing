<?php

namespace App\Repository;

use App\Entity\SiteVisit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class SiteVisitRepository extends ServiceEntityRepository
{
    /** Au-delà, les mesures sont effacées : deux ans suffisent pour comparer une période à l'année précédente. */
    private const RETENTION = '-25 months';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SiteVisit::class);
    }

    public function add(array $row): void
    {
        $this->getEntityManager()->getConnection()->insert('site_visit', $row);
    }

    public function extend(string $viewKey, int $seconds): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            "UPDATE site_visit SET seconds = GREATEST(seconds, ?) WHERE view_key = ? AND kind = 'view' AND visited_at >= ?",
            [$seconds, $viewKey, (new \DateTimeImmutable('-1 day', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s')],
        );
    }

    public function purge(): void
    {
        $this->getEntityManager()->getConnection()->executeStatement('DELETE FROM site_visit WHERE day < ?', [(new \DateTimeImmutable(self::RETENTION))->format('Y-m-d')]);
    }
}
