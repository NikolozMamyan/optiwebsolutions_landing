<?php

namespace App\Entity;

use App\Repository\ClientRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ClientRepository::class)]
#[ORM\Index(columns: ['company'])]
class Client
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200)]
    private string $company;

    #[ORM\Column(type: 'text')]
    private string $address;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $vatNumber = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $firstName = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $lastName = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $phone = null;

    /** Note interne, jamais imprimée. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(array $data)
    {
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->update($data);
    }

    /** @param array{company: string, address: string, vatNumber: string, firstName: string, lastName: string, email: string, phone: string, note: string} $data */
    public function update(array $data): void
    {
        $this->company = $data['company'];
        $this->address = $data['address'];
        $this->vatNumber = $data['vatNumber'] ?: null;
        $this->firstName = $data['firstName'] ?: null;
        $this->lastName = $data['lastName'] ?: null;
        $this->email = $data['email'] ?: null;
        $this->phone = $data['phone'] ?: null;
        $this->note = $data['note'] ?: null;
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int { return $this->id; }
    public function getCompany(): string { return $this->company; }
    public function getAddress(): string { return $this->address; }
    public function getVatNumber(): ?string { return $this->vatNumber; }
    public function getFirstName(): ?string { return $this->firstName; }
    public function getLastName(): ?string { return $this->lastName; }
    public function getEmail(): ?string { return $this->email; }
    public function getPhone(): ?string { return $this->phone; }
    public function getNote(): ?string { return $this->note; }
    public function getContactName(): ?string { return trim(($this->firstName ?? '').' '.($this->lastName ?? '')) ?: null; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    /** Bloc d'adresse imprimé sur les factures et devis : contact, adresse, n° de TVA. */
    public function getBillingAddress(): string
    {
        return implode("\n", array_filter([$this->getContactName(), $this->address, $this->vatNumber ? 'TVA intracommunautaire : '.$this->vatNumber : null]));
    }

    public function toFormData(): array
    {
        return ['company' => $this->company, 'address' => $this->address, 'vatNumber' => $this->vatNumber ?? '', 'firstName' => $this->firstName ?? '', 'lastName' => $this->lastName ?? '', 'email' => $this->email ?? '', 'phone' => $this->phone ?? '', 'note' => $this->note ?? ''];
    }
}
