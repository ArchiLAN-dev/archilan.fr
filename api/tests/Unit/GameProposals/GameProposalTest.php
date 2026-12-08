<?php

declare(strict_types=1);

namespace App\Tests\Unit\GameProposals;

use App\GameProposals\Domain\Entity\GameProposal;
use PHPUnit\Framework\TestCase;

/** Story 57.6: an admin takes an off-topic proposal out with a reason. */
final class GameProposalTest extends TestCase
{
    public function testTheAdminTakesAProposalOutOfTheList(): void
    {
        $proposal = $this->proposal();

        $proposal->removeByAdmin('  Hors sujet  ', $this->now());

        self::assertFalse($proposal->isActive());
        self::assertTrue($proposal->isRemovedByAdmin());
        self::assertSame('Hors sujet', $proposal->getRemovalReason());
    }

    public function testAGameOfTheProgrammeLeavesItBeforeBeingTakenOut(): void
    {
        $proposal = $this->proposal();
        $proposal->retain(1, 367520);

        $this->expectExceptionMessage('game_proposal_retained');
        $proposal->removeByAdmin('Hors sujet', $this->now());
    }

    public function testItsAuthorCannotWithdrawAProposalTheAdminTookOut(): void
    {
        $proposal = $this->proposal();
        $proposal->removeByAdmin('Hors sujet', $this->now());

        $this->expectExceptionMessage('game_proposal_removed');
        $proposal->withdraw('u1', $this->now());
    }

    public function testTheReasonIsShortAndNotEmpty(): void
    {
        $this->expectExceptionMessage('game_proposal_removal_reason_invalid');

        $this->proposal()->removeByAdmin(str_repeat('a', GameProposal::REMOVAL_REASON_MAX_LENGTH + 1), $this->now());
    }

    public function testARemovedProposalCannotBeRemovedNorRetainedAgain(): void
    {
        $proposal = $this->proposal();
        $proposal->removeByAdmin('Hors sujet', $this->now());

        try {
            $proposal->removeByAdmin('Encore', $this->now());
            self::fail('removed twice');
        } catch (\DomainException $exception) {
            self::assertSame('game_proposal_not_active', $exception->getMessage());
        }

        $this->expectExceptionMessage('game_proposal_withdrawn');
        $proposal->retain(1, null);
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-05-01T10:00:00+00:00');
    }

    private function proposal(): GameProposal
    {
        return GameProposal::propose('p1', 'e1', 1234, 'Hollow Knight', 'hollow-knight', null, ['PC'], null, null, 'u1', $this->now());
    }
}
