<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130240000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Driving licence photos: recto + verso instead of a single photo';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD license_photo_recto VARCHAR(120) DEFAULT NULL, ADD license_photo_verso VARCHAR(120) DEFAULT NULL');
        $this->addSql('UPDATE users SET license_photo_recto = license_photo WHERE license_photo IS NOT NULL');
        $this->addSql('ALTER TABLE users DROP license_photo');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD license_photo VARCHAR(120) DEFAULT NULL');
        $this->addSql('UPDATE users SET license_photo = license_photo_recto WHERE license_photo_recto IS NOT NULL');
        $this->addSql('ALTER TABLE users DROP license_photo_recto, DROP license_photo_verso');
    }
}
