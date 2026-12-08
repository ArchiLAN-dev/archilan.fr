<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Story 57.3: the vote on the games of an event (setting and closing time) and the games the registrants propose.
 * One active proposal per game and event, held by a partial unique index (a withdrawn one leaves room for a new one).
 */
final class Version20261208120000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Schema: event.game_vote_enabled, event.game_vote_closes_at, game_proposal';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event ADD game_vote_enabled BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE event ADD game_vote_closes_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('CREATE TABLE game_proposal (id VARCHAR(32) NOT NULL, event_id VARCHAR(32) NOT NULL, igdb_id INT NOT NULL, name VARCHAR(255) NOT NULL, slug VARCHAR(255) NOT NULL, cover_url VARCHAR(512) DEFAULT NULL, platforms JSON NOT NULL, max_players_online INT DEFAULT NULL, max_players_offline INT DEFAULT NULL, proposed_by VARCHAR(32) NOT NULL, proposed_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, withdrawn_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_game_proposal_event ON game_proposal (event_id, withdrawn_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_game_proposal_active ON game_proposal (event_id, igdb_id) WHERE withdrawn_at IS NULL');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE game_proposal');
        $this->addSql('ALTER TABLE event DROP game_vote_closes_at');
        $this->addSql('ALTER TABLE event DROP game_vote_enabled');
    }
}
