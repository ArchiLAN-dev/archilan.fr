<?php

declare(strict_types=1);

namespace App\Tests\Unit\Surveys;

use App\Surveys\Domain\Entity\Survey;
use App\Surveys\Domain\Entity\SurveyQuestion;
use App\Surveys\Domain\Enum\QuestionKind;
use App\Surveys\Domain\Enum\SurveyAudience;
use App\Surveys\Domain\Enum\SurveyStatus;
use PHPUnit\Framework\TestCase;

/** Story 51.1: a survey's fields, its period, its publication and what publication fixes. */
final class SurveyTest extends TestCase
{
    public function testADraftIsTrimmedAndUnpublished(): void
    {
        $survey = $this->survey(title: '  Quand viens-tu ?  ', intro: ' Dis-nous tout. ');

        self::assertSame('Quand viens-tu ?', $survey->getTitle());
        self::assertSame('Dis-nous tout.', $survey->getIntro());
        self::assertSame(SurveyStatus::Draft, $survey->getStatus());
        self::assertNull($survey->getPublishedAt());
    }

    public function testATitleOutOfBoundsIsRefused(): void
    {
        foreach (['   ', str_repeat('a', Survey::MAX_TITLE + 1)] as $title) {
            try {
                $this->survey(title: $title);
                self::fail('A title out of bounds is refused.');
            } catch (\DomainException $e) {
                self::assertSame('survey_title_invalid', $e->getMessage());
            }
        }
    }

    public function testAnIntroTooLongIsRefused(): void
    {
        $this->expectExceptionMessage('survey_intro_invalid');

        $this->survey(intro: str_repeat('a', Survey::MAX_INTRO + 1));
    }

    public function testAPeriodThatClosesBeforeItOpensIsRefused(): void
    {
        $this->expectExceptionMessage('survey_period_invalid');

        $this->survey(opensAt: new \DateTimeImmutable('2026-11-20'), closesAt: new \DateTimeImmutable('2026-11-20'));
    }

    public function testADraftChangesItsAudienceAndAnonymity(): void
    {
        $survey = $this->survey();

        $survey->revise(null, null, SurveyAudience::Participants, true, false, null, null, new \DateTimeImmutable('2026-11-10'));

        self::assertSame(SurveyAudience::Participants, $survey->getAudience());
        self::assertTrue($survey->isAnonymous());
        self::assertFalse($survey->sendsEmail());
    }

    public function testARevisionChecksThePeriodWithTheDateLeftAsItIs(): void
    {
        $survey = $this->survey();

        $this->expectExceptionMessage('survey_period_invalid');

        $survey->revise(null, null, null, null, null, new \DateTimeImmutable('2026-12-31'), null, new \DateTimeImmutable('2026-11-10'));
    }

    public function testAPublishedSurveyKeepsItsAudienceAndAnonymity(): void
    {
        $survey = $this->published();

        foreach ([[SurveyAudience::Participants, null], [null, true]] as [$audience, $anonymous]) {
            try {
                $survey->revise(null, null, $audience, $anonymous, null, null, null, new \DateTimeImmutable('2026-11-10'));
                self::fail('A fixed field of a published survey does not change.');
            } catch (\DomainException $e) {
                self::assertSame('survey_locked_field', $e->getMessage());
            }
        }

        $survey->revise('Nouveau titre', null, SurveyAudience::Registrants, false, null, null, null, new \DateTimeImmutable('2026-11-10'));
        self::assertSame('Nouveau titre', $survey->getTitle());
    }

    public function testASurveyWithoutQuestionIsNotPublished(): void
    {
        $this->expectExceptionMessage('survey_questions_missing');

        $this->survey()->publish([], [], new \DateTimeImmutable('2026-11-10'));
    }

    public function testAChoiceQuestionNeedsTwoActiveOptionsToBePublished(): void
    {
        $question = SurveyQuestion::ask('q1', 's1', QuestionKind::Multiple, 'Quels jours ?', true, 0);

        $this->expectExceptionMessage('survey_question_options_missing');

        $this->survey()->publish([$question], ['q1' => 1], new \DateTimeImmutable('2026-11-10'));
    }

    public function testAPublishedSurveyIsNotPublishedAgainNorDeleted(): void
    {
        $survey = $this->published();

        self::assertTrue($survey->isPublished());
        self::assertEquals(new \DateTimeImmutable('2026-11-10'), $survey->getPublishedAt());
        try {
            $survey->publish([SurveyQuestion::ask('q2', 's1', QuestionKind::Text, 'Autre chose ?', false, 0)], [], new \DateTimeImmutable('2026-11-11'));
            self::fail('A survey is published once.');
        } catch (\DomainException $e) {
            self::assertSame('survey_already_published', $e->getMessage());
        }

        $this->expectExceptionMessage('survey_published');
        $survey->assertDeletable();
    }

