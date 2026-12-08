<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Suivi des consultations des maquettes clients (par adresse IP).';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE project_visit (id INT AUTO_INCREMENT NOT NULL, project_id INT NOT NULL, ip VARCHAR(45) NOT NULL, user_agent VARCHAR(255) DEFAULT NULL, visit_count INT NOT NULL, admin TINYINT(1) NOT NULL, first_visit_at DATETIME NOT NULL, last_visit_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_PROJECT_VISIT_IP (project_id, ip), PRIMARY KEY (id), CONSTRAINT FK_PROJECT_VISIT_PROJECT FOREIGN KEY (project_id) REFERENCES project (id) ON DELETE CASCADE) DEFAULT CHARACTER SET utf8mb4 ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE project_visit');
    }
}
