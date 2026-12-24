<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Production's schema is older than the baseline (Version20000101000000) says: it was created before
 * event_route.elevation and gpx (2023) and before the string columns became VARCHAR(255). The baseline
 * only checks that the tables exist, so it is recorded there without adding any of that. This brings
 * such a database up to date; what a database already has is skipped or changed to the same definition.
 */
final class Version20261224083500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bring databases older than the baseline up to date, event_route.title is a text';
    }

    public function up(Schema $schema): void
    {
        $route = $schema->getTable('event_route');
        if (!$route->hasColumn('elevation')) {
            $this->addSql('ALTER TABLE event_route ADD elevation INT DEFAULT NULL');
        }
        if (!$route->hasColumn('gpx')) {
            $this->addSql('ALTER TABLE event_route ADD gpx LONGTEXT DEFAULT NULL');
        }

        // Production has route titles longer than 255 characters
        $this->addSql('ALTER TABLE event_route CHANGE title title LONGTEXT NOT NULL, CHANGE gpx_slug gpx_slug VARCHAR(255) DEFAULT NULL');

        $this->addSql('ALTER TABLE blog CHANGE title title VARCHAR(255) NOT NULL, CHANGE summary summary VARCHAR(255) NOT NULL, CHANGE slug slug VARCHAR(255) NOT NULL, CHANGE published_at published_at DATETIME DEFAULT NULL, CHANGE modified_at modified_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE blog_section CHANGE title title VARCHAR(255) NOT NULL, CHANGE slug slug VARCHAR(255) NOT NULL');
        $this->addSql('ALTER TABLE event CHANGE title title VARCHAR(255) NOT NULL');
        $this->addSql('ALTER TABLE event_chronicle CHANGE title title VARCHAR(255) NOT NULL, CHANGE slug slug VARCHAR(255) NOT NULL, CHANGE summary summary VARCHAR(255) NOT NULL, CHANGE photo_album_g photo_album_g VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE event_invitation CHANGE title title VARCHAR(255) NOT NULL, CHANGE slug slug VARCHAR(255) NOT NULL, CHANGE summary summary VARCHAR(255) NOT NULL');
        $this->addSql('ALTER TABLE sport_type CHANGE title title VARCHAR(255) NOT NULL, CHANGE slug slug VARCHAR(255) NOT NULL, CHANGE description description VARCHAR(255) NOT NULL, CHANGE shortcut shortcut VARCHAR(255) NOT NULL, CHANGE image image VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE user CHANGE nick_name nick_name VARCHAR(255) NOT NULL, CHANGE email email VARCHAR(255) NOT NULL, CHANGE roles roles JSON NOT NULL, CHANGE password password VARCHAR(255) NOT NULL');

        if (!$schema->getTable('user')->hasIndex('UNIQ_8D93D649A045A5E9')) {
            $this->addSql('CREATE UNIQUE INDEX UNIQ_8D93D649A045A5E9 ON user (nick_name)');
        }
        if (!$schema->getTable('event_chronicle')->hasIndex('UNIQ_5A04E5D1EB92D913')) {
            $this->addSql('CREATE UNIQUE INDEX UNIQ_5A04E5D1EB92D913 ON event_chronicle (photo_album_g)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('It is not known which of these changes the database needed, and a shorter event_route.title would cut titles off.');
    }
}
