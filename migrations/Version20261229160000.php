<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Identifiant Google stable et adresses e-mail en minuscules.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD google_id VARCHAR(64) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_google_id ON user (google_id)');
        $this->addSql('UPDATE user SET email = LOWER(TRIM(email))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_user_google_id ON user');
        $this->addSql('ALTER TABLE user DROP google_id');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
