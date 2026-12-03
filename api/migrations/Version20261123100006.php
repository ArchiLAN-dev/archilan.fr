<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Story 51.7: a survey may have no event (a community survey), and an `alumni` audience names its events.
 */
final class Version20261123100006 extends AbstractMigration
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
        $this->addSql("ALTER TABLE survey ADD audience_event_ids JSONB DEFAULT '[]' NOT NULL");
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        // The survey tables have no foreign keys: a community survey's rows go, children first.
        $community = 'SELECT id FROM survey WHERE event_id IS NULL';
        $questions = 'SELECT id FROM survey_question WHERE survey_id IN ('.$community.')';
        $responses = 'SELECT id FROM survey_response WHERE survey_id IN ('.$community.')';
        $this->addSql('DELETE FROM survey_answer WHERE response_id IN ('.$responses.') OR question_id IN ('.$questions.')');
        $this->addSql('DELETE FROM survey_option WHERE question_id IN ('.$questions.')');
        $this->addSql('DELETE FROM survey_response WHERE survey_id IN ('.$community.')');
        $this->addSql('DELETE FROM survey_participation WHERE survey_id IN ('.$community.')');
        $this->addSql('DELETE FROM survey_question WHERE survey_id IN ('.$community.')');
        $this->addSql('DELETE FROM survey WHERE event_id IS NULL');
        $this->addSql('ALTER TABLE survey DROP audience_event_ids');
        $this->addSql('ALTER TABLE survey ALTER event_id SET NOT NULL');
    }
}
