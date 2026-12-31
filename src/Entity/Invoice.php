<?php

namespace App\Entity;

use App\Repository\InvoiceRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: InvoiceRepository::class)]
#[ORM\Index(columns: ['created_at'])]
class Invoice
{
    public const QUOTE_STATUSES = ['draft' => 'À envoyer', 'sent' => 'Envoyé', 'accepted' => 'Accepté', 'refused' => 'Refusé'];
    public const RECURRENCES = ['monthly' => ['label' => 'Tous les mois', 'months' => 1], 'quarterly' => ['label' => 'Tous les trimestres', 'months' => 3], 'yearly' => ['label' => 'Tous les ans', 'months' => 12]];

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

    /** Devis : draft, sent, accepted ou refused. Null pour une facture ou un devis antérieur au suivi. */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $quoteStatus = null;

    /** Facture née d'un devis : deposit (acompte) ou balance (totalité ou solde). */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $stage = null;

    #[ORM\ManyToOne(targetEntity: self::class), ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Invoice $source = null;

    /** Acomptes déjà facturés, déduits du total : [{number, date, total}]. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $deductions = null;

    /** Échéance d'une facture, fin de validité d'un devis. */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $dueDate = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $remindedAt = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $reminders = 0;

    /** Lien privé à transmettre au client. */
    #[ORM\Column(length: 32, nullable: true, unique: true)]
    private ?string $shareToken = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $viewedAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $answeredAt = null;

    /** Nom saisi par le client lorsqu'il répond en ligne. */
    #[ORM\Column(length: 200, nullable: true)]
    private ?string $answeredBy = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $answer = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $recurrence = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $nextIssueOn = null;

