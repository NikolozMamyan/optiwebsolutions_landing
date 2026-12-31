<?php

namespace App\Repository;

use App\Entity\Prospect;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class ProspectRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Prospect::class);
    }

    public function page(int $page, int $limit = 20): array
    {
        return $this->findBy(['status' => array_keys(Prospect::STATUSES)], ['createdAt' => 'DESC', 'id' => 'DESC'], $limit, ($page - 1) * $limit);
    }

    /** @return array<string, Prospect[]> fiches par étape ; les étapes closes sont limitées aux plus récentes */
    public function board(string $search = ''): array
    {
        $board = [];
        foreach (array_keys(Prospect::STATUSES) as $status) {
            $query = $this->createQueryBuilder('p')->addSelect('c')->leftJoin('p.client', 'c')->where('p.status = :status')->setParameter('status', $status);
            if ($search !== '') {
                $query->andWhere("p.firstName LIKE :search OR p.lastName LIKE :search OR CONCAT(p.firstName, ' ', p.lastName) LIKE :search OR p.email LIKE :search OR p.phone LIKE :search OR p.message LIKE :search OR p.note LIKE :search")->setParameter('search', '%'.addcslashes($search, '%_').'%');
            }
            $board[$status] = $query->orderBy('p.createdAt', 'DESC')->addOrderBy('p.id', 'DESC')->setMaxResults(in_array($status, ['won', 'lost'], true) ? 30 : 200)->getQuery()->getResult();
        }

        return $board;
    }

    /** @return array<string, int> */
    public function statusCounts(): array
    {
        $counts = array_fill_keys(array_keys(Prospect::STATUSES), 0);
        // Les indésirables sont comptés à part.
        foreach ($this->createQueryBuilder('p')->select('p.status AS status, COUNT(p.id) AS total')->where('p.status <> :spam')->setParameter('spam', Prospect::SPAM)->groupBy('p.status')->getQuery()->getArrayResult() as $row) $counts[$row['status']] = (int) $row['total'];

        return $counts;
    }

    /** @return Prospect[] demandes récentes sans réponse et rappels arrivés à échéance */
    public function actionable(\DateTimeImmutable $today): array
    {
        return $this->createQueryBuilder('p')->where("(p.status = 'new' AND p.createdAt >= :recent) OR (p.followUpOn IS NOT NULL AND p.followUpOn <= :today)")
            ->setParameter('recent', $today->modify('-30 days'))->setParameter('today', $today->format('Y-m-d'))->orderBy('p.createdAt', 'DESC')->setMaxResults(30)->getQuery()->getResult();
    }

    /** @return Prospect[] */
    public function suggest(string $search): array
    {
        return array_slice(array_merge(...array_values($this->board($search))), 0, 20);
    }

    /** @return Prospect[] expéditeurs bloqués, du plus récent au plus ancien */
    public function spam(): array
    {
        return $this->findBy(['status' => Prospect::SPAM], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }

    public function isBlocked(Prospect $sender): bool
    {
        foreach ($this->spam() as $spam) if ($spam->sameSender($sender)) return true;

        return false;
    }

    public function countSince(\DateTimeImmutable $date): int
    {
        return (int) $this->createQueryBuilder('p')->select('COUNT(p.id)')
            ->where('p.createdAt >= :date AND p.status <> :spam')->setParameter('date', $date)->setParameter('spam', Prospect::SPAM)->getQuery()->getSingleScalarResult();
    }
}
