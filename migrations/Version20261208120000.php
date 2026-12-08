<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fichier clients (société, adresse, TVA, contact) lié aux factures et devis.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE client (id INT AUTO_INCREMENT NOT NULL, company VARCHAR(200) NOT NULL, address LONGTEXT NOT NULL, vat_number VARCHAR(40) DEFAULT NULL, first_name VARCHAR(100) DEFAULT NULL, last_name VARCHAR(100) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX IDX_CLIENT_COMPANY (company), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('ALTER TABLE invoice ADD client_id INT DEFAULT NULL, ADD CONSTRAINT FK_INVOICE_CLIENT FOREIGN KEY (client_id) REFERENCES client (id) ON DELETE SET NULL, ADD INDEX IDX_INVOICE_CLIENT (client_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE invoice DROP FOREIGN KEY FK_INVOICE_CLIENT');
        $this->addSql('ALTER TABLE invoice DROP INDEX IDX_INVOICE_CLIENT, DROP client_id');
        $this->addSql('DROP TABLE client');
    }
}
