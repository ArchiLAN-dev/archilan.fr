<?php

declare(strict_types=1);

namespace App\Surveys\Infrastructure\Dbal;

use App\Registrations\Domain\Entity\Registration;
use App\Sessions\Domain\Entity\Session;
use App\Surveys\Application\Query\SurveyAudienceQueryInterface;
use App\Surveys\Application\Support\SurveyScope;
use App\Surveys\Domain\Enum\SurveyAudience;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Psr\Clock\ClockInterface;

/**
 * Story 51.2. A session counts as launched once it reached `running`: it is running, paused (`idle`, `restarting`),
 * stopped, crashed or finished. A session that failed before running never had players.
 *
 * Every audience is read as a query on the accounts (`u`); an event's audience joins its registrations (`r`).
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
        private ClockInterface $clock,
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
            ->select(self::registrationColumn($scope).' AS registration_id', 'u.id AS user_id', 'u.display_name')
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
        $email = $scope->audience->needsEvent() ? 'u.email' : "CASE WHEN u.email_verified_at IS NULL THEN '' ELSE u.email END";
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

    private static function registrationColumn(SurveyScope $scope): string
    {
        return $scope->audience->needsEvent() ? 'r.id' : 'NULL';
    }

    /** The accounts the audience takes in; the caller selects. */
    private function audience(SurveyScope $scope): QueryBuilder
    {
        if (null !== $scope->eventId && $scope->audience->needsEvent()) {
            return $this->eventAudience($scope->audience, $scope->eventId);
        }

        $qb = $this->connection->createQueryBuilder();
        $qb->from($this->connection->quoteSingleIdentifier('user'), 'u')
            ->where($qb->expr()->isNull('u.deleted_at'))
            ->andWhere($qb->expr()->isNull('u.banned_at'));

        switch ($scope->audience) {
            case SurveyAudience::Adherents:
                $membership = $this->connection->createQueryBuilder()
                    ->select('1')
                    ->from('memberships', 'm')
                    ->where('m.user_id = u.id')
                    ->andWhere('m.status = :active_membership')
                    ->andWhere('m.expires_at >= :now');
                $qb->andWhere('EXISTS ('.$membership->getSQL().')')
                    ->setParameter('active_membership', 'active')
                    ->setParameter('now', $this->clock->now()->format('Y-m-d H:i:sP'));
                break;
            case SurveyAudience::Alumni:
                $qb->andWhere('EXISTS ('.$this->alumniRegistration()->getSQL().')')
                    ->setParameter('alumni_events', $scope->audienceEventIds, ArrayParameterType::STRING)
                    ->setParameter('reserved', Registration::STATUS_RESERVED)
                    ->setParameter('launched', self::LAUNCHED, ArrayParameterType::STRING);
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
     * A confirmed registration of the account on one of the audience events, that played: a slot in a launched
     * session of its event, or any confirmed registration when that event never launched a session.
     */
    private function alumniRegistration(): QueryBuilder
    {
        $played = $this->connection->createQueryBuilder()
            ->select('1')
            ->from('session_slot', 'slot')
            ->innerJoin('slot', 'session', 's', 's.id = slot.session_id')
            ->where('slot.registration_id = ra.id')
            ->andWhere('s.event_id = ra.event_id')
            ->andWhere('s.status IN (:launched)');
        $anyLaunched = $this->connection->createQueryBuilder()
            ->select('1')
            ->from('session', 'sa')
            ->where('sa.event_id = ra.event_id')
            ->andWhere('sa.status IN (:launched)');

        return $this->connection->createQueryBuilder()
            ->select('1')
            ->from('registration', 'ra')
            ->where('ra.user_id = u.id')
            ->andWhere('ra.event_id IN (:alumni_events)')
            ->andWhere('ra.status = :reserved')
            ->andWhere('ra.submitted_at IS NOT NULL')
            ->andWhere('(EXISTS ('.$played->getSQL().') OR NOT EXISTS ('.$anyLaunched->getSQL().'))');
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
            $qb->andWhere($qb->expr()->isNotNull('r.submitted_at'));
            if ($this->anySessionLaunched($eventId)) {
                $launched = $this->connection->createQueryBuilder()
                    ->select('1')
                    ->from('session_slot', 'slot')
                    ->innerJoin('slot', 'session', 's', 's.id = slot.session_id')
                    ->where('slot.registration_id = r.id')
                    ->andWhere('s.event_id = r.event_id')
                    ->andWhere('s.status IN (:launched)');
                $qb->andWhere('EXISTS ('.$launched->getSQL().')')
                    ->setParameter('launched', self::LAUNCHED, ArrayParameterType::STRING);
            }
        }

        return $qb;
    }

    private function anySessionLaunched(string $eventId): bool
    {
        $qb = $this->connection->createQueryBuilder();

        return false !== $qb
            ->select('1')
            ->from('session', 's')
            ->where($qb->expr()->eq('s.event_id', ':event'))
            ->andWhere($qb->expr()->in('s.status', ':launched'))
            ->setParameter('event', $eventId)
            ->setParameter('launched', self::LAUNCHED, ArrayParameterType::STRING)
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
    }
}
