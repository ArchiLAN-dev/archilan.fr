<?php

declare(strict_types=1);

namespace App\Surveys\Application\Query;

use App\Shared\Application\Exception\ConflictException;
use App\Shared\Application\Exception\ForbiddenException;
use App\Shared\Application\Exception\NotFoundException;
use App\Surveys\Application\Support\SurveyGate;
use App\Surveys\Application\Support\SurveyScope;
use Psr\Clock\ClockInterface;

/**
 * The surveys a member is asked, and one survey as the member answers it (story 51.2).
 *
 * @phpstan-import-type FormQuestion from MemberSurveyQueryInterface
 * @phpstan-import-type MyAnswer from MemberSurveyQueryInterface
 * @phpstan-import-type SurveyHeader from MemberSurveyQueryInterface
 *
 * @phpstan-type MemberSurvey array{id: string, title: string, eventId: string|null, eventTitle: string|null, anonymous: bool, closesAt: string, closed: bool, answered: bool}
 * @phpstan-type MySurvey array{id: string, title: string, audience: string, anonymous: bool, closesAt: string, answered: bool}
 * @phpstan-type SurveyForm array{id: string, eventId: string|null, title: string, intro: string, anonymous: bool, closesAt: string, answered: bool, questions: list<FormQuestion>, myAnswers: list<MyAnswer>|null}
 */
final readonly class MemberSurveyQuery
{
    /** Story 51.8: how long a closed survey the member answered stays in their list. */
    public const int ANSWERED_KEPT_DAYS = 30;

    public function __construct(
        private MemberSurveyQueryInterface $query,
        private SurveyAudienceQueryInterface $audience,
        private SurveyGate $gate,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The open surveys of an event that speak to the member.
     *
     * @return list<MySurvey>
     */
    public function forEvent(string $eventId, string $userId): array
    {
        $mine = array_values(array_filter(
            $this->query->openForEvent($eventId, $this->clock->now()),
            fn (array $survey): bool => $this->audience->includes(self::scopeOf($survey), $userId),
        ));
        $answered = $this->query->answered(array_column($mine, 'id'), $userId);

        return array_map(static fn (array $survey): array => [
            'id' => $survey['id'],
            'title' => $survey['title'],
            'audience' => $survey['audience'],
            'anonymous' => $survey['anonymous'],
            'closesAt' => $survey['closesAt']->format(\DateTimeInterface::ATOM),
            'answered' => in_array($survey['id'], $answered, true),
        ], $mine);
    }

    /**
     * Story 51.8: the surveys asked of the member, community and event surveys alike: the open ones whose audience
     * holds them, then those closed within the last {@see self::ANSWERED_KEPT_DAYS} days that they answered. Closing
     * soonest first.
     *
     * @return list<MemberSurvey>
     */
    public function forMember(string $userId): array
    {
        $now = $this->clock->now();
        $listed = $this->query->openedClosingAfter($now->modify(sprintf('-%d days', self::ANSWERED_KEPT_DAYS)), $now);
        $answered = $this->query->answered(array_map(static fn (array $survey): string => $survey['header']['id'], $listed), $userId);

        $mine = [];
        foreach ($listed as $survey) {
            $header = $survey['header'];
            $closed = $header['closesAt'] <= $now;
            $hasAnswered = in_array($header['id'], $answered, true);
            // A closed survey stays listed only as a trace of an answer; an open one is listed when it speaks to them.
            if ($closed ? !$hasAnswered : !$this->audience->includes(self::scopeOf($header), $userId)) {
                continue;
            }
            $mine[] = [
                'id' => $header['id'],
                'title' => $header['title'],
                'eventId' => $header['eventId'],
                'eventTitle' => $survey['eventTitle'],
                'anonymous' => $header['anonymous'],
                'closesAt' => $header['closesAt']->format(\DateTimeInterface::ATOM),
                'closed' => $closed,
                'answered' => $hasAnswered,
            ];
        }

        return $mine;
    }

    /**
     * The survey's questions and, for a nominative survey, the member's answers so far (null for an anonymous one).
     *
     * @return SurveyForm
     *
     * @throws NotFoundException  when the survey does not exist or is a draft
     * @throws ForbiddenException when the member is not in its audience
     * @throws ConflictException  when the survey is not open
     */
    public function form(string $surveyId, string $userId): array
    {
        $survey = $this->query->header($surveyId) ?? throw new NotFoundException('Sondage introuvable.', 'survey_not_found');
        $this->gate->assertAnswerable($survey['published'], $survey['opensAt'], $survey['closesAt'], self::scopeOf($survey), $userId, $this->clock->now());

        return [
            'id' => $survey['id'],
            'eventId' => $survey['eventId'],
            'title' => $survey['title'],
            'intro' => $survey['intro'],
            'anonymous' => $survey['anonymous'],
            'closesAt' => $survey['closesAt']->format(\DateTimeInterface::ATOM),
            'answered' => [] !== $this->query->answered([$surveyId], $userId),
            'questions' => $this->query->questions($surveyId),
            'myAnswers' => $survey['anonymous'] ? null : $this->query->myAnswers($surveyId, $userId),
        ];
    }

    /** @param SurveyHeader $survey */
    private static function scopeOf(array $survey): SurveyScope
    {
        return SurveyScope::read($survey['audience'], $survey['eventId'], $survey['audienceEventIds'], $survey['audienceGroupId']);
    }
}
