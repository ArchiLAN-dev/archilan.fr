<?php

declare(strict_types=1);

namespace App\Surveys\Application\Support;

use App\Surveys\Domain\Entity\Survey;
use App\Surveys\Domain\Enum\SurveyAudience;

/**
 * Who a survey speaks to (story 51.7): its audience, its event for an event's audience, the events of an `alumni`
 * audience, the group of a `group` one (story 51.9). What the audience queries read instead of an event id alone.
 */
final readonly class SurveyScope
{
    /**
     * @param list<string> $audienceEventIds
     */
    public function __construct(
        public SurveyAudience $audience,
        public ?string $eventId,
        public array $audienceEventIds = [],
        public ?string $audienceGroupId = null,
    ) {
    }

    public static function of(Survey $survey): self
    {
        return new self($survey->getAudience(), $survey->getEventId(), $survey->getAudienceEventIds(), $survey->getAudienceGroupId());
    }

    /**
     * From a read row. The audience is written by the survey's own enum: an unknown value would be a corrupt row, read
     * as the narrowest audience of its kind.
     *
     * @param list<string> $audienceEventIds
     */
    public static function read(string $audience, ?string $eventId, array $audienceEventIds, ?string $audienceGroupId = null): self
    {
        $fallback = null === $eventId ? SurveyAudience::Alumni : SurveyAudience::Participants;

        return new self(SurveyAudience::tryFrom($audience) ?? $fallback, $eventId, $audienceEventIds, $audienceGroupId);
    }
}
