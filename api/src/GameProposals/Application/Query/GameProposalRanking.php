<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Query;

/**
 * Story 57.4: the order of the proposals (most votes, then most owners, then the earliest proposed) and the size
 * warning: a game whose known maximum of players (online or local, the larger) is under the number of registrants.
 */
final class GameProposalRanking
{
    /**
     * Story 57.5: the games retained by the organisers first, in their order, then the others by the vote.
     *
     * @template T of array{votes: int, owners: int, proposedAt: string, id: string, selectedRank: int|null}
     *
     * @param list<T> $proposals
     *
     * @return list<T>
     */
    public static function rank(array $proposals): array
    {
        usort($proposals, static fn (array $a, array $b): int => [
            $a['selectedRank'] ?? PHP_INT_MAX, $b['votes'], $b['owners'], $a['proposedAt'], $a['id'],
        ] <=> [
            $b['selectedRank'] ?? PHP_INT_MAX, $a['votes'], $a['owners'], $b['proposedAt'], $b['id'],
        ]);

        return $proposals;
    }

    /** The larger known maximum of players, null when IGDB knows neither. */
    public static function maxPlayers(?int $online, ?int $offline): ?int
    {
        if (null === $online && null === $offline) {
            return null;
        }

        return max($online ?? 0, $offline ?? 0);
    }

    /** True when the game cannot take every registrant; never for an unknown maximum. */
    public static function tooSmall(?int $online, ?int $offline, int $registrants): bool
    {
        $max = self::maxPlayers($online, $offline);

        return null !== $max && $max < $registrants;
    }
}
