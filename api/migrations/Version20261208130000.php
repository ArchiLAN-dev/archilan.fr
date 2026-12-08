<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Story 57.4: what each registrant says of a proposed game: a vote and, apart from it, "I already own it". The
 * proposals' authors vote for their own game, so the existing ones get that vote.
 */
final class Version20261208130000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Schema: game_proposal_reaction';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE game_proposal_reaction (proposal_id VARCHAR(32) NOT NULL, user_id VARCHAR(32) NOT NULL, voted BOOLEAN DEFAULT false NOT NULL, owns BOOLEAN DEFAULT false NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (proposal_id, user_id))');
        $this->addSql('INSERT INTO game_proposal_reaction (proposal_id, user_id, voted, owns, updated_at) SELECT id, proposed_by, true, false, proposed_at FROM game_proposal WHERE withdrawn_at IS NULL');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE game_proposal_reaction');
    }
}
