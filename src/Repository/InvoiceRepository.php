<?php

namespace App\Repository;

use App\Entity\Client;
use App\Entity\Invoice;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

final class InvoiceRepository extends ServiceEntityRepository
{
    /** Un devis déjà facturé laisse la place à sa facture, qui en garde l'historique. */
    public const NOT_BILLED = 'NOT EXISTS (SELECT 1 FROM App\Entity\Invoice b WHERE b.source = i)';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invoice::class);
    }

    /** @return array{invoices: Invoice[], total: int, page: int, pages: int, amount: float} */
    public function search(string $search, string $type, string $status, int $page): array
    {
        $query = $this->filtered($search, $type, $status);
        $total = (int) (clone $query)->select('COUNT(i.id)')->getQuery()->getSingleScalarResult();
        $amount = (float) (clone $query)->select('SUM(i.total)')->getQuery()->getSingleScalarResult();
        $pages = max(1, (int) ceil($total / 20));
        $page = max(1, min($pages, $page));
        $invoices = $query->orderBy('i.createdAt', 'DESC')->addOrderBy('i.id', 'DESC')
            ->setFirstResult(($page - 1) * 20)->setMaxResults(20)->getQuery()->getResult();

        return compact('invoices', 'total', 'page', 'pages', 'amount');
    }

    /** @return Invoice[] */
    public function export(string $search, string $type, string $status): array
    {
        return $this->filtered($search, $type, $status)->orderBy('i.createdAt', 'ASC')->addOrderBy('i.id', 'ASC')->getQuery()->getResult();
    }

    /** @return Invoice[] factures payées une année donnée, dans l'ordre d'encaissement */
    public function receipts(int $year): array
    {
        return $this->createQueryBuilder('i')->where("i.type = 'invoice' AND i.paid = true AND i.paidAt BETWEEN :start AND :end")
            ->setParameter('start', $year.'-01-01')->setParameter('end', $year.'-12-31')
            ->orderBy('i.paidAt', 'ASC')->addOrderBy('i.id', 'ASC')->getQuery()->getResult();
    }

    /** @return Invoice[] devis à envoyer, suivre ou facturer, factures échues et séries à émettre */
    public function actionable(\DateTimeImmutable $today): array
    {
        return $this->createQueryBuilder('i')->addSelect('c')->leftJoin('i.client', 'c')->where('i.total IS NOT NULL')
            ->andWhere("(i.type = 'quote' AND (i.quoteStatus IN ('draft', 'sent') OR (i.quoteStatus = 'accepted' AND ".self::NOT_BILLED."))) OR (i.type = 'invoice' AND i.paid = false AND i.dueDate < :today) OR (i.nextIssueOn IS NOT NULL AND i.nextIssueOn <= :today)")
            ->setParameter('today', $today->format('Y-m-d'))->orderBy('i.id', 'ASC')->setMaxResults(200)->getQuery()->getResult();
    }

    /** @return Invoice[] factures déjà tirées d'un devis, de la plus ancienne à la plus récente */
    public function billedFrom(Invoice $quote): array
    {
        return $this->findBy(['source' => $quote], ['id' => 'ASC']);
    }

    /** @return Invoice[] */
    public function ofClient(Client $client): array
    {
        return $this->createQueryBuilder('i')->where('i.client = :client')->andWhere(self::NOT_BILLED)->setParameter('client', $client)
            ->orderBy('i.createdAt', 'DESC')->addOrderBy('i.id', 'DESC')->getQuery()->getResult();
    }

    public function countLate(): int
    {
        return (int) $this->filtered('', '', 'late')->select('COUNT(i.id)')->getQuery()->getSingleScalarResult();
    }

    /** @return array<string, int> nombre de documents par onglet de la liste */
    public function tabCounts(): array
    {
        $counts = [];
        foreach (['' => ['', ''], 'quote' => ['quote', ''], 'invoice' => ['invoice', ''], 'unpaid' => ['', 'unpaid'], 'late' => ['', 'late'], 'recurring' => ['', 'recurring']] as $key => [$type, $status]) {
            $counts[$key] = (int) $this->filtered('', $type, $status)->select('COUNT(i.id)')->getQuery()->getSingleScalarResult();
        }

        return $counts;
    }

    private function filtered(string $search, string $type, string $status): QueryBuilder
    {
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $query = $this->createQueryBuilder('i');
        // Parmi les devis, ceux dont il reste un solde à facturer restent visibles.
        $query->where($type === 'quote' || isset(Invoice::QUOTE_STATUSES[$status]) ? "NOT EXISTS (SELECT 1 FROM App\Entity\Invoice b WHERE b.source = i AND b.stage = 'balance')" : self::NOT_BILLED);
        if ($search !== '') {
            $query->leftJoin('i.source', 'origin')->andWhere('i.clientName LIKE :search OR i.number LIKE :search OR origin.number LIKE :search')->setParameter('search', '%'.$search.'%');
        }
        if (in_array($type, ['invoice', 'quote'], true)) {
            $query->andWhere('i.type = :type')->setParameter('type', $type);
        }
        if (in_array($status, ['paid', 'unpaid'], true)) {
            $query->andWhere('i.type = :invoiceType AND i.paid = :paid')->setParameter('invoiceType', 'invoice')->setParameter('paid', $status === 'paid');
        } elseif ($status === 'unknown') {
            $query->andWhere('i.type = :invoiceType AND i.paid IS NULL')->setParameter('invoiceType', 'invoice');
        } elseif ($status === 'late') {
            $query->andWhere("i.type = 'invoice' AND i.paid = false AND i.dueDate < :today")->setParameter('today', $today);
        } elseif ($status === 'recurring') {
            $query->andWhere('i.recurrence IS NOT NULL');
        } elseif (isset(Invoice::QUOTE_STATUSES[$status])) {
            $query->andWhere("i.type = 'quote' AND i.quoteStatus = :quoteStatus")->setParameter('quoteStatus', $status);
        }

        return $query;
    }
}
