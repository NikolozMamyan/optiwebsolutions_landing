<?php

namespace App\Entity;

use App\Repository\ProjectVisitRepository;
use Doctrine\ORM\Mapping as ORM;

/** Consultations d'une maquette, regroupées par adresse IP. */
#[ORM\Entity(repositoryClass: ProjectVisitRepository::class)]
#[ORM\UniqueConstraint(columns: ['project_id', 'ip'])]
class ProjectVisit
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne, ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Project $project;

    #[ORM\Column(length: 45)]
    private string $ip;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $userAgent = null;

    #[ORM\Column]
    private int $visitCount = 1;

    #[ORM\Column]
    private bool $admin = false;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $firstVisitAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $lastVisitAt;

    public function getId(): ?int { return $this->id; }
    public function getProject(): Project { return $this->project; }
    public function getIp(): string { return $this->ip; }
    public function getUserAgent(): ?string { return $this->userAgent; }
    public function getVisitCount(): int { return $this->visitCount; }
    public function isAdmin(): bool { return $this->admin; }
    public function getFirstVisitAt(): \DateTimeImmutable { return $this->firstVisitAt; }
    public function getLastVisitAt(): \DateTimeImmutable { return $this->lastVisitAt; }

    /** Navigateur et système lisibles à partir du user-agent. */
    public function getDevice(): string
    {
        $agent = $this->userAgent ?? '';
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge', str_contains($agent, 'OPR/') => 'Opera', str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome', str_contains($agent, 'Safari/') => 'Safari', default => 'Navigateur inconnu',
        };
        $system = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone', str_contains($agent, 'iPad') => 'iPad', str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows', str_contains($agent, 'Mac OS') => 'Mac', str_contains($agent, 'Linux') => 'Linux', default => null,
        };

        return $system ? $browser.' · '.$system : $browser;
    }
}