    /** Note interne, jamais imprimée ni transmise. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note = null;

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
        $this->shareToken = bin2hex(random_bytes(16));
        if ($type === 'quote') $this->quoteStatus = 'draft';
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
        $this->dueDate = $data['dueDate'] !== '' ? new \DateTimeImmutable($data['dueDate']) : null;
        $this->note = $data['note'] ?: null;
        $this->setRecurrence($data['recurrence'] ?: null);
        $this->setPaid($data['status'] === 'unknown' ? null : $data['status'] === 'paid', $data['paidAt'] !== '' ? new \DateTimeImmutable($data['paidAt']) : null);
    }

    /** Sans date fournie, un passage à « payée » est daté du jour ; une date déjà connue est conservée. */
    public function setPaid(?bool $paid, ?\DateTimeImmutable $date = null): void
    {
        $was = $this->paid;
        $this->paid = $this->type === 'invoice' ? $paid : false;
        if (!$this->paid) $this->paidAt = null;
        elseif ($date) $this->paidAt = $date;
        elseif (!$was) $this->paidAt = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function setRecurrence(?string $recurrence): void
    {
        $recurrence = $this->type === 'invoice' && isset(self::RECURRENCES[$recurrence ?? '']) ? $recurrence : null;
        if ($recurrence !== $this->recurrence) $this->nextIssueOn = $recurrence ? self::addMonths($this->createdAt->setTimezone(new \DateTimeZone('Europe/Paris')), self::RECURRENCES[$recurrence]['months']) : null;
        $this->recurrence = $recurrence;
    }

    public function scheduleNext(\DateTimeImmutable $date): void { $this->nextIssueOn = $this->recurrence ? $date : null; }

    /** Même jour, quelques mois plus tard ; une fin de mois reste une fin de mois. */
    public static function addMonths(\DateTimeImmutable $date, int $months): \DateTimeImmutable
    {
        $target = $date->modify('first day of this month')->modify("+$months months");
        $last = (int) $target->format('t');
        $day = $date->format('j') === $date->format('t') ? $last : min((int) $date->format('j'), $last);

        return $target->setDate((int) $target->format('Y'), (int) $target->format('n'), $day);
    }

    public function billedFrom(Invoice $quote, string $stage, array $deductions = []): void
    {
        $this->source = $quote;
        $this->stage = $stage;
        $this->deductions = $deductions ?: null;
    }

    public function setQuoteStatus(string $status, ?string $by = null, ?string $answer = null): void
    {
        if ($this->type !== 'quote' || !isset(self::QUOTE_STATUSES[$status])) throw new \InvalidArgumentException('Statut de devis inconnu.');
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($status === 'sent' && !$this->sentAt) $this->sentAt = $now;
        if (in_array($status, ['accepted', 'refused'], true)) {
            if ($status !== $this->quoteStatus) $this->answeredAt = $now;
            if ($by !== null) $this->answeredBy = $by;
            if ($answer !== null) $this->answer = $answer ?: null;
        } else {
            $this->answeredAt = $this->answeredBy = $this->answer = null;
        }
        $this->quoteStatus = $status;
        $this->updatedAt = $now;
    }

    public function markSent(): void
    {
        $this->sentAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($this->type === 'quote' && in_array($this->quoteStatus, [null, 'draft'], true)) $this->quoteStatus = 'sent';
    }

    public function markReminded(): void
    {
        $this->remindedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        ++$this->reminders;
    }

    public function markViewed(): void { $this->viewedAt ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC')); }
    public function ensureShareToken(): string { return $this->shareToken ??= bin2hex(random_bytes(16)); }
    public function setNote(string $note): void { $this->note = trim($note) ?: null; }

    public function getQuoteStatus(): ?string { return $this->quoteStatus; }
    public function getStage(): ?string { return $this->stage; }
    public function getSource(): ?Invoice { return $this->source; }
    public function getDeductions(): array { return $this->deductions ?? []; }
    public function getDueDate(): ?\DateTimeImmutable { return $this->dueDate; }
    public function getPaidAt(): ?\DateTimeImmutable { return $this->paidAt; }
    public function getSentAt(): ?\DateTimeImmutable { return $this->sentAt; }
    public function getRemindedAt(): ?\DateTimeImmutable { return $this->remindedAt; }
    public function getReminders(): int { return $this->reminders; }
    public function getShareToken(): ?string { return $this->shareToken; }
    public function getViewedAt(): ?\DateTimeImmutable { return $this->viewedAt; }
    public function getAnsweredAt(): ?\DateTimeImmutable { return $this->answeredAt; }
    public function getAnsweredBy(): ?string { return $this->answeredBy; }
    public function getAnswer(): ?string { return $this->answer; }
    public function getRecurrence(): ?string { return $this->recurrence; }
    public function getNextIssueOn(): ?\DateTimeImmutable { return $this->nextIssueOn; }
    public function getNote(): ?string { return $this->note; }
    public function isQuote(): bool { return $this->type === 'quote'; }

    /** Échéance ou validité dépassée, comparée au jour courant à Paris. */
    public function isPastDue(): bool
    {
        return $this->dueDate !== null && $this->dueDate->format('Y-m-d') < (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('Y-m-d');
    }

    public function isLate(): bool { return $this->type === 'invoice' && $this->paid === false && $this->isPastDue(); }

    /** État lisible, avec la classe de couleur associée. @return array{label: string, tone: string} */
    public function getState(): array
    {
        if ($this->type === 'quote') {
            if ($this->quoteStatus === null) return ['label' => 'Devis', 'tone' => 'quote'];
            if ($this->quoteStatus === 'sent' && $this->isPastDue()) return ['label' => 'Expiré', 'tone' => 'late'];

            return ['label' => self::QUOTE_STATUSES[$this->quoteStatus], 'tone' => ['draft' => 'unknown', 'sent' => 'quote', 'accepted' => 'paid', 'refused' => 'late'][$this->quoteStatus]];
        }
        if ($this->paid === null) return ['label' => 'À renseigner', 'tone' => 'unknown'];
        if ($this->paid) return ['label' => 'Payée', 'tone' => 'paid'];

        return $this->isLate() ? ['label' => 'En retard', 'tone' => 'late'] : ['label' => 'Non payée', 'tone' => 'unpaid'];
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
            'dueDate' => $this->dueDate?->format('Y-m-d') ?? '', 'paidAt' => $this->paidAt?->format('Y-m-d') ?? '',
            'recurrence' => $this->recurrence ?? '', 'note' => $this->note ?? '',
        ];
    }
}
