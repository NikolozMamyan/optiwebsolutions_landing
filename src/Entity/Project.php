<?php

namespace App\Entity;

use App\Repository\ProjectRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[ORM\Index(columns: ['updated_at'])]
class Project
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 160)]
    private string $name;

    #[ORM\Column(length: 160)]
    private string $slug;

    #[ORM\Column(length: 16, unique: true)]
    private string $token;

    #[ORM\Column(length: 200, nullable: true)]
    private ?string $clientName = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $entryFile = null;

    #[ORM\Column]
    private int $fileCount = 0;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $name, string $slug, ?string $clientName)
    {
        $this->token = bin2hex(random_bytes(4));
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->rename($name, $slug, $clientName);
    }

    public function rename(string $name, string $slug, ?string $clientName): void
    {
        $this->name = $name;
        $this->slug = $slug;
        $this->clientName = $clientName;
        $this->touch();
    }

    public function setFiles(string $entryFile, int $fileCount): void
    {
        $this->entryFile = $entryFile;
        $this->fileCount = $fileCount;
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getSlug(): string { return $this->slug; }
    public function getToken(): string { return $this->token; }
    public function getClientName(): ?string { return $this->clientName; }
    public function getEntryFile(): ?string { return $this->entryFile; }
    public function getFileCount(): int { return $this->fileCount; }
    public function hasFiles(): bool { return $this->entryFile !== null; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
}
