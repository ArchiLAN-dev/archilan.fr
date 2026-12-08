<?php

declare(strict_types=1);

namespace App\Tests\Unit\GameProposals;

use App\GameProposals\Application\Query\GameProposalRanking;
use PHPUnit\Framework\TestCase;

/** Story 57.4: the order of the proposed games and the size warning. */
final class GameProposalRankingTest extends TestCase
{
    public function testMostVotesFirstThenMostOwnersThenTheEarliest(): void
    {
        $ranked = GameProposalRanking::rank([
            ['id' => 'a', 'selectedRank' => null, 'votes' => 2, 'owners' => 0, 'proposedAt' => '2027-06-01T10:00:00+00:00'],
            ['id' => 'b', 'selectedRank' => null, 'votes' => 3, 'owners' => 0, 'proposedAt' => '2027-06-03T10:00:00+00:00'],
            ['id' => 'c', 'selectedRank' => null, 'votes' => 2, 'owners' => 4, 'proposedAt' => '2027-06-04T10:00:00+00:00'],
            ['id' => 'd', 'selectedRank' => null, 'votes' => 2, 'owners' => 0, 'proposedAt' => '2027-05-30T10:00:00+00:00'],
        ]);

        self::assertSame(['b', 'c', 'd', 'a'], array_column($ranked, 'id'));
    }

    public function testTheRetainedGamesComeFirstInTheirOrder(): void
    {
        $ranked = GameProposalRanking::rank([
            ['id' => 'a', 'selectedRank' => null, 'votes' => 9, 'owners' => 0, 'proposedAt' => '2027-06-01T10:00:00+00:00'],
            ['id' => 'b', 'selectedRank' => 2, 'votes' => 1, 'owners' => 0, 'proposedAt' => '2027-06-01T10:00:00+00:00'],
            ['id' => 'c', 'selectedRank' => 1, 'votes' => 0, 'owners' => 0, 'proposedAt' => '2027-06-01T10:00:00+00:00'],
        ]);

        self::assertSame(['c', 'b', 'a'], array_column($ranked, 'id'));
    }

    public function testAGameTooSmallForTheRegistrantsIsFlagged(): void
    {
        self::assertTrue(GameProposalRanking::tooSmall(8, null, 10));
        self::assertTrue(GameProposalRanking::tooSmall(null, 4, 5));
        self::assertFalse(GameProposalRanking::tooSmall(4, 12, 10), 'the larger of online and local counts');
        self::assertFalse(GameProposalRanking::tooSmall(10, null, 10));
        self::assertFalse(GameProposalRanking::tooSmall(null, null, 50), 'no warning for an unknown maximum');
    }
}
