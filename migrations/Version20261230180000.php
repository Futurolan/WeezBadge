<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Journal des actions des utilisateurs.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE journal (id INT AUTO_INCREMENT NOT NULL, date DATETIME NOT NULL, actor_email VARCHAR(180) DEFAULT NULL, actor_name VARCHAR(180) DEFAULT NULL, target VARCHAR(255) NOT NULL, category VARCHAR(255) NOT NULL, details LONGTEXT NOT NULL, action VARCHAR(32) NOT NULL, failed TINYINT(1) NOT NULL, INDEX idx_journal_date (date), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE journal');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
