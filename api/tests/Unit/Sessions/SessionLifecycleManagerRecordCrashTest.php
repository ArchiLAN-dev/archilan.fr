<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sessions;

use App\Events\Domain\Repository\EventRepositoryInterface;
use App\GameSelection\Application\Message\RecordGenerationRequiredFileJob;
use App\GameSelection\Application\Query\ServedApworld;
use App\GameSelection\Application\Query\ServedApworldsQueryInterface;
use App\GameSelection\Domain\Repository\GameRepositoryInterface;
use App\Identity\Domain\Repository\UserRepositoryInterface;
use App\PersonalRuns\Domain\Repository\RunParticipantRepositoryInterface;
use App\PersonalRuns\Domain\Repository\RunRepositoryInterface;
use App\Registrations\Domain\Repository\RegistrationRepositoryInterface;
use App\Sessions\Application\Command\RecordSlotPresence;
use App\Sessions\Application\Message\NotifyGenerationFailureJob;
use App\Sessions\Application\Port\AchievementRecomputeTriggerInterface;
use App\Sessions\Application\Port\RunnerGatewayInterface;
use App\Sessions\Application\Service\SessionLifecycleManager;
use App\Sessions\Domain\Entity\Session;
use App\Sessions\Domain\Entity\SessionSlot;
use App\Sessions\Domain\Repository\SessionRepositoryInterface;
use App\Sessions\Domain\Repository\SessionSlotRepositoryInterface;
use App\Sessions\Domain\Repository\SlotPlaySpanRepositoryInterface;
use App\WeeklyRuns\Domain\Repository\WeeklyEntryRepositoryInterface;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class SessionLifecycleManagerRecordCrashTest extends TestCase
{
    private const string ABL_STDERR = <<<'LOG'
DEBUG worlds loaded: ["A Bug's Life"]
Exception: Too many upgrade items based on LEVEL_CAPS: 141 items for 16 locations. Disable some location categories/options or verify cap data.
Exception in <bound method BugsLifeWorld.create_items of <worlds.abugslife.BugsLifeWorld object at 0x7f>> for player 2, named masterkafey_ABL.
LOG;

    public function testRecordCrashAttributesFailureToNamedSlot(): void
    {
        $session = $this->generatingSession();
        $manager = $this->manager($session, [$this->slot('masterkafey_ABL')]);

        $result = $manager->recordCrash('session-1', self::ABL_STDERR);

        self::assertTrue($result['found']);
        self::assertSame(Session::STATUS_FAILED, $session->getStatus());
        self::assertSame([[
            'slotName' => 'masterkafey_ABL',
            'errors' => ['La génération a échoué à cause de ce slot : Exception: Too many upgrade items based on LEVEL_CAPS: 141 items for 16 locations. Disable some location categories/options or verify cap data.'],
        ]], $session->getValidationErrors());

        $logs = $session->getLastLogs();
        self::assertIsString($logs);
        self::assertStringNotContainsString('DEBUG', $logs);
        self::assertStringContainsString('Too many upgrade items', $logs);
    }

    public function testRecordCrashUnknownSlotFallsBackToGenericEntry(): void
    {
        $session = $this->generatingSession();
        $manager = $this->manager($session, [$this->slot('someone_else')]);

        $manager->recordCrash('session-1', self::ABL_STDERR);

        self::assertSame([[
            'slotName' => 'Génération',
            'errors' => ['La génération a échoué côté serveur : Exception: Too many upgrade items based on LEVEL_CAPS: 141 items for 16 locations. Disable some location categories/options or verify cap data.'],
        ]], $session->getValidationErrors());
    }

    public function testRecordCrashWithoutReasonKeepsGenericMessage(): void
    {
        $session = $this->generatingSession();
        $manager = $this->manager($session, [$this->slot('masterkafey_ABL')]);

        $manager->recordCrash('session-1', null);

        self::assertSame(Session::STATUS_FAILED, $session->getStatus());
        self::assertSame([[
            'slotName' => 'Génération',
            'errors' => ['La génération a échoué côté serveur. Vérifie ta configuration (YAML / jeux) puis relance.'],
        ]], $session->getValidationErrors());
        self::assertNull($session->getLastLogs());
    }

    public function testRecordCrashDispatchesNotificationJobWithFindings(): void
    {
        $session = $this->generatingSession();
        $dispatched = [];
        $bus = self::createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static function (object $message) use (&$dispatched): Envelope {
            $dispatched[] = $message;

            return new Envelope($message);
        });
        $manager = $this->manager($session, [$this->slot('masterkafey_ABL')], $bus);

        $manager->recordCrash('session-1', self::ABL_STDERR);

        self::assertCount(1, $dispatched);
        $job = $dispatched[0];
        self::assertInstanceOf(NotifyGenerationFailureJob::class, $job);
        self::assertSame('session-1', $job->sessionId);
        self::assertSame([[
            'slotName' => 'masterkafey_ABL',
            'message' => 'Exception: Too many upgrade items based on LEVEL_CAPS: 141 items for 16 locations. Disable some location categories/options or verify cap data.',
        ]], $job->findings);
        // Story 38.4 review: the apworld each game served when it crashed, for an event whose slots carry
        // no hash; the health report runs later, maybe after a promotion.
        self::assertSame(['game-1' => 'hash-served'], $job->servedApworldHashByGameId);
    }

    public function testRecordCrashDispatchesNotificationJobWithoutFindings(): void
    {
        $session = $this->generatingSession();
        $dispatched = [];
        $bus = self::createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static function (object $message) use (&$dispatched): Envelope {
            $dispatched[] = $message;

            return new Envelope($message);
        });
        $manager = $this->manager($session, [$this->slot('masterkafey_ABL')], $bus);

        $manager->recordCrash('session-1', null);

        self::assertCount(1, $dispatched);
        $job = $dispatched[0];
        self::assertInstanceOf(NotifyGenerationFailureJob::class, $job);
        self::assertSame([], $job->findings);
    }

    /** Story 44.3: a crash for want of a file asks the games of the session which one needed it. */
    public function testRecordCrashOnARequiredFileQueuesItsRecord(): void
    {
        $session = $this->generatingSession();
        $dispatched = [];
        $bus = self::createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static function (object $message) use (&$dispatched): Envelope {
            $dispatched[] = $message;

            return new Envelope($message);
        });
        $manager = $this->manager($session, [$this->slot('masterkafey_DKC3')], $bus);

        $manager->recordCrash('session-1', 'FileNotFoundError: dkc3.sfc does not exist, but DK3Settings.rom_file is required'."\n".'###ARCHILAN-FAILURE### {"type": "FileNotFoundError", "message": "dkc3.sfc does not exist", "requiredFile": {"setting": "DK3Settings.rom_file", "file": "dkc3.sfc", "extension": ".sfc", "md5s": ["120abf304f0c40fe059f6a192ed4f947"]}}');

        $jobs = array_values(array_filter($dispatched, static fn (object $m): bool => $m instanceof RecordGenerationRequiredFileJob));
        self::assertCount(1, $jobs);
        self::assertInstanceOf(RecordGenerationRequiredFileJob::class, $jobs[0]);
        self::assertSame(['game-1'], $jobs[0]->candidateGameIds);
        self::assertSame('DK3Settings.rom_file', $jobs[0]->requiredFile['setting']);
        self::assertSame(['120abf304f0c40fe059f6a192ed4f947'], $jobs[0]->requiredFile['md5s']);
    }

    /** Story 33.35: a player's file to fix is not an application fault - it stays out of the error tracker. */
    public function testRecordCrashBlamingASlotIsLoggedAsAWarning(): void
    {
        $levels = [];
        $manager = $this->manager($this->generatingSession(), [$this->slot('masterkafey_ABL')], logger: $this->crashLevels($levels));

        $manager->recordCrash('session-1', self::ABL_STDERR);

        self::assertSame([LogLevel::WARNING], $levels);
    }

    public function testRecordCrashNobodysSlotExplainsStaysAnError(): void
    {
        $levels = [];
        $manager = $this->manager($this->generatingSession(), [$this->slot('masterkafey_ABL')], logger: $this->crashLevels($levels));

        $manager->recordCrash('session-1', "Génération bloquée : aucun retour de l'orchestrateur.");

        self::assertSame([LogLevel::ERROR], $levels);
    }

    /** Story 33.36: a Fill.py failure that only one slot's items and locations explain is that player's to fix. */
    public function testRecordCrashOnAFillErrorOfOneSlotIsLoggedAsAWarning(): void
    {
        $levels = [];
        $manager = $this->manager($this->generatingSession(), [$this->slot('nova54_C2')], logger: $this->crashLevels($levels));

        $manager->recordCrash('session-1', '###ARCHILAN-FAILURE### '.json_encode([
            'type' => 'FillError',
            'message' => 'No more spots to place 2 items. Remaining locations are invalid. Unplaced items: Heywood Access Token (Player 2), Pacifica Access Token (Player 2) Unfilled locations: Gig: Psychofan (nova54_C2), Ending Reached (nova54_C2) Already placed 0:',
        ], JSON_THROW_ON_ERROR));

        self::assertSame([LogLevel::WARNING], $levels);
    }

    /** Story 33.36 review: a slot name the session does not have is a guess from the text, not a player to blame. */
    public function testRecordCrashBlamingAnUnknownSlotStaysAnError(): void
    {
        $levels = [];
        $manager = $this->manager($this->generatingSession(), [$this->slot('someone_else')], logger: $this->crashLevels($levels));

        $manager->recordCrash('session-1', self::ABL_STDERR);

        self::assertSame([LogLevel::ERROR], $levels);
    }

    public function testRecordCrashOnAFillErrorOfSeveralSlotsStaysAnError(): void
    {
        $levels = [];
        $manager = $this->manager($this->generatingSession(), [$this->slot('nova54_C2')], logger: $this->crashLevels($levels));

        $manager->recordCrash('session-1', '###ARCHILAN-FAILURE### '.json_encode([
            'type' => 'FillError',
            'message' => 'No more spots to place 2 items. Unplaced items: Token (Player 2), Sword (Player 3) Unfilled locations: Gig (nova54_C2), Chest (Alice)',
        ], JSON_THROW_ON_ERROR));

        self::assertSame([LogLevel::ERROR], $levels);
    }

    /**
     * A logger that collects the level of each `session.crash.failed` record.
     *
     * @param list<mixed> $levels
     */
    private function crashLevels(array &$levels): LoggerInterface
    {
        $logger = self::createStub(LoggerInterface::class);
        $logger->method('log')->willReturnCallback(static function (mixed $level, string|\Stringable $message) use (&$levels): void {
            if ('session.crash.failed' === (string) $message) {
                $levels[] = $level;
            }
        });

        return $logger;
    }

    private function generatingSession(): Session
    {
        $now = new \DateTimeImmutable('2026-07-30T12:00:00+00:00');
        $session = Session::create('session-1', 'event-1', $now);
        $session->transition(Session::STATUS_VALIDATING, $now);
        $session->transition(Session::STATUS_READY, $now);
        $session->transition(Session::STATUS_GENERATING, $now);

        return $session;
    }

    private function slot(string $slotName): SessionSlot
    {
        return SessionSlot::create('slot-1', 'session-1', 'registration-1', 'game-1', $slotName, 0, null);
    }

    /**
     * @param list<SessionSlot> $slots
     */
    private function manager(Session $session, array $slots, ?MessageBusInterface $bus = null, ?LoggerInterface $logger = null): SessionLifecycleManager
    {
        $sessions = self::createStub(SessionRepositoryInterface::class);
        $sessions->method('findById')->willReturn($session);

        $slotRepository = self::createStub(SessionSlotRepositoryInterface::class);
        $slotRepository->method('findBySessionId')->willReturn($slots);

        $clock = self::createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2026-07-30T12:34:56+00:00'));
        $served = self::createStub(ServedApworldsQueryInterface::class);
        $served->method('servedApworlds')->willReturn([new ServedApworld('game-1', 'hash-served'), new ServedApworld('game-other', 'hash-other')]);

        if (null === $bus) {
            $bus = self::createStub(MessageBusInterface::class);
            $bus->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));
        }

        return new SessionLifecycleManager(
            sessions: $sessions,
            slots: $slotRepository,
            runs: self::createStub(RunRepositoryInterface::class),
            runParticipants: self::createStub(RunParticipantRepositoryInterface::class),
            registrations: self::createStub(RegistrationRepositoryInterface::class),
            users: self::createStub(UserRepositoryInterface::class),
            events: self::createStub(EventRepositoryInterface::class),
            mercureHub: self::createStub(HubInterface::class),
            messageBus: $bus,
            logger: $logger ?? new NullLogger(),
            runnerGateway: self::createStub(RunnerGatewayInterface::class),
            weeklyEntries: self::createStub(WeeklyEntryRepositoryInterface::class),
            achievementRecomputeTrigger: self::createStub(AchievementRecomputeTriggerInterface::class),
            clock: $clock,
            servedApworlds: $served,
            games: self::createStub(GameRepositoryInterface::class),
            slotPresence: new RecordSlotPresence($sessions, $slotRepository, self::createStub(SlotPlaySpanRepositoryInterface::class), $clock),
        );
    }
}
