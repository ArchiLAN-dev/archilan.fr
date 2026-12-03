<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Story 51.9: the admin groups of members, and the group a `group` survey speaks to.
 */
final class Version20261203120000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Schema: member_group, member_group_member, survey.audience_group_id';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE member_group (id VARCHAR(32) NOT NULL, name VARCHAR(60) NOT NULL, description TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, created_by VARCHAR(32) NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TABLE member_group_member (group_id VARCHAR(32) NOT NULL, user_id VARCHAR(32) NOT NULL, added_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (group_id, user_id))');
        $this->addSql('CREATE INDEX idx_member_group_member_user ON member_group_member (user_id)');
        $this->addSql('ALTER TABLE survey ADD audience_group_id VARCHAR(32) DEFAULT NULL');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        // A `group` survey has no audience without its column: its rows go, children first (no foreign keys).
        $grouped = "SELECT id FROM survey WHERE audience = 'group'";
        $questions = 'SELECT id FROM survey_question WHERE survey_id IN ('.$grouped.')';
        $responses = 'SELECT id FROM survey_response WHERE survey_id IN ('.$grouped.')';
        $this->addSql('DELETE FROM survey_answer WHERE response_id IN ('.$responses.') OR question_id IN ('.$questions.')');
        $this->addSql('DELETE FROM survey_option WHERE question_id IN ('.$questions.')');
        $this->addSql('DELETE FROM survey_response WHERE survey_id IN ('.$grouped.')');
        $this->addSql('DELETE FROM survey_participation WHERE survey_id IN ('.$grouped.')');
        $this->addSql('DELETE FROM survey_question WHERE survey_id IN ('.$grouped.')');
        $this->addSql("DELETE FROM survey WHERE audience = 'group'");
        $this->addSql('ALTER TABLE survey DROP audience_group_id');
        $this->addSql('DROP TABLE member_group_member');
        $this->addSql('DROP TABLE member_group');
    }
}
