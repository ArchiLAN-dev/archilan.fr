<?php

declare(strict_types=1);

namespace App\Tests\Unit\Events;

use App\Events\Domain\Entity\Event;
use PHPUnit\Framework\TestCase;

/** Story 57.3: the vote on the games of an event and when it closes. */
final class EventGameVoteTest extends TestCase
{
    public function testANewEventHasNoVote(): void
    {
        $event = $this->event();

        self::assertFalse($event->isGameVoteEnabled());
        self::assertNull($event->getGameVoteClosesAt());
        self::assertFalse($event->isGameVoteOpen($this->now()));
    }

    public function testTheVoteClosesTheDayBeforeTheEventByDefault(): void
    {
        $event = $this->event();

        $event->configureGameVote(true, null, $this->now());

        self::assertEquals($this->now()->modify('+9 days'), $event->getGameVoteClosesAt());
        self::assertTrue($event->isGameVoteOpen($this->now()));
        self::assertFalse($event->isGameVoteOpen($this->now()->modify('+9 days')));
    }

    public function testTheAdminSetsTheClosingTime(): void
    {
        $event = $this->event();
        $closesAt = $this->now()->modify('+10 days -2 hours');

        $event->configureGameVote(true, $closesAt, $this->now());

        self::assertEquals($closesAt, $event->getGameVoteClosesAt());
    }

    public function testTheVoteCannotCloseAfterTheEventStarts(): void
    {
        $event = $this->event();

        $this->expectExceptionObject(new \DomainException('game_vote_closes_after_start'));

        $event->configureGameVote(true, $this->now()->modify('+10 days +1 minute'), $this->now());
    }

    public function testSwitchingTheVoteOffAndOnKeepsItsClosingTime(): void
    {
        $event = $this->event();
        $closesAt = $this->now()->modify('+5 days');
        $event->configureGameVote(true, $closesAt, $this->now());

        $event->configureGameVote(false, null, $this->now());
        self::assertNull($event->getGameVoteClosesAt());
        self::assertFalse($event->isGameVoteOpen($this->now()));

        $event->configureGameVote(true, null, $this->now());
        self::assertEquals($closesAt, $event->getGameVoteClosesAt());
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-05-01T10:00:00+00:00');
    }

    private function event(): Event
    {
        $now = $this->now();

        return Event::draft('Soirée', 'desc', $now->modify('+10 days'), $now->modify('+11 days'), 'Clermont', 40, $now, $now->modify('+9 days'), true, $now);
    }
}
