<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Uniquement des ajouts : aucune facture, aucun client et aucune demande existante n'est modifié. */
final class Version20261231180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Suivi des devis et factures, fiches clients et prospects, mesure de fréquentation du site.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE client ADD email VARCHAR(180) DEFAULT NULL, ADD phone VARCHAR(40) DEFAULT NULL, ADD note LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE invoice ADD quote_status VARCHAR(10) DEFAULT NULL, ADD stage VARCHAR(10) DEFAULT NULL, ADD source_id INT DEFAULT NULL, ADD deductions JSON DEFAULT NULL, ADD due_date DATE DEFAULT NULL, ADD paid_at DATE DEFAULT NULL, ADD sent_at DATETIME DEFAULT NULL, ADD reminded_at DATETIME DEFAULT NULL, ADD reminders INT DEFAULT 0 NOT NULL, ADD share_token VARCHAR(32) DEFAULT NULL, ADD viewed_at DATETIME DEFAULT NULL, ADD answered_at DATETIME DEFAULT NULL, ADD answered_by VARCHAR(200) DEFAULT NULL, ADD answer LONGTEXT DEFAULT NULL, ADD recurrence VARCHAR(10) DEFAULT NULL, ADD next_issue_on DATE DEFAULT NULL, ADD note LONGTEXT DEFAULT NULL, ADD UNIQUE INDEX UNIQ_90651744D6594DD6 (share_token), ADD INDEX IDX_90651744953C1C61 (source_id), ADD CONSTRAINT FK_90651744953C1C61 FOREIGN KEY (source_id) REFERENCES invoice (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE prospect ADD status VARCHAR(10) DEFAULT \'new\' NOT NULL, ADD origin VARCHAR(12) DEFAULT \'site\' NOT NULL, ADD note LONGTEXT DEFAULT NULL, ADD follow_up_on DATE DEFAULT NULL, ADD client_id INT DEFAULT NULL, ADD INDEX IDX_C9CE8C7D19EB6921 (client_id), ADD CONSTRAINT FK_C9CE8C7D19EB6921 FOREIGN KEY (client_id) REFERENCES client (id) ON DELETE SET NULL');
        $this->addSql('CREATE TABLE site_visit (id INT AUTO_INCREMENT NOT NULL, view_key VARCHAR(16) NOT NULL, visitor VARCHAR(16) NOT NULL, day DATE NOT NULL, hour SMALLINT NOT NULL, visited_at DATETIME NOT NULL, kind VARCHAR(12) NOT NULL, path VARCHAR(190) NOT NULL, channel VARCHAR(12) DEFAULT NULL, referrer VARCHAR(120) DEFAULT NULL, campaign VARCHAR(120) DEFAULT NULL, device VARCHAR(8) NOT NULL, browser VARCHAR(20) NOT NULL, platform VARCHAR(20) NOT NULL, locale VARCHAR(2) NOT NULL, seconds SMALLINT DEFAULT 0 NOT NULL, INDEX IDX_SITE_VISIT_DAY (day, kind), INDEX IDX_SITE_VISIT_KEY (view_key), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE site_visit');
        $this->addSql('ALTER TABLE prospect DROP FOREIGN KEY FK_C9CE8C7D19EB6921, DROP INDEX IDX_C9CE8C7D19EB6921, DROP status, DROP origin, DROP note, DROP follow_up_on, DROP client_id');
        $this->addSql('ALTER TABLE invoice DROP FOREIGN KEY FK_90651744953C1C61, DROP INDEX IDX_90651744953C1C61, DROP INDEX UNIQ_90651744D6594DD6, DROP quote_status, DROP stage, DROP source_id, DROP deductions, DROP due_date, DROP paid_at, DROP sent_at, DROP reminded_at, DROP reminders, DROP share_token, DROP viewed_at, DROP answered_at, DROP answered_by, DROP answer, DROP recurrence, DROP next_issue_on, DROP note');
        $this->addSql('ALTER TABLE client DROP email, DROP phone, DROP note');
    }
}
