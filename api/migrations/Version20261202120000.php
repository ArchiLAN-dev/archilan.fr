<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Story 51.7: a survey may have no event (a community survey), and an `alumni` audience names its events.
 */
final class Version20261202120000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Schema: survey.event_id nullable, survey.audience_event_ids';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE survey ALTER event_id DROP NOT NULL');
        $this->addSql("ALTER TABLE survey ADD audience_event_ids JSON DEFAULT '[]' NOT NULL");
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM survey WHERE event_id IS NULL');
        $this->addSql('ALTER TABLE survey DROP audience_event_ids');
        $this->addSql('ALTER TABLE survey ALTER event_id SET NOT NULL');
    }
}
