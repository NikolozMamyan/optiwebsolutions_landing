<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Import du registre Laragon avec conservation des références et des informations manquantes.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $registry = json_decode(file_get_contents(__DIR__.'/data/invoice_registry_20261125.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->abortIf(!is_array($registry['invoices'] ?? null) || !is_array($registry['sequences'] ?? null), 'Le registre Laragon est invalide.');

        $this->addSql('ALTER TABLE invoice ADD source_fingerprint VARCHAR(64) DEFAULT NULL, MODIFY client_name VARCHAR(200) DEFAULT NULL, MODIFY client_address LONGTEXT DEFAULT NULL, MODIFY date_start DATE DEFAULT NULL, MODIFY date_end DATE DEFAULT NULL, MODIFY bank_account VARCHAR(30) DEFAULT NULL, MODIFY total NUMERIC(18, 2) DEFAULT NULL, MODIFY paid TINYINT(1) DEFAULT NULL, ADD UNIQUE INDEX UNIQ_INVOICE_SOURCE_FINGERPRINT (source_fingerprint)');

        foreach ($registry['invoices'] as $fingerprint => $invoice) {
            $this->abortIf(!is_string($fingerprint) || !preg_match('/^[a-f0-9]{64}$/D', $fingerprint) || !is_array($invoice), 'Empreinte Laragon invalide.');
            $number = $invoice['number'] ?? '';
            $issuedAt = $invoice['issuedAt'] ?? '';
            $this->abortIf(!is_string($number) || !preg_match('/^INV-\d{8}-\d{4,}$/D', $number) || !is_string($issuedAt), 'Référence Laragon invalide.');
            $date = \DateTimeImmutable::createFromFormat(DATE_ATOM, $issuedAt);
            $this->abortIf(!$date || $date->format(DATE_ATOM) !== $issuedAt, 'Date d’émission Laragon invalide.');
            $date = $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');

            $this->addSql('INSERT INTO invoice (number, creation_token, source_fingerprint, type, items, texts, hidden_sections, hidden_texts, created_at, updated_at) SELECT ?, ?, ?, ?, ?, ?, ?, ?, ?, ? WHERE NOT EXISTS (SELECT 1 FROM invoice WHERE number = ? OR source_fingerprint = ?)', [
                $number, substr(hash('sha256', 'laragon:'.$fingerprint), 0, 32), $fingerprint, 'invoice',
                '[]', '[]', '[]', '[]', $date, $date, $number, $fingerprint,
            ]);
        }

        foreach ($registry['sequences'] as $day => $value) {
            $this->abortIf(!preg_match('/^\d{8}$/D', (string) $day) || !is_int($value) || $value < 0, 'Compteur Laragon invalide.');
            $this->addSql('INSERT INTO invoice_sequence (sequence_key, sequence_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE sequence_value = GREATEST(sequence_value, ?)', ['INV-'.$day, $value, $value]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Le retrait de cet import supprimerait des références historiques de factures.');
    }
}
