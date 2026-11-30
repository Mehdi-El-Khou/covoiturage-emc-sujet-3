<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130250000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Trajet : départ et arrivée confirmés par le conducteur';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trip ADD started_at DATETIME DEFAULT NULL, ADD finished_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trip DROP started_at, DROP finished_at');
    }
}