    public function testTheOpeningIsAnnouncedOnceWhilePublishedAndOpen(): void
    {
        $draft = $this->survey();
        self::assertFalse($draft->isDueForOpeningNotice(new \DateTimeImmutable('2026-11-10')));

        $survey = $this->published();
        self::assertFalse($survey->isDueForOpeningNotice(new \DateTimeImmutable('2026-11-08')));
        self::assertTrue($survey->isDueForOpeningNotice(new \DateTimeImmutable('2026-11-10')));
        $survey->markOpeningNotified(new \DateTimeImmutable('2026-11-10'));
        self::assertFalse($survey->isDueForOpeningNotice(new \DateTimeImmutable('2026-11-11')));
        self::assertNull($survey->getReminderSentAt());
        self::assertFalse($survey->isDueForOpeningNotice(new \DateTimeImmutable('2026-11-21')));
    }

    public function testTheReminderIsDueTwoDaysBeforeTheCloseOrHalfwayThroughAShortPeriod(): void
    {
        self::assertEquals(new \DateTimeImmutable('2026-11-18'), $this->survey()->reminderDueAt());
        $short = $this->survey(opensAt: new \DateTimeImmutable('2026-11-09'), closesAt: new \DateTimeImmutable('2026-11-11'));
        self::assertEquals(new \DateTimeImmutable('2026-11-10'), $short->reminderDueAt());
    }

    public function testTheAutomaticReminderComesOnceAfterTheOpeningNotice(): void
    {
        $survey = $this->published();
        self::assertFalse($survey->isDueForReminder(new \DateTimeImmutable('2026-11-18T01:00')));

        $survey->markOpeningNotified(new \DateTimeImmutable('2026-11-10'));
        self::assertFalse($survey->isDueForReminder(new \DateTimeImmutable('2026-11-17T23:00')));
        self::assertTrue($survey->isDueForReminder(new \DateTimeImmutable('2026-11-18T01:00')));

        $survey->markAutomaticReminder(new \DateTimeImmutable('2026-11-18T01:00'), true);
        self::assertFalse($survey->isDueForReminder(new \DateTimeImmutable('2026-11-19')));
        self::assertTrue($survey->wasRemindedRecently(new \DateTimeImmutable('2026-11-18T12:00')));
        self::assertFalse($survey->wasRemindedRecently(new \DateTimeImmutable('2026-11-19T01:00')));
    }

    public function testAnOpeningAnnouncedAfterTheReminderTimeStandsForTheReminder(): void
    {
        $survey = $this->published();
        $survey->markOpeningNotified(new \DateTimeImmutable('2026-11-19'));

        self::assertNotNull($survey->getReminderSentAt());
        self::assertFalse($survey->isDueForReminder(new \DateTimeImmutable('2026-11-19T01:00')));
    }

    public function testAManualReminderNeedsAnOpenSurveyAndADayBetweenReminders(): void
    {
        $survey = $this->published();
        $survey->remindByHand(new \DateTimeImmutable('2026-11-12'));
        self::assertNotNull($survey->getOpeningNotifiedAt());
        self::assertEquals(new \DateTimeImmutable('2026-11-12'), $survey->getLastRemindedAt());

        try {
            $survey->remindByHand(new \DateTimeImmutable('2026-11-12T20:00'));
            self::fail('A second reminder within 24 hours is refused.');
        } catch (\DomainException $e) {
            self::assertSame('survey_remind_too_soon', $e->getMessage());
        }
        $survey->remindByHand(new \DateTimeImmutable('2026-11-13T00:00'));

        $this->expectExceptionMessage('survey_closed');
        $survey->remindByHand(new \DateTimeImmutable('2026-11-20T00:00'));
    }

    public function testARecentManualReminderSkipsTheAutomaticOne(): void
    {
        $survey = $this->published();
        $survey->remindByHand(new \DateTimeImmutable('2026-11-17T12:00'));
        $now = new \DateTimeImmutable('2026-11-18T01:00');

        self::assertTrue($survey->isDueForReminder($now));
        self::assertTrue($survey->wasRemindedRecently($now));
        $survey->markAutomaticReminder($now, false);
        self::assertFalse($survey->isDueForReminder($now));
        self::assertEquals(new \DateTimeImmutable('2026-11-17T12:00'), $survey->getLastRemindedAt());
    }

    public function testACommunitySurveyHasNoEventAndACommunityAudience(): void
    {
        $survey = $this->community(SurveyAudience::Members);

        self::assertNull($survey->getEventId());
        self::assertSame(SurveyAudience::Members, $survey->getAudience());
        self::assertSame([], $survey->getAudienceEventIds());
    }

    public function testAnAudienceThatDoesNotFitTheSurveyIsRefused(): void
    {
        foreach ([[null, SurveyAudience::Registrants], ['e1', SurveyAudience::Members], ['e1', SurveyAudience::Alumni]] as [$eventId, $audience]) {
            try {
                Survey::draft('s1', $eventId, 'T', '', $audience, false, false, new \DateTimeImmutable('2026-11-09'), new \DateTimeImmutable('2026-11-20'), new \DateTimeImmutable('2026-11-09'), ['e2']);
                self::fail('An audience that does not fit the survey is refused.');
            } catch (\DomainException $e) {
                self::assertSame('survey_audience_invalid', $e->getMessage());
            }
        }

        $this->expectExceptionMessage('survey_audience_invalid');
        $this->survey()->revise(null, null, SurveyAudience::Adherents, null, null, null, null, new \DateTimeImmutable('2026-11-10'));
    }

