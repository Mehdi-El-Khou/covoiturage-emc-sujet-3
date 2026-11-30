<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130260000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vérification e-mail à l\'inscription (code à 6 chiffres)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD email_verified TINYINT(1) DEFAULT 0 NOT NULL, ADD email_verify_code_hash VARCHAR(64) DEFAULT NULL, ADD email_verify_expires_at DATETIME DEFAULT NULL');
        // Comptes déjà présents (démo) : considérés comme vérifiés.
        $this->addSql('UPDATE users SET email_verified = 1');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP email_verified, DROP email_verify_code_hash, DROP email_verify_expires_at');
    }
}
