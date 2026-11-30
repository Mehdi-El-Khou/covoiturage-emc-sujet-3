<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vehicle front/rear photos + registration card; user national ID + license photo';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vehicle ADD photo_front VARCHAR(120) DEFAULT NULL, ADD photo_rear VARCHAR(120) DEFAULT NULL, ADD registration_card_number VARCHAR(40) DEFAULT NULL');
        // Conserve l'ancienne photo unique comme photo avant, si elle existait.
        $this->addSql('UPDATE vehicle SET photo_front = photo WHERE photo IS NOT NULL AND photo_front IS NULL');
        $this->addSql('ALTER TABLE vehicle DROP photo');

        $this->addSql('ALTER TABLE users ADD national_id VARCHAR(30) DEFAULT NULL, ADD license_photo VARCHAR(120) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vehicle ADD photo VARCHAR(120) DEFAULT NULL');
        $this->addSql('UPDATE vehicle SET photo = photo_front WHERE photo_front IS NOT NULL');
        $this->addSql('ALTER TABLE vehicle DROP photo_front, DROP photo_rear, DROP registration_card_number');
        $this->addSql('ALTER TABLE users DROP national_id, DROP license_photo');
    }
}
