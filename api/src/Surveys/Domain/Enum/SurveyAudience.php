<?php

declare(strict_types=1);

namespace App\Surveys\Domain\Enum;

/**
 * Who a survey speaks to (story 51.1). Fixed once the survey is published. The first three speak to the
 * registrations of the survey's event; the others (story 51.7) to the community, on a survey with no event.
 */
enum SurveyAudience: string
{
    /** Whoever registers, during the registration (story 51.5), and those registered before the survey existed. */
    case Registration = 'registration';
    /** The active registrations of the event. */
    case Registrants = 'registrants';
    /** The registrations that played (story 51.2 defines it). */
    case Participants = 'participants';
    /**
     * Story 51.7, "everyone": every account that is neither banned nor deleted. Only a verified address gets the
     * e-mail; an unverified account still answers on the site.
     */
    case Members = 'members';
    /** Story 51.7: the accounts of `members` with a membership valid now. */
    case Adherents = 'adherents';
    /** Story 51.7: the accounts of `members` that were participants of at least one of the events the survey names. */
    case Alumni = 'alumni';
    /**
     * Story 51.9: the accounts of `members` in the admin group the survey names. Read live: who joins the group after
     * the publication is in the audience, who leaves it is out.
     */
    case Group = 'group';

    /** Whether the audience is read on an event's registrations, so the survey needs an event. */
    public function needsEvent(): bool
    {
        return match ($this) {
            self::Registration, self::Registrants, self::Participants => true,
            self::Members, self::Adherents, self::Alumni, self::Group => false,
        };
    }
}
