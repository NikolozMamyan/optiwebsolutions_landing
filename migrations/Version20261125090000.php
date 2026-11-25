<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Historique des factures et devis, paiements et numérotation séquentielle.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE invoice (id INT AUTO_INCREMENT NOT NULL, number VARCHAR(40) NOT NULL, creation_token VARCHAR(32) NOT NULL, type VARCHAR(10) NOT NULL, client_name VARCHAR(200) NOT NULL, client_address LONGTEXT NOT NULL, date_start DATE NOT NULL, date_end DATE NOT NULL, bank_account VARCHAR(30) NOT NULL, items JSON NOT NULL, texts JSON NOT NULL, hidden_sections JSON NOT NULL, hidden_texts JSON NOT NULL, total NUMERIC(18, 2) NOT NULL, paid TINYINT(1) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_INVOICE_NUMBER (number), UNIQUE INDEX UNIQ_INVOICE_TOKEN (creation_token), INDEX IDX_INVOICE_CREATED (created_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
        $this->addSql('CREATE TABLE invoice_sequence (sequence_key VARCHAR(30) NOT NULL, sequence_value INT NOT NULL, PRIMARY KEY (sequence_key)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE invoice');
        $this->addSql('DROP TABLE invoice_sequence');
    }
}
