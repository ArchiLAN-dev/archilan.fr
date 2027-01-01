<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Story 9.63: the locations excluded at generation are set aside by the site, once per slot.
 */
final class Version20270101100000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Story 9.63: set-aside origin, session_set_aside_seed';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE session_set_aside_check ALTER set_aside_by DROP NOT NULL');
        $this->addSql("ALTER TABLE session_set_aside_check ADD origin VARCHAR(16) DEFAULT 'player' NOT NULL");
        $this->addSql('CREATE TABLE session_set_aside_seed (
            session_id VARCHAR(64) NOT NULL,
            slot_index INT NOT NULL,
            seeded_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY (session_id, slot_index)
        )');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE session_set_aside_seed');
        $this->addSql("DELETE FROM session_set_aside_check WHERE origin = 'excluded'");
        $this->addSql('ALTER TABLE session_set_aside_check DROP origin');
        $this->addSql('ALTER TABLE session_set_aside_check ALTER set_aside_by SET NOT NULL');
    }
}
