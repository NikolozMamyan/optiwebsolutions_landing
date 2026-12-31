<?php

namespace App\Repository;

use App\Entity\Client;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class ClientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Client::class);
    }

    /** @return Client[] */
    public function search(string $search = ''): array
    {
        $query = $this->createQueryBuilder('c')->orderBy('c.company', 'ASC')->addOrderBy('c.id', 'ASC');
        if ($search !== '') {
            $query->andWhere('c.company LIKE :search OR c.firstName LIKE :search OR c.lastName LIKE :search OR c.email LIKE :search OR c.vatNumber LIKE :search')->setParameter('search', '%'.addcslashes($search, '%_').'%');
        }

        return $query->getQuery()->getResult();
    }

    /** @return array<int, array{count: int, total: float}> documents et montant facturé par client */
    public function documentStats(): array
    {
        $rows = $this->getEntityManager()->createQuery("SELECT IDENTITY(i.client) AS client, COUNT(i.id) AS count, SUM(CASE WHEN i.type = 'invoice' THEN i.total ELSE 0 END) AS total FROM App\Entity\Invoice i WHERE i.client IS NOT NULL AND ".InvoiceRepository::NOT_BILLED." GROUP BY i.client")->getArrayResult();
        $stats = [];
        foreach ($rows as $row) $stats[(int) $row['client']] = ['count' => (int) $row['count'], 'total' => (float) $row['total']];

        return $stats;
    }
}
