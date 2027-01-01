<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Story 9.62: the checks a player set aside, by session, Archipelago slot number and location id.
 */
final class Version20261222100000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Story 9.62: session_set_aside_check';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE session_set_aside_check (
            session_id VARCHAR(64) NOT NULL,
            slot_index INT NOT NULL,
            location_id BIGINT NOT NULL,
            location_name VARCHAR(200) NOT NULL,
            set_aside_by VARCHAR(36) NOT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY (session_id, slot_index, location_id)
        )');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE session_set_aside_check');
    }
}
