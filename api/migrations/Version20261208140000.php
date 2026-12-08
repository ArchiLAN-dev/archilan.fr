<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Story 57.5: the admin closes the vote on the games by hand and retains the games of the evening; the first
 * announcement is recorded so that the e-mail goes once.
 */
final class Version20261208140000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Schema: event.game_vote_closed_at, event.game_vote_announced_at, game_proposal.selected_rank, game_proposal.steam_app_id';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event ADD game_vote_closed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE event ADD game_vote_announced_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE game_proposal ADD selected_rank INT DEFAULT NULL');
        $this->addSql('ALTER TABLE game_proposal ADD steam_app_id INT DEFAULT NULL');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game_proposal DROP steam_app_id');
        $this->addSql('ALTER TABLE game_proposal DROP selected_rank');
        $this->addSql('ALTER TABLE event DROP game_vote_announced_at');
        $this->addSql('ALTER TABLE event DROP game_vote_closed_at');
    }
}
