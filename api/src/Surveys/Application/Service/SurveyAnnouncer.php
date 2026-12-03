<?php

declare(strict_types=1);

namespace App\Surveys\Application\Service;

use App\Communications\Application\Message\SurveyNoticeMessage;
use App\Surveys\Application\Message\NotifySurveyRecipientJob;
use App\Surveys\Application\Port\SurveyEventInterface;
use App\Surveys\Application\Query\SurveyAudienceQueryInterface;
use App\Surveys\Application\Support\SurveyScope;
use App\Surveys\Domain\Entity\Survey;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Story 51.3: tells the members of a survey's audience who have not answered it that it opened, or reminds them.
 * Called after the survey was saved: every send is best effort, and a failing one never undoes the others. The bell
 * (and the devices, by the member's preferences) always; the e-mail when the survey asks for it. Both go out through
 * {@see NotifySurveyRecipientJob}, one per member (story 51.7).
 */
final readonly class SurveyAnnouncer
{
    public const string OPENED = 'survey_opened';
    public const string REMINDER = 'survey_reminder';

    public function __construct(
        private SurveyAudienceQueryInterface $audience,
        private SurveyEventInterface $events,
        private MessageBusInterface $messageBus,
        private LoggerInterface $logger,
        private string $siteUrl,
    ) {
    }

    /**
     * Story 51.7: a community survey links to its own answer page, which comes with story 51.8. Until then it is not
     * announced, and its opening notice is not marked sent: it goes out at the first pass once 51.8 lifts this.
     */
    public static function canAnnounce(Survey $survey): bool
    {
        return null !== $survey->getEventId();
    }

    /** How many members were told. */
    public function announce(Survey $survey, bool $reminder): int
    {
        $recipients = $this->audience->unanswered(SurveyScope::of($survey), $survey->getId());
        $eventId = $survey->getEventId();
        // A community survey (story 51.7) has no event: no event title, and its own answer page (story 51.8).
        $eventTitle = null === $eventId ? '' : ($this->events->period($eventId)->title ?? '');
        $answerUrl = null === $eventId
            ? sprintf('%s/sondages/%s', rtrim($this->siteUrl, '/'), $survey->getId())
            : sprintf('%s/evenements/%s/sondages/%s', rtrim($this->siteUrl, '/'), $eventId, $survey->getId());
        $closesAt = $survey->getClosesAt()->setTimezone(new \DateTimeZone('Europe/Paris'))->format('d/m/Y \à H\hi');
        $payload = [
            'surveyId' => $survey->getId(),
            'surveyTitle' => $survey->getTitle(),
            'eventId' => $eventId,
            'eventTitle' => $eventTitle,
            'closesAt' => $survey->getClosesAt()->format(\DateTimeInterface::ATOM),
            'anonymous' => $survey->isAnonymous(),
        ];

        // Story 51.7: one job per member, so that telling every account stays a short pass and a failing send is
        // retried on its own.
        foreach ($recipients as $recipient) {
            $mail = !$survey->sendsEmail() || '' === $recipient['email'] ? null : new SurveyNoticeMessage(
                $recipient['email'],
                $recipient['displayName'],
                $survey->getTitle(),
                $eventTitle,
                $closesAt,
                $survey->isAnonymous(),
                $answerUrl,
                $reminder,
            );
            try {
                $this->messageBus->dispatch(new NotifySurveyRecipientJob($recipient['userId'], $reminder ? self::REMINDER : self::OPENED, $payload, $mail));
            } catch (\Throwable $e) {
                $this->logger->warning('survey.notice_failed', ['surveyId' => $survey->getId(), 'userId' => $recipient['userId'], 'error' => $e->getMessage()]);
            }
        }

        $this->logger->info($reminder ? 'survey.reminded' : 'survey.opening_notified', ['surveyId' => $survey->getId(), 'count' => count($recipients)]);

        return count($recipients);
    }
}
