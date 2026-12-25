<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225072338 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add event_invitation.departure_note';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event_invitation ADD departure_note VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event_invitation DROP departure_note');
    }
}
