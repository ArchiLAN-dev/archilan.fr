<?php

declare(strict_types=1);

namespace App\PersonalRuns\Application\Handler;

use App\GameSelection\Domain\Repository\GameRepositoryInterface;
use App\Identity\Domain\Repository\UserRepositoryInterface;
use App\PersonalRuns\Application\Message\LaunchPersonalRunJob;
use App\PersonalRuns\Domain\Entity\Run;
use App\PersonalRuns\Domain\Repository\RunParticipantRepositoryInterface;
use App\PersonalRuns\Domain\Repository\RunRepositoryInterface;
use App\Sessions\Application\Port\PersonalRunAdvancerInterface;
use App\Sessions\Application\Port\RunnerGatewayInterface;
use App\Sessions\Application\Service\RequiredGenerationFiles;
use App\Sessions\Application\Support\SlotNameGenerator;
use App\Sessions\Domain\Entity\Session;
use App\Sessions\Domain\Entity\SessionSlot;
use App\Sessions\Domain\Entity\SlotCoPlayer;
use App\Sessions\Domain\Repository\SessionRepositoryInterface;
use App\Sessions\Domain\Repository\SessionSlotRepositoryInterface;
use App\Sessions\Domain\Repository\SlotCoPlayerRepositoryInterface;
use App\Shared\Application\Support\SlotYamlNameReader;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class LaunchPersonalRunJobHandler
{
    /** Archipelago's SlotType: 0 spectator, 1 player, 2 item-link group. Only 1 is a seat. */
    private const int SLOT_TYPE_PLAYER = 1;

    public function __construct(
        private RunRepositoryInterface $runs,
        private RunParticipantRepositoryInterface $participants,
        private UserRepositoryInterface $users,
        private GameRepositoryInterface $games,
        private SessionRepositoryInterface $sessions,
        private SessionSlotRepositoryInterface $slots,
        private SlotNameGenerator $slotNameGenerator,
        private RunnerGatewayInterface $runnerGateway,
        private PersonalRunAdvancerInterface $personalRunAdvancer,
        private LoggerInterface $logger,
        private ClockInterface $clock,
        private SlotCoPlayerRepositoryInterface $coPlayers,
        private RequiredGenerationFiles $requiredFiles,
    ) {
    }

    public function __invoke(LaunchPersonalRunJob $job): void
    {
        $run = $this->runs->findById($job->personalRunId);
        if (!$run instanceof Run) {
            // Story 33.35: the run was deleted between the launch and this job (or its retry) - nothing to launch,
            // nothing broken: a warning, out of the error tracker.
            $this->logger->warning('personal_run.launch.not_found', ['runId' => $job->personalRunId]);
            $this->requiredFiles->release($job->requiredFileIds);

            return;
        }

        if ($run->isImportedSeed()) {
            // Nothing is generated: a file provided anyway has nothing to feed.
            $this->requiredFiles->release($job->requiredFileIds);
            $this->launchImportedSeed($run);

            return;
        }

        $participants = $this->participants->findByRunId($run->getId());

        $slotsForSession = [];
        foreach ($participants as $participant) {
            foreach ($participant->getGameSlots() as $slot) {
                $slotsForSession[] = [
                    'userId' => $participant->getUserId(),
                    'slotId' => $slot['slotId'],
                    'gameId' => $slot['gameId'],
                    'slotOrder' => $slot['slotOrder'],
                    'playerYaml' => $slot['playerYaml'] ?? '',
                    'apworldHash' => $slot['apworldHash'] ?? '',
                ];
            }
        }

        if ([] === $slotsForSession) {
            $this->logger->error('personal_run.launch.no_slots', ['runId' => $job->personalRunId]);
            $this->requiredFiles->release($job->requiredFileIds);

            return;
        }

        $userIds = array_values(array_unique(array_column($slotsForSession, 'userId')));
        $gameIds = array_values(array_unique(array_column($slotsForSession, 'gameId')));

        $users = $this->users->findByIds($userIds);
        /** @var array<string, \App\Identity\Domain\Entity\User> $usersById */
        $usersById = [];
        foreach ($users as $user) {
            $usersById[$user->getId()] = $user;
        }

        $foundGames = $this->games->findByIds($gameIds);
        /** @var array<string, \App\GameSelection\Domain\Entity\Game> $gamesById */
        $gamesById = [];
        foreach ($foundGames as $game) {
            $gamesById[$game->getId()] = $game;
        }

        $generatorInput = [];
        foreach ($slotsForSession as $slot) {
            $user = $usersById[$slot['userId']] ?? null;
            $game = $gamesById[$slot['gameId']] ?? null;
            $generatorInput[] = [
                'playerName' => $user?->getDisplayName() ?? $user?->getEmail() ?? $slot['userId'],
                'archipelagoGameName' => $game?->getArchipelagoGameName() ?? '',
                'preferredName' => SlotYamlNameReader::read($slot['playerYaml']),
            ];
        }

        $slotNames = $this->slotNameGenerator->generate($generatorInput);

        $now = $this->clock->now();
        $sessionId = bin2hex(random_bytes(16));
        $session = Session::create($sessionId, $run->getId(), $now);
        $this->sessions->persist($session);

        $messageSlots = [];
        foreach ($slotsForSession as $i => $slot) {
            $user = $usersById[$slot['userId']] ?? null;
            $game = $gamesById[$slot['gameId']] ?? null;
            $slotName = $slotNames[$i];
            $playerName = $user?->getDisplayName() ?? $user?->getEmail() ?? $slot['userId'];
            $archipelagoGameName = $game?->getArchipelagoGameName() ?? '';

            $sessionSlot = SessionSlot::create(
                bin2hex(random_bytes(16)),
                $sessionId,
                $slot['userId'],
                $slot['gameId'],
                $slotName,
                $slot['slotOrder'],
                $slot['slotId'],
            );
            $this->slots->persist($sessionSlot);

            $playerYaml = ('' !== $slot['playerYaml'])
                ? $slot['playerYaml']
                : ($game?->getDefaultYaml() ?? '');

            $messageSlots[] = [
                'slotName' => $slotName,
                'playerName' => $playerName,
                'archipelagoGameName' => $archipelagoGameName,
                'playerYaml' => $playerYaml,
                'apworldHash' => $slot['apworldHash'],
            ];
        }

        $session->transition(Session::STATUS_VALIDATING, $now);
        $run->attachSession($sessionId);

        $this->sessions->flush();

        $configureSlots = array_map(
            static fn (array $slot): array => [
                'slotName' => $slot['slotName'],
                'apworldHash' => $slot['apworldHash'],
                'playerYaml' => $slot['playerYaml'],
            ],
            $messageSlots,
        );

        try {
            $configureResult = $this->runnerGateway->configureSession($sessionId, $configureSlots);
        } catch (\Throwable $e) {
            $this->logger->error('personal_run.launch.configure_failed', [
                'runId' => $job->personalRunId,
                'sessionId' => $sessionId,
                'error' => $e->getMessage(),
            ]);
            $session->transition(Session::STATUS_FAILED, $now);
            // Don't leave the run stuck on "starting": reset it so the owner can retry.
            $run->resetAfterValidationFailure($now);
            $this->sessions->flush();
            $this->requiredFiles->release($job->requiredFileIds);

            return;
        }

        if ($configureResult['valid']) {
            $session->transition(Session::STATUS_READY, $now);
            $this->sessions->flush();
            $this->personalRunAdvancer->autoAdvancePersonalRun($sessionId, $job->requiredFileIds);
        } else {
            $session->transition(Session::STATUS_FAILED, $now);
            $run->resetAfterValidationFailure($now);
            $this->sessions->flush();
            $this->requiredFiles->release($job->requiredFileIds);
        }

        $this->logger->info('personal_run.launch.dispatched', [
            'runId' => $job->personalRunId,
            'sessionId' => $sessionId,
            'slotCount' => count($messageSlots),
        ]);
    }

    /**
     * Launch a run whose seed was generated somewhere else (story 16.18).
     *
     * Nothing is generated and nothing is configured: the archive already exists, its slots were
     * read out of its multidata at import, and the orchestrator's launch-from-file path puts it in
     * the session volume. The session still walks the normal state machine, so everything
     * downstream - webhooks, idle, resume, recap - stays on the one path it knows.
     */
    private function launchImportedSeed(Run $run): void
    {
        $slots = $run->getImportedSlots();
        $outputKey = $run->getImportedOutputKey();
        if ([] === $slots || null === $outputKey) {
            $this->logger->error('personal_run.launch.imported_incomplete', ['runId' => $run->getId()]);

            return;
        }

        $now = $this->clock->now();
        $sessionId = bin2hex(random_bytes(16));
        $session = Session::create($sessionId, $run->getId(), $now);
        $this->sessions->persist($session);

        $created = 0;
        foreach ($slots as $slot) {
            if (self::SLOT_TYPE_PLAYER !== $slot['type']) {
                continue;
            }

            $assigned = $slot['assignedUserIds'];
            $this->slots->persist(SessionSlot::create(
                bin2hex(random_bytes(16)),
                $sessionId,
                // The first assignee owns the slot; an unassigned slot has no owner at all, and an
                // empty key is what the aggregates already skip rather than mis-attribute.
                $assigned[0] ?? '',
                '',
                $slot['name'],
                $slot['slot'],
                $slot['slotId'],
            ));
            ++$created;

            // Everyone after the first plays the slot without owning it (story 16.17).
            foreach (array_slice($assigned, 1) as $coPlayerId) {
                $this->coPlayers->persist(SlotCoPlayer::create(
                    bin2hex(random_bytes(16)),
                    $slot['slotId'],
                    $coPlayerId,
                    $now,
                ));
            }
        }

        $session->transition(Session::STATUS_VALIDATING, $now);
        $run->attachSession($sessionId);
        $session->transition(Session::STATUS_READY, $now);
        // No generation happens; the archive is the output, so the session walks through
        // "generating" without a container behind it and lands on "generated".
        $session->transition(Session::STATUS_GENERATING, $now);
        $session->transition(Session::STATUS_GENERATED, $now);
        $session->markGenerated($outputKey);
        $this->sessions->flush();

        $this->logger->info('personal_run.launch.imported', [
            'runId' => $run->getId(),
            'sessionId' => $sessionId,
            'slotCount' => $created,
        ]);

        $this->personalRunAdvancer->autoAdvancePersonalRun($sessionId);
    }
}
