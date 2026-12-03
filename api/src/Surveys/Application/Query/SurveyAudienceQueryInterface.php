<?php

declare(strict_types=1);

namespace App\Surveys\Application\Query;

use App\Surveys\Application\Support\SurveyScope;

/**
 * Who a survey speaks to (story 51.2), read in the registrations, the sessions, the accounts and the memberships:
 * - `registration` and `registrants`: an active registration on the event;
 * - `participants`: an active, confirmed registration with a slot in a session of the event that was launched; when
 *   no session of the event was ever launched, every active, confirmed registration;
 * - story 51.7, `members`: every account neither banned nor deleted; `adherents`: those with a membership valid now;
 *   `alumni`: those that were participants (as above) of one of the survey's audience events;
 * - story 51.9, `group`: the accounts of `members` in the survey's admin group now.
 *
 * @phpstan-type AudienceMember array{userId: string, registrationId: string|null, displayName: string}
 * @phpstan-type Recipient array{userId: string, displayName: string, email: string}
 */
interface SurveyAudienceQueryInterface
{
    public function includes(SurveyScope $scope, string $userId): bool;

    /** Story 51.7: how many members the audience has now. */
    public function size(SurveyScope $scope): int;

    /**
     * Story 51.4: the whole audience, one row per member, by display name. The registration is null for a community
     * audience.
     *
     * @return list<AudienceMember>
     */
    public function members(SurveyScope $scope): array;

    /**
     * Story 51.3: the members of the audience who have not answered the survey, whose account still exists; the
     * e-mail is empty when the account has none, or (community audience) when it was never verified.
     *
     * @return list<Recipient>
     */
    public function unanswered(SurveyScope $scope, string $surveyId): array;
}
