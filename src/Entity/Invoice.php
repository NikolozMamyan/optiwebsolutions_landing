<?php

namespace App\Entity;

use App\Repository\InvoiceRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: InvoiceRepository::class)]
#[ORM\Index(columns: ['created_at'])]
class Invoice
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 40, unique: true)]
    private string $number;

    #[ORM\Column(length: 32, unique: true)]
    private string $creationToken;

    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $sourceFingerprint = null;

    #[ORM\Column(length: 10)]
    private string $type;

    #[ORM\ManyToOne, ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Client $client = null;

    #[ORM\Column(length: 200, nullable: true)]
    private ?string $clientName = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $clientAddress = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $dateStart = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $dateEnd = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $bankAccount = null;

    #[ORM\Column(type: 'json')]
    private array $items;

    #[ORM\Column(type: 'json')]
    private array $texts;

    #[ORM\Column(type: 'json')]
    private array $hiddenSections;

    #[ORM\Column(type: 'json')]
    private array $hiddenTexts;

    #[ORM\Column(type: 'decimal', precision: 18, scale: 2, nullable: true)]
    private ?string $total = null;

    #[ORM\Column(nullable: true)]
    private ?bool $paid = false;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $number, string $creationToken, string $type, \DateTimeImmutable $createdAt)
    {
        $this->number = $number;
        $this->creationToken = $creationToken;
        $this->type = $type;
        $this->createdAt = $createdAt;
    }

    public function update(array $data, string $total, ?Client $client = null): void
    {
        $this->client = $client;
        $this->clientName = $data['clientName'];
        $this->clientAddress = $data['clientAddress'];
        $this->dateStart = new \DateTimeImmutable($data['dateStart']);
        $this->dateEnd = new \DateTimeImmutable($data['dateEnd']);
        $this->bankAccount = $data['bankAccount'];
        $this->items = $data['items'];
        $this->texts = $data['texts'];
        $this->hiddenSections = $data['hiddenSections'];
        $this->hiddenTexts = $data['hiddenTexts'];
        $this->total = $total;
        $this->setPaid($data['status'] === 'unknown' ? null : $data['status'] === 'paid');
    }

    public function setPaid(?bool $paid): void
    {
        $this->paid = $this->type === 'invoice' ? $paid : false;
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int { return $this->id; }
    public function getNumber(): string { return $this->number; }
    public function getSourceFingerprint(): ?string { return $this->sourceFingerprint; }
    public function getType(): string { return $this->type; }
    public function getClient(): ?Client { return $this->client; }
    public function getClientName(): ?string { return $this->clientName; }
    public function getClientAddress(): ?string { return $this->clientAddress; }
    public function getDateStart(): ?\DateTimeImmutable { return $this->dateStart; }
    public function getDateEnd(): ?\DateTimeImmutable { return $this->dateEnd; }
    public function getBankAccount(): ?string { return $this->bankAccount; }
    public function getItems(): array { return $this->items; }
    public function getTexts(): array { return $this->texts; }
    public function getHiddenSections(): array { return $this->hiddenSections; }
    public function getHiddenTexts(): array { return $this->hiddenTexts; }
    public function getTotal(): ?string { return $this->total; }
    public function isPaid(): ?bool { return $this->paid; }
    public function isComplete(): bool { return $this->total !== null; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    public function toFormData(): array
    {
        return [
            'creationToken' => $this->creationToken, 'type' => $this->type,
            'clientId' => (string) ($this->client?->getId() ?? ''), 'clientName' => $this->clientName ?? '', 'clientAddress' => $this->clientAddress ?? '',
            'dateStart' => $this->dateStart?->format('Y-m-d') ?? '', 'dateEnd' => $this->dateEnd?->format('Y-m-d') ?? '',
            'bankAccount' => $this->bankAccount ?? '', 'items' => $this->items, 'texts' => $this->texts,
            'hiddenSections' => $this->hiddenSections, 'hiddenTexts' => $this->hiddenTexts,
            'status' => $this->paid === null ? 'unknown' : ($this->paid ? 'paid' : 'unpaid'),
        ];
    }
}
