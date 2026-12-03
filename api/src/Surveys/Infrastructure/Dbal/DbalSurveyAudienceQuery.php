<?php

declare(strict_types=1);

namespace App\Surveys\Infrastructure\Dbal;

use App\Membership\Application\Query\ActiveMembershipQueryInterface;
use App\Registrations\Domain\Entity\Registration;
use App\Sessions\Domain\Entity\Session;
use App\Surveys\Application\Port\SurveyGroupMembershipInterface;
use App\Surveys\Application\Query\SurveyAudienceQueryInterface;
use App\Surveys\Application\Support\SurveyScope;
use App\Surveys\Domain\Enum\SurveyAudience;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;

/**
 * Story 51.2. A session counts as launched once it reached `running`: it is running, paused (`idle`, `restarting`),
 * stopped, crashed or finished. A session that failed before running never had players.
 *
 * Every audience is read as a query on the accounts (`u`); an event's audience joins its registrations (`r`). A
 * participant, of an event's survey or of an `alumni` one, is decided once, by {@see played()}.
 */
final readonly class DbalSurveyAudienceQuery implements SurveyAudienceQueryInterface
{
    private const array LAUNCHED = [
        Session::STATUS_RUNNING,
        Session::STATUS_IDLE,
        Session::STATUS_RESTARTING,
        Session::STATUS_STOPPED,
        Session::STATUS_CRASHED,
        Session::STATUS_FINISHED,
    ];

    public function __construct(
        private Connection $connection,
        private ActiveMembershipQueryInterface $memberships,
        private SurveyGroupMembershipInterface $groups,
    ) {
    }

    public function includes(SurveyScope $scope, string $userId): bool
    {
        $qb = $this->audience($scope)->select('1');
        $qb->andWhere($qb->expr()->eq('u.id', ':user'))->setParameter('user', $userId);

        return false !== $qb->setMaxResults(1)->executeQuery()->fetchOne();
    }

    public function size(SurveyScope $scope): int
    {
        $count = $this->audience($scope)->select('COUNT(*)')->executeQuery()->fetchOne();

        return is_numeric($count) ? (int) $count : 0;
    }

    public function members(SurveyScope $scope): array
    {
        $rows = $this->audience($scope)
            ->select((self::readsRegistrations($scope) ? 'r.id' : 'NULL').' AS registration_id', 'u.id AS user_id', 'u.display_name')
            ->orderBy('LOWER(u.display_name)')
            ->addOrderBy('u.id')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(static fn (array $row): array => [
            'userId' => is_string($row['user_id']) ? $row['user_id'] : '',
            'registrationId' => is_string($row['registration_id']) ? $row['registration_id'] : null,
            'displayName' => is_string($row['display_name']) ? $row['display_name'] : '',
        ], $rows);
    }

    public function unanswered(SurveyScope $scope, string $surveyId): array
    {
        $answered = $this->connection->createQueryBuilder()
            ->select('1')
            ->from('survey_participation', 'p')
            ->where('p.survey_id = :survey')
            ->andWhere('p.user_id = u.id');
        // A community survey may reach accounts that never proved their address: they answer on the site, the
        // e-mail goes to verified addresses only (story 51.7).
        $email = self::readsRegistrations($scope) ? 'u.email' : "CASE WHEN u.email_verified_at IS NULL THEN '' ELSE u.email END";
        $qb = $this->audience($scope);
        $rows = $qb
            ->select('u.id AS user_id', 'u.display_name', $email.' AS email')
            ->andWhere($qb->expr()->isNull('u.deleted_at'))
            ->andWhere('NOT EXISTS ('.$answered->getSQL().')')
            ->setParameter('survey', $surveyId)
            ->orderBy('u.id')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(static fn (array $row): array => [
            'userId' => is_string($row['user_id']) ? $row['user_id'] : '',
            'displayName' => is_string($row['display_name']) ? $row['display_name'] : '',
            'email' => is_string($row['email']) ? $row['email'] : '',
        ], $rows);
    }

    /** Whether the audience is read on the event's registrations (`r`), or on the accounts alone. */
    private static function readsRegistrations(SurveyScope $scope): bool
    {
        return null !== $scope->eventId && $scope->audience->needsEvent();
    }

    /** The accounts the audience takes in; the caller selects. */
    private function audience(SurveyScope $scope): QueryBuilder
    {
        if (null !== $scope->eventId && self::readsRegistrations($scope)) {
            return $this->eventAudience($scope->audience, $scope->eventId);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->from($this->connection->quoteSingleIdentifier('user'), 'u')
            ->where($qb->expr()->isNull('u.deleted_at'))
            ->andWhere($qb->expr()->isNull('u.banned_at'));

        switch ($scope->audience) {
            case SurveyAudience::Adherents:
                // What an active membership is belongs to the Membership context.
                $adherents = $this->memberships->allActiveMemberIds();
                if ([] === $adherents) {
                    $qb->andWhere('1 = 0');
                    break;
                }
                $qb->andWhere($qb->expr()->in('u.id', ':adherents'))
                    ->setParameter('adherents', $adherents, ArrayParameterType::STRING);
                break;
            case SurveyAudience::Alumni:
                $alumni = $this->connection->createQueryBuilder()
                    ->select('1')
                    ->from('registration', 'ra')
                    ->where('ra.user_id = u.id')
                    ->andWhere('ra.event_id IN (:alumni_events)')
                    ->andWhere('ra.status = :reserved')
                    ->andWhere('ra.submitted_at IS NOT NULL')
                    ->andWhere($this->played('ra'));
                $qb->andWhere('EXISTS ('.$alumni->getSQL().')')
                    ->setParameter('alumni_events', $scope->audienceEventIds, ArrayParameterType::STRING)
                    ->setParameter('reserved', Registration::STATUS_RESERVED)
                    ->setParameter('launched', self::LAUNCHED, ArrayParameterType::STRING);
                break;
            case SurveyAudience::Group:
                // Story 51.9: who is in the group now; the groups belong to the Community context.
                $inGroup = null === $scope->audienceGroupId ? [] : $this->groups->memberIds($scope->audienceGroupId);
                if ([] === $inGroup) {
                    $qb->andWhere('1 = 0');
                    break;
                }
                $qb->andWhere($qb->expr()->in('u.id', ':group_members'))
                    ->setParameter('group_members', $inGroup, ArrayParameterType::STRING);
                break;
            case SurveyAudience::Members:
                break;
            default:
                // An event's audience without its event reaches nobody.
                $qb->andWhere('1 = 0');
        }

        return $qb;
    }

    /**
     * Story 51.2: a confirmed registration played its event when it has a slot in a launched session of it, or when
     * that event never launched a session. Uses the `:launched` parameter.
     */
    private function played(string $registration): string
    {
        $slot = $this->connection->createQueryBuilder()
            ->select('1')
            ->from('session_slot', 'slot')
            ->innerJoin('slot', 'session', 's', 's.id = slot.session_id')
            ->where(sprintf('slot.registration_id = %s.id', $registration))
            ->andWhere(sprintf('s.event_id = %s.event_id', $registration))
            ->andWhere('s.status IN (:launched)');
        $anyLaunched = $this->connection->createQueryBuilder()
            ->select('1')
            ->from('session', 'sa')
            ->where(sprintf('sa.event_id = %s.event_id', $registration))
            ->andWhere('sa.status IN (:launched)');

        return '(EXISTS ('.$slot->getSQL().') OR NOT EXISTS ('.$anyLaunched->getSQL().'))';
    }

    /** The active registrations of the event that the audience takes in, with their account. */
    private function eventAudience(SurveyAudience $audience, string $eventId): QueryBuilder
    {
        $qb = $this->connection->createQueryBuilder();
        $qb->from('registration', 'r')
            ->innerJoin('r', $this->connection->quoteSingleIdentifier('user'), 'u', 'u.id = r.user_id')
            ->where($qb->expr()->eq('r.event_id', ':event'))
            ->andWhere($qb->expr()->eq('r.status', ':reserved'))
            ->setParameter('event', $eventId)
            ->setParameter('reserved', Registration::STATUS_RESERVED);
        if (SurveyAudience::Participants === $audience) {
            $qb->andWhere($qb->expr()->isNotNull('r.submitted_at'))
                ->andWhere($this->played('r'))
                ->setParameter('launched', self::LAUNCHED, ArrayParameterType::STRING);
        }

        return $qb;
    }
}
