<?php

namespace App\Repository;

use App\Entity\Invoice;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class InvoiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invoice::class);
    }

    public function search(string $search, string $type, string $status, int $page): array
    {
        $query = $this->createQueryBuilder('i');
        if ($search !== '') {
            $query->andWhere('i.clientName LIKE :search OR i.number LIKE :search')->setParameter('search', '%'.$search.'%');
        }
        if (in_array($type, ['invoice', 'quote'], true)) {
            $query->andWhere('i.type = :type')->setParameter('type', $type);
        }
        if (in_array($status, ['paid', 'unpaid'], true)) {
            $query->andWhere('i.type = :invoiceType AND i.paid = :paid')->setParameter('invoiceType', 'invoice')->setParameter('paid', $status === 'paid');
        } elseif ($status === 'unknown') {
            $query->andWhere('i.type = :invoiceType AND i.paid IS NULL')->setParameter('invoiceType', 'invoice');
        }
        $total = (int) (clone $query)->select('COUNT(i.id)')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / 20));
        $page = max(1, min($pages, $page));
        $invoices = $query->orderBy('i.createdAt', 'DESC')->addOrderBy('i.id', 'DESC')
            ->setFirstResult(($page - 1) * 20)->setMaxResults(20)->getQuery()->getResult();

        return compact('invoices', 'total', 'page', 'pages');
    }
}
