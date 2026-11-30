<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replace carte grise / CNIE numbers with recto-verso photos';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vehicle ADD registration_card_recto VARCHAR(120) DEFAULT NULL, ADD registration_card_verso VARCHAR(120) DEFAULT NULL');
        $this->addSql('ALTER TABLE vehicle DROP registration_card_number');

        $this->addSql('ALTER TABLE users ADD national_id_recto VARCHAR(120) DEFAULT NULL, ADD national_id_verso VARCHAR(120) DEFAULT NULL');
        $this->addSql('ALTER TABLE users DROP national_id');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vehicle ADD registration_card_number VARCHAR(40) DEFAULT NULL');
        $this->addSql('ALTER TABLE vehicle DROP registration_card_recto, DROP registration_card_verso');

        $this->addSql('ALTER TABLE users ADD national_id VARCHAR(30) DEFAULT NULL');
        $this->addSql('ALTER TABLE users DROP national_id_recto, DROP national_id_verso');
    }
}
