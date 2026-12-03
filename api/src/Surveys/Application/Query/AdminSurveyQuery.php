<?php

declare(strict_types=1);

namespace App\Surveys\Application\Query;

use App\Shared\Application\Exception\NotFoundException;
use App\Surveys\Application\Port\SurveyEventInterface;
use App\Surveys\Application\Support\SurveyScope;

/**
 * The surveys of an event, and the community surveys (story 51.7), for the admin screens (story 51.1).
 *
 * @phpstan-import-type SurveySummary from AdminSurveyQueryInterface
 * @phpstan-import-type QuestionView from AdminSurveyQueryInterface
 *
 * @phpstan-type AdminSurveyView array{id: string, eventId: string|null, title: string, intro: string, audience: string, audienceEventIds: list<string>, audienceGroupId: string|null, anonymous: bool, sendEmail: bool, status: string, opensAt: string, closesAt: string, publishedAt: string|null, openingNotifiedAt: string|null, reminderSentAt: string|null, lastRemindedAt: string|null, createdAt: string, updatedAt: string, questions: list<QuestionView>, audienceSize: int}
 */
final readonly class AdminSurveyQuery
{
    public function __construct(
        private AdminSurveyQueryInterface $query,
        private SurveyEventInterface $events,
        private SurveyAudienceQueryInterface $audience,
    ) {
    }

    /**
     * @return list<SurveySummary>
     *
     * @throws NotFoundException when the event does not exist
     */
    public function forEvent(string $eventId): array
    {
        if (null === $this->events->period($eventId)) {
            throw new NotFoundException('Événement introuvable.', 'event_not_found');
        }

        return $this->query->forEvent($eventId);
    }

    /**
     * Story 51.7: the surveys with no event.
     *
     * @return list<SurveySummary>
     */
    public function community(): array
    {
        return $this->query->community();
    }

    /**
     * With the size of its audience now (story 51.7), for the admin to see who a publication reaches.
     *
     * @return AdminSurveyView
     *
     * @throws NotFoundException when the survey does not exist
     */
    public function survey(string $surveyId): array
    {
        $survey = $this->query->survey($surveyId) ?? throw new NotFoundException('Sondage introuvable.', 'survey_not_found');

        return [
            ...$survey,
            'audienceSize' => $this->audience->size(SurveyScope::read($survey['audience'], $survey['eventId'], $survey['audienceEventIds'], $survey['audienceGroupId'])),
        ];
    }
}
