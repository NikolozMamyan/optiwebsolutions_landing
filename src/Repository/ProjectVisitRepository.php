<?php

namespace App\Repository;

use App\Entity\Project;
use App\Entity\ProjectVisit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class ProjectVisitRepository extends ServiceEntityRepository
{
    /** Aperçus de lien (messageries, réseaux sociaux) et robots : ce ne sont pas des consultations du client. */
    public const BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|discord|slack|skype|linkedin|embedly|headless|lighthouse|curl|wget|python|java\/|go-http|okhttp|axios|node-fetch|scanner|proofpoint|mimecast|barracuda|googleimageproxy/i';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProjectVisit::class);
    }

    public function record(Project $project, ?string $ip, ?string $userAgent, bool $admin): void
    {
        if (!$ip || !$userAgent || preg_match(self::BOTS, $userAgent)) return;
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $this->getEntityManager()->getConnection()->executeStatement(
            'INSERT INTO project_visit (project_id, ip, user_agent, visit_count, admin, first_visit_at, last_visit_at) VALUES (?, ?, ?, 1, ?, ?, ?)
             ON DUPLICATE KEY UPDATE visit_count = visit_count + 1, user_agent = VALUES(user_agent), admin = admin OR VALUES(admin), last_visit_at = VALUES(last_visit_at)',
            [$project->getId(), mb_substr($ip, 0, 45), mb_substr($userAgent, 0, 255), (int) $admin, $now, $now],
        );
    }

    /** @return ProjectVisit[] dernières consultations de maquettes, les vôtres exceptées */
    public function latest(?string $ownIp, int $limit = 6): array
    {
        return $this->createQueryBuilder('v')->addSelect('p')->join('v.project', 'p')->where('v.admin = false AND v.ip <> :ip')->setParameter('ip', $ownIp ?? '')
            ->orderBy('v.lastVisitAt', 'DESC')->setMaxResults($limit)->getQuery()->getResult();
    }

    /**
     * @param Project[] $projects
     * @return array<int, ProjectVisit[]> visites par projet, la plus récente d'abord
     */
    public function byProject(array $projects): array
    {
        if (!$projects) return [];
        $visits = [];
        foreach ($this->createQueryBuilder('v')->where('v.project IN (:projects)')->setParameter('projects', $projects)->orderBy('v.lastVisitAt', 'DESC')->getQuery()->getResult() as $visit) {
            $visits[$visit->getProject()->getId()][] = $visit;
        }

        return $visits;
    }
}
