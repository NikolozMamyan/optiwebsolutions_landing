<?php

namespace App\Repository;

use App\Entity\Project;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class ProjectRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Project::class);
    }

    /** @return Project[] */
    public function search(string $search): array
    {
        $query = $this->createQueryBuilder('p')->orderBy('p.updatedAt', 'DESC')->addOrderBy('p.id', 'DESC');
        if ($search !== '') {
            $query->andWhere('p.name LIKE :search OR p.clientName LIKE :search')->setParameter('search', '%'.addcslashes($search, '%_').'%');
        }

        return $query->getQuery()->getResult();
    }

    /** @return string[] */
    public function clientNames(): array
    {
        $names = $this->getEntityManager()->createQuery('SELECT c.company FROM App\Entity\Client c')->getSingleColumnResult();
        $names = [...$names, ...$this->getEntityManager()->createQuery('SELECT DISTINCT i.clientName FROM App\Entity\Invoice i WHERE i.clientName IS NOT NULL ORDER BY i.clientName')->getSingleColumnResult()];
        $names = [...$names, ...$this->createQueryBuilder('p')->select('DISTINCT p.clientName')->where('p.clientName IS NOT NULL')->getQuery()->getSingleColumnResult()];
        $names = array_values(array_unique(array_filter(array_map('trim', $names))));
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }
}
