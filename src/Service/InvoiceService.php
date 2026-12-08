<?php

namespace App\Service;

use App\Entity\Invoice;
use App\Repository\ClientRepository;
use App\Repository\InvoiceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class InvoiceService
{
    public const BANK_ACCOUNTS = [
        'revolut' => ['label' => 'Banque Revolut', 'details' => [
            'Bénéficiaire' => 'Nikoloz Mamyan', 'IBAN' => 'FR76 2823 3000 0133 4202 9555 989',
            'BIC / SWIFT' => 'REVOFRP2', 'Banque' => 'Revolut Bank UAB',
            'Adresse de la banque' => '10 avenue Kléber, 75116 Paris, France', 'BIC correspondant' => 'CHASDEFX',
        ]],
        'credit_mutuel' => ['label' => 'Crédit Mutuel', 'details' => [
            'Bénéficiaire' => 'M NIKOLOZ MAMYAN', 'RIB' => '10278 01019 00020684001 70',
            'IBAN' => 'FR76 1027 8010 1900 0206 8400 170', 'BIC / SWIFT' => 'CMCIFR2A', 'Banque' => 'Crédit Mutuel',
        ]],
    ];

    public const SECTIONS = [
        'activity' => 'Activité sous le logo', 'subtitle' => 'Sous-titre du document',
        'siren' => 'SIREN', 'siret' => 'SIRET', 'period' => 'Période', 'clientAddress' => 'Adresse du client',
        'bankDetails' => 'Coordonnées bancaires', 'subtotals' => 'Sous-total et total des remises',
        'paymentNote' => 'Texte de règlement', 'thankYou' => 'Remerciement',
        'contact' => 'Texte de contact', 'footer' => 'Pied de page',
    ];

    public const TEXT_LABELS = [
        'activity' => 'Activité', 'subtitle' => 'Sous-titre', 'paymentNote' => 'Règlement',
        'thankYou' => 'Remerciement', 'contact' => 'Contact', 'footer' => 'Pied de page',
    ];

    public function __construct(
        private EntityManagerInterface $manager,
        private InvoiceRepository $invoices,
        private ClientRepository $clients,
        private ValidatorInterface $validator,
    ) {}

    public function defaults(string $type = 'invoice'): array
    {
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
        $type = $type === 'quote' ? 'quote' : 'invoice';

        return [
            'creationToken' => bin2hex(random_bytes(16)), 'type' => $type, 'status' => 'unpaid',
            'clientId' => '', 'clientName' => '', 'clientAddress' => '', 'dateStart' => $today->format('Y-m-01'),
            'dateEnd' => $today->format('Y-m-d'), 'bankAccount' => '',
            'items' => [['description' => '', 'quantity' => '1', 'price' => '', 'discount' => '0', 'showDetails' => true]],
            'texts' => [
                'activity' => 'Infragérance · Hébergement · SaaS',
                'subtitle' => $type === 'quote' ? 'Proposition commerciale' : 'Document de facturation',
                'paymentNote' => 'Règlement par virement bancaire', 'thankYou' => 'Merci pour votre confiance.',
                'contact' => 'Pour toute question, contactez-nous : nikoloz.mamyan@optiwebsolutions.fr',
                'footer' => 'OPTIWEB SOLUTIONS · SIRET 85224940800026',
            ],
            'hiddenSections' => [], 'hiddenTexts' => [],
        ];
    }

    public function save(array $input, ?Invoice $invoice = null): array
    {
        $data = $this->defaults($invoice?->getType() ?? 'invoice');
        $errors = [];
        $lengths = ['creationToken' => 32, 'type' => 10, 'status' => 10, 'clientName' => 200, 'clientAddress' => 1000, 'dateStart' => 10, 'dateEnd' => 10, 'bankAccount' => 30];
        foreach ($lengths as $field => $max) {
            $value = $input[$field] ?? '';
            $data[$field] = is_string($value) ? trim($value) : '';
            if (!is_string($value) || count($this->validator->validate($data[$field], new Assert\Length(max: $max)))) {
                $errors[] = 'Le champ « '.$field.' » est invalide ou trop long.';
            }
        }
        // Un client choisi dans la liste fournit le nom et l'adresse ; sinon on garde ceux du document (anciens documents non liés).
        $clientId = $input['clientId'] ?? '';
        $client = is_string($clientId) && ctype_digit($clientId) ? $this->clients->find((int) $clientId) : null;
        $data['clientId'] = $client ? (string) $client->getId() : '';
        if ($client) {
            $data['clientName'] = mb_substr($client->getCompany(), 0, 200);
            $data['clientAddress'] = mb_substr($client->getBillingAddress(), 0, 1000);
        } elseif (is_string($clientId) && $clientId !== '') {
            $errors[] = 'Le client sélectionné n’existe plus.';
        }
        if ($data['clientName'] === '' || $data['clientAddress'] === '') $errors[] = 'Choisissez un client.';
        if (!in_array($data['type'], ['invoice', 'quote'], true) || ($invoice && $data['type'] !== $invoice->getType())) $errors[] = 'Le type de document est invalide.';
        $statuses = $invoice && $invoice->isPaid() === null ? ['paid', 'unpaid', 'unknown'] : ['paid', 'unpaid'];
        if (!in_array($data['status'], $statuses, true) || ($data['type'] === 'quote' && $data['status'] !== 'unpaid')) $errors[] = 'Le statut de paiement est invalide.';
        if (!preg_match('/^[a-f0-9]{32}$/D', $data['creationToken'])) $errors[] = 'Rechargez le formulaire avant de créer le document.';
        if (!isset(self::BANK_ACCOUNTS[$data['bankAccount']])) $errors[] = 'Choisissez un compte bancaire.';
        foreach (['dateStart', 'dateEnd'] as $field) {
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $data[$field]) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $data[$field]) : false;
            if (!$date || $date->format('Y-m-d') !== $data[$field] || $data[$field] < '1000-01-01') $errors[] = 'Les dates de la période sont invalides.';
        }
        if ($data['dateStart'] > $data['dateEnd']) $errors[] = 'La date de fin doit suivre la date de début.';

        $items = $input['items'] ?? [];
        $data['items'] = [];
        if (!is_array($items) || count($items) < 1 || count($items) > 100) {
            $errors[] = 'Ajoutez entre 1 et 100 prestations.';
            $items = [];
        }
        foreach (array_values($items) as $index => $item) {
            if (!is_array($item)) { $errors[] = 'Prestation invalide.'; continue; }
            $description = $item['description'] ?? '';
            $line = ['description' => is_string($description) ? trim($description) : ''];
            if ($line['description'] === '' || count($this->validator->validate($line['description'], new Assert\Length(max: 1000)))) {
                $errors[] = 'Renseignez une description de 1 à 1 000 caractères pour la prestation '.($index + 1).'.';
            }
            foreach (['quantity' => 1000000, 'price' => 1000000, 'discount' => 100] as $field => $max) {
                $value = $item[$field] ?? '';
                $line[$field] = is_string($value) ? str_replace(',', '.', trim($value)) : '';
                if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $line[$field]) || (float) $line[$field] > $max || ($field === 'quantity' && (float) $line[$field] <= 0)) {
                    $errors[] = 'Quantité, prix ou remise invalide pour la prestation '.($index + 1).' (2 décimales maximum, remise entre 0 et 100 %).';
                }
            }
            $line['showDetails'] = in_array($item['showDetails'] ?? false, [true, '1'], true);
            $data['items'][] = $line;
        }

        $texts = $input['texts'] ?? [];
        if (!is_array($texts)) { $errors[] = 'Les textes du document sont invalides.'; $texts = []; }
        foreach (self::TEXT_LABELS as $key => $label) {
            $value = $texts[$key] ?? '';
            $data['texts'][$key] = is_string($value) ? trim($value) : '';
            if (!is_string($value) || count($this->validator->validate($data['texts'][$key], new Assert\Length(max: 1000)))) $errors[] = 'Le texte « '.$label.' » est invalide ou trop long.';
        }
        $sections = $input['hiddenSections'] ?? [];
        $data['hiddenSections'] = [];
        if (!is_array($sections)) {
            $errors[] = 'Les options d’affichage sont invalides.';
        } else {
            foreach ($sections as $section) {
                if (!is_string($section) || !isset(self::SECTIONS[$section])) { $errors[] = 'Option d’affichage invalide.'; continue; }
                $data['hiddenSections'][] = $section;
            }
        }
        $hiddenTexts = $input['hiddenTexts'] ?? '';
        $data['hiddenTexts'] = [];
        if (!is_string($hiddenTexts) || count($this->validator->validate($hiddenTexts, new Assert\Length(max: 5000)))) {
            $errors[] = 'La liste des textes à masquer est invalide ou trop longue.';
        } else {
            $data['hiddenTexts'] = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/u', $hiddenTexts) ?: []), static fn (string $text): bool => $text !== '')));
        }
        if ($errors) return ['data' => $data, 'errors' => array_unique($errors), 'invoice' => null];

        $total = $this->totals($data['items'])['total'];
        if ($invoice) {
            $invoice->update($data, $total, $client);
            $this->manager->flush();
        } else {
            $invoice = $this->manager->wrapInTransaction(function () use ($data, $total, $client): Invoice {
                $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
                $prefix = $data['type'] === 'quote' ? 'DEV' : 'FAC';
                $key = $prefix.'-'.$now->format('Ymd');
                $connection = $this->manager->getConnection();
                $connection->executeStatement('INSERT INTO invoice_sequence (sequence_key, sequence_value) VALUES (?, 0) ON DUPLICATE KEY UPDATE sequence_value = sequence_value', [$key]);
                $last = (int) $connection->fetchOne('SELECT sequence_value FROM invoice_sequence WHERE sequence_key = ? FOR UPDATE', [$key]);
                $existing = $this->invoices->findOneBy(['creationToken' => $data['creationToken']]);
                if ($existing) return $existing;
                $connection->executeStatement('UPDATE invoice_sequence SET sequence_value = ? WHERE sequence_key = ?', [$last + 1, $key]);
                $created = new Invoice(sprintf('%s-%04d', $key, $last + 1), $data['creationToken'], $data['type'], $now->setTimezone(new \DateTimeZone('UTC')));
                $created->update($data, $total, $client);
                $this->manager->persist($created);

                return $created;
            });
            if ($invoice->toFormData() != $data) return ['data' => $data, 'errors' => ['Ce formulaire a déjà servi avec d’autres données. Rechargez la page pour créer un nouveau document.'], 'invoice' => null];
        }

        return ['data' => $data, 'errors' => [], 'invoice' => $invoice];
    }

    public function formData(Invoice $invoice): array
    {
        $defaults = $this->defaults($invoice->getType());
        $data = $invoice->toFormData();

        return [...$defaults, ...$data, 'items' => $data['items'] ?: $defaults['items'], 'texts' => [...$defaults['texts'], ...$data['texts']]];
    }

    public function totals(array $items): array
    {
        $gross = $discounts = $total = 0;
        $lines = [];
        foreach ($items as $item) {
            $quantity = (int) round((float) $item['quantity'] * 100);
            $price = (int) round((float) $item['price'] * 100);
            $rate = (int) round((float) $item['discount'] * 100);
            $lineGross = intdiv($quantity * $price + 50, 100);
            $discount = intdiv($lineGross * $rate + 5000, 10000);
            $lineTotal = $lineGross - $discount;
            $gross += $lineGross;
            $discounts += $discount;
            $total += $lineTotal;
            $lines[] = $this->decimal($lineTotal);
        }

        return ['gross' => $this->decimal($gross), 'discounts' => $this->decimal($discounts), 'total' => $this->decimal($total), 'lines' => $lines];
    }

    private function decimal(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
