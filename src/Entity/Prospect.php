<?php

namespace App\Entity;

use App\Repository\ProspectRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ProspectRepository::class)]
#[ORM\Index(columns: ['created_at'])]
class Prospect
{
    public const STATUSES = ['new' => 'À traiter', 'contacted' => 'Contacté', 'quoted' => 'Devis envoyé', 'won' => 'Gagné', 'lost' => 'Perdu'];
    /** Hors du tableau de suivi : les prochains envois de cet expéditeur sont refusés. */
    public const SPAM = 'spam';
    public const ORIGINS = ['site' => 'Site web', 'phone' => 'Téléphone', 'referral' => 'Recommandation', 'network' => 'Réseau', 'offer_excel' => 'Offre Excel', 'other' => 'Autre'];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100), Assert\NotBlank, Assert\Length(max: 100)]
    private string $firstName;

    #[ORM\Column(length: 100), Assert\NotBlank, Assert\Length(max: 100)]
    private string $lastName;

    #[ORM\Column(length: 180), Assert\NotBlank, Assert\Email, Assert\Length(max: 180)]
    private string $email;

    #[ORM\Column(length: 40, nullable: true), Assert\Length(max: 40)]
    private ?string $phone;

    #[ORM\Column(type: 'text', nullable: true), Assert\Length(max: 5000)]
    private ?string $message;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(length: 10, options: ['default' => 'new'])]
    private string $status = 'new';

    #[ORM\Column(length: 12, options: ['default' => 'site'])]
    private string $origin = 'site';

    #[ORM\Column(type: 'text', nullable: true), Assert\Length(max: 5000)]
    private ?string $note = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $followUpOn = null;

    #[ORM\ManyToOne, ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Client $client = null;

    public function __construct(string $firstName, string $lastName, string $email, string $phone = '', string $message = '')
    {
        $this->firstName = trim($firstName);
        $this->lastName = trim($lastName);
        $this->email = mb_strtolower(trim($email));
        $this->phone = trim($phone) ?: null;
        $this->message = trim($message) ?: null;
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function setStatus(string $status): void
    {
        if ($status !== self::SPAM && !isset(self::STATUSES[$status])) throw new \InvalidArgumentException('Statut de prospect inconnu.');
        $this->status = $status;
        if (in_array($status, ['won', 'lost', self::SPAM], true)) $this->followUpOn = null;
    }

    public function setOrigin(string $origin): void { $this->origin = isset(self::ORIGINS[$origin]) ? $origin : 'other'; }
    public function setNote(string $note): void { $this->note = trim($note) ?: null; }
    public function setFollowUpOn(?\DateTimeImmutable $date): void { $this->followUpOn = $date; }
    public function setClient(?Client $client): void { $this->client = $client; }

    public function getStatus(): string { return $this->status; }
    public function getOrigin(): string { return $this->origin; }
    public function getOriginLabel(): string { return self::ORIGINS[$this->origin] ?? self::ORIGINS['other']; }
    public function getNote(): ?string { return $this->note; }
    public function getFollowUpOn(): ?\DateTimeImmutable { return $this->followUpOn; }
    public function getClient(): ?Client { return $this->client; }
    public function isOpen(): bool { return !in_array($this->status, ['won', 'lost', self::SPAM], true); }
    public function isSpam(): bool { return $this->status === self::SPAM; }

    /** Même expéditeur : même adresse (alias « +mot » et points Gmail ignorés), même téléphone ou même message recopié. */
    public function sameSender(self $other): bool
    {
        return array_intersect_assoc($this->fingerprint(), $other->fingerprint()) !== [];
    }

    /** @return array<string, string> */
    private function fingerprint(): array
    {
        [$local, $domain] = explode('@', $this->email, 2) + [1 => ''];
        $local = explode('+', $local, 2)[0];
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) [$local, $domain] = [str_replace('.', '', $local), 'gmail.com'];
        $phone = preg_replace('/^(?:00)?33|^0/', '', (string) preg_replace('/\D/', '', (string) $this->phone));
        $message = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $this->message)));

        return ['email' => $local.'@'.$domain] + (strlen($phone) >= 8 ? ['phone' => $phone] : []) + (mb_strlen($message) >= 40 ? ['message' => $message] : []);
    }
    public function getName(): string { return trim($this->firstName.' '.$this->lastName); }
    public function getId(): ?int { return $this->id; }
    public function getFirstName(): string { return $this->firstName; }
    public function getLastName(): string { return $this->lastName; }
    public function getEmail(): string { return $this->email; }
    public function getPhone(): ?string { return $this->phone; }
    public function getMessage(): ?string { return $this->message; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
