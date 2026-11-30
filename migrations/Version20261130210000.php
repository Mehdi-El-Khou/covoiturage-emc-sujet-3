<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add optional profile photo filename on users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD photo VARCHAR(120) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP photo');
    }
}
