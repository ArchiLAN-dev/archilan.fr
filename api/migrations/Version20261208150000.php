<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Story 57.6: the admin closes the proposals (the vote goes on) and takes an off-topic proposal out with a reason. */
final class Version20261208150000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Schema: event.game_proposals_closed_at, game_proposal.removed_by_admin_at, game_proposal.removal_reason';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE event ADD game_proposals_closed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE game_proposal ADD removed_by_admin_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE game_proposal ADD removal_reason VARCHAR(200) DEFAULT NULL');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game_proposal DROP removal_reason');
        $this->addSql('ALTER TABLE game_proposal DROP removed_by_admin_at');
        $this->addSql('ALTER TABLE event DROP game_proposals_closed_at');
    }
}