    public function testAnAlumniAudienceNamesOneToTwentyEvents(): void
    {
        $survey = $this->community(SurveyAudience::Alumni, [' e1 ', 'e2', 'e1', '']);
        self::assertSame(['e1', 'e2'], $survey->getAudienceEventIds());

        foreach ([[], array_map(static fn (int $i): string => 'e'.$i, range(1, Survey::MAX_AUDIENCE_EVENTS + 1))] as $eventIds) {
            try {
                $this->community(SurveyAudience::Alumni, $eventIds);
                self::fail('An alumni audience names 1 to 20 events.');
            } catch (\DomainException $e) {
                self::assertSame('survey_audience_events_invalid', $e->getMessage());
            }
        }

        // Another audience drops the events it is sent.
        self::assertSame([], $this->community(SurveyAudience::Members, ['e1'])->getAudienceEventIds());
    }

    public function testAPublishedAlumniSurveyKeepsItsEvents(): void
    {
        $survey = $this->community(SurveyAudience::Alumni, ['e1', 'e2']);
        $survey->publish([SurveyQuestion::ask('q1', 's1', QuestionKind::Text, 'Un mot ?', true, 0)], [], new \DateTimeImmutable('2026-11-10'));

        // The same events in another order are no change.
        $survey->revise('Nouveau', null, null, null, null, null, null, new \DateTimeImmutable('2026-11-11'), ['e2', 'e1']);
        self::assertSame('Nouveau', $survey->getTitle());

        $this->expectExceptionMessage('survey_locked_field');
        $survey->revise(null, null, null, null, null, null, null, new \DateTimeImmutable('2026-11-11'), ['e1']);
    }

    public function testAGroupAudienceNamesOneGroup(): void
    {
        self::assertSame('g1', $this->community(SurveyAudience::Group, groupId: ' g1 ')->getAudienceGroupId());
        foreach ([null, ' ', str_repeat('g', 33)] as $groupId) {
            try {
                $this->community(SurveyAudience::Group, groupId: $groupId);
                self::fail('A group audience names one group.');
            } catch (\DomainException $e) {
                self::assertSame('survey_audience_group_invalid', $e->getMessage());
            }
        }

        // Another audience drops the group it is sent; leaving the group audience drops it too.
        self::assertNull($this->community(SurveyAudience::Members, groupId: 'g1')->getAudienceGroupId());
        $survey = $this->community(SurveyAudience::Group, groupId: 'g1');
        $survey->revise(null, null, SurveyAudience::Adherents, null, null, null, null, new \DateTimeImmutable('2026-11-10'));
        self::assertNull($survey->getAudienceGroupId());

        $this->expectExceptionMessage('survey_audience_invalid');
        Survey::draft('s1', 'e1', 'T', '', SurveyAudience::Group, false, false, new \DateTimeImmutable('2026-11-09'), new \DateTimeImmutable('2026-11-20'), new \DateTimeImmutable('2026-11-09'), [], 'g1');
    }

    public function testAPublishedGroupSurveyKeepsItsGroup(): void
    {
        $survey = $this->community(SurveyAudience::Group, groupId: 'g1');
        $survey->publish([SurveyQuestion::ask('q1', 's1', QuestionKind::Text, 'Un mot ?', true, 0)], [], new \DateTimeImmutable('2026-11-10'));

        $survey->revise('Nouveau', null, null, null, null, null, null, new \DateTimeImmutable('2026-11-11'), null, 'g1');
        self::assertSame('Nouveau', $survey->getTitle());

        $this->expectExceptionMessage('survey_locked_field');
        $survey->revise(null, null, null, null, null, null, null, new \DateTimeImmutable('2026-11-11'), null, 'g2');
    }

    /** @param list<string> $eventIds */
    private function community(SurveyAudience $audience, array $eventIds = [], ?string $groupId = null): Survey
    {
        return Survey::draft('s1', null, 'Ton avis', '', $audience, false, false, new \DateTimeImmutable('2026-11-09'), new \DateTimeImmutable('2026-11-20'), new \DateTimeImmutable('2026-11-09'), $eventIds, $groupId);
    }

    private function published(): Survey
    {
        $survey = $this->survey();
        $survey->publish([SurveyQuestion::ask('q1', 's1', QuestionKind::Single, 'Tu dors sur place ?', true, 0)], ['q1' => 2], new \DateTimeImmutable('2026-11-10'));

        return $survey;
    }

    private function survey(
        string $title = 'Quand viens-tu ?',
        string $intro = '',
        ?\DateTimeImmutable $opensAt = null,
        ?\DateTimeImmutable $closesAt = null,
    ): Survey {
        return Survey::draft(
            's1',
            'e1',
            $title,
            $intro,
            SurveyAudience::Registrants,
            false,
            true,
            $opensAt ?? new \DateTimeImmutable('2026-11-09'),
            $closesAt ?? new \DateTimeImmutable('2026-11-20'),
            new \DateTimeImmutable('2026-11-09'),
        );
    }
}
