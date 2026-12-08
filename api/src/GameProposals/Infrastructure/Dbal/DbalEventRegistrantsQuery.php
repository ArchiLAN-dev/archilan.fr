<?php

declare(strict_types=1);

namespace App\GameProposals\Infrastructure\Dbal;

use App\GameProposals\Application\Query\EventRegistrantsQueryInterface;
use Doctrine\DBAL\Connection;

final readonly class DbalEventRegistrantsQuery implements EventRegistrantsQueryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function registrants(string $eventId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT u.id, u.display_name, u.email FROM registration r
             JOIN "user" u ON u.id = r.user_id
             WHERE r.event_id = :eventId AND r.status <> :cancelled AND u.deleted_at IS NULL
             ORDER BY u.id',
            ['eventId' => $eventId, 'cancelled' => 'cancelled'],
        );

        return array_map(static fn (array $row): array => [
            'userId' => is_string($row['id']) ? $row['id'] : '',
            'displayName' => is_string($row['display_name']) ? $row['display_name'] : '',
            'email' => is_string($row['email']) ? $row['email'] : '',
        ], $rows);
    }
}
