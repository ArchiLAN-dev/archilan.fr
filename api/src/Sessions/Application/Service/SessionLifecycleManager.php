<?php

declare(strict_types=1);

namespace App\Sessions\Application\Service;

use App\Communications\Application\Message\SessionPausedWithoutSaveMessage;
use App\Communications\Application\Message\SessionRestartFailedMessage;
use App\Communications\Application\Message\SessionRunningMessage;
use App\Community\Application\Message\FriendActivityJob;
use App\Content\Domain\Entity\Post;
use App\Events\Domain\Entity\Event;
use App\Events\Domain\Repository\EventRepositoryInterface;
use App\GameSelection\Application\Message\RecordGenerationRequiredFileJob;
use App\GameSelection\Application\Query\ServedApworldsQueryInterface;
use App\GameSelection\Application\Support\GenerationFiles;
use App\GameSelection\Domain\Repository\GameRepositoryInterface;
use App\Identity\Domain\Repository\UserRepositoryInterface;
use App\PersonalRuns\Application\Message\NotifyRunPlayersJob;
use App\PersonalRuns\Domain\Entity\Run;
use App\PersonalRuns\Domain\Entity\RunParticipant;
use App\PersonalRuns\Domain\Repository\RunParticipantRepositoryInterface;
use App\PersonalRuns\Domain\Repository\RunRepositoryInterface;
use App\Registrations\Domain\Entity\Registration;
use App\Registrations\Domain\Repository\RegistrationRepositoryInterface;
use App\Sessions\Application\Command\RecordSlotPresence;
use App\Sessions\Application\Message\BuildSessionRecapJob;
use App\Sessions\Application\Message\NotifyGenerationFailureJob;
use App\Sessions\Application\Message\ResumeRunJob;
use App\Sessions\Application\Port\AchievementRecomputeTriggerInterface;
use App\Sessions\Application\Port\RunnerGatewayInterface;
use App\Sessions\Application\Port\SessionReconcilerInterface;
use App\Sessions\Application\Support\GenerationFailureFinding;
use App\Sessions\Application\Support\GenerationFailureParser;
use App\Sessions\Application\Support\GenerationFailureReport;
use App\Sessions\Domain\Entity\Session;
use App\Sessions\Domain\Entity\SessionSlot;
use App\Sessions\Domain\Repository\SessionRepositoryInterface;
use App\Sessions\Domain\Repository\SessionSlotRepositoryInterface;
use App\Sessions\Domain\ValueObject\SessionView;
use App\Wallet\Application\Message\ReconcileRunBronzeJob;
use App\WeeklyRuns\Domain\Entity\WeeklyEntry;
use App\WeeklyRuns\Domain\Repository\WeeklyEntryRepositoryInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class SessionLifecycleManager implements SessionReconcilerInterface
{
    public function __construct(
        private SessionRepositoryInterface $sessions,
        private SessionSlotRepositoryInterface $slots,
        private RunRepositoryInterface $runs,
        private RunParticipantRepositoryInterface $runParticipants,
        private RegistrationRepositoryInterface $registrations,
        private UserRepositoryInterface $users,
        private EventRepositoryInterface $events,
        private HubInterface $mercureHub,
        private MessageBusInterface $messageBus,
        private LoggerInterface $logger,
        private RunnerGatewayInterface $runnerGateway,
        private WeeklyEntryRepositoryInterface $weeklyEntries,
        private AchievementRecomputeTriggerInterface $achievementRecomputeTrigger,
        private ClockInterface $clock,
        private ServedApworldsQueryInterface $servedApworlds,
        private GameRepositoryInterface $games,
        private RecordSlotPresence $slotPresence,
        private string $runnerPublicHost = 'localhost',
    ) {
    }

    /**
     * @param list<array{registrationId: string, gameId: string, slotName: string, slotId?: string|null}> $slots
     *
     * @return array<string, mixed>
     */
    public function createSession(string $eventId, array $slots): array
    {
        $session = Session::create($this->generateId(), $eventId, $this->clock->now());
        $this->sessions->persist($session);

        foreach ($slots as $order => $slotData) {
            $slot = SessionSlot::create(
                $this->generateId(),
                $session->getId(),
                $slotData['registrationId'],
                $slotData['gameId'],
                $slotData['slotName'],
                $order,
                $slotData['slotId'] ?? null,
            );
            $this->slots->persist($slot);
        }

        $this->sessions->flush();
        $this->publish($session);

        $this->logger->info('session.created', ['sessionId' => $session->getId(), 'eventId' => $eventId, 'slotCount' => count($slots)]);

        return ['session' => $session->payload()];
    }

    /**
     * @return array<string, mixed>
     */
    public function getSession(string $sessionId): array
    {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false];
        }

        $slotsList = $this->slots->findBySessionId($sessionId);

        $gameIds = array_values(array_unique(array_filter(
            array_map(static fn (SessionSlot $s): string => $s->getGameId(), $slotsList),
            static fn (string $gameId): bool => '' !== $gameId,
        )));

        return [
            'found' => true,
            'session' => $session->payload(),
            'slots' => array_map(fn (SessionSlot $s) => $s->payload(), $slotsList),
            // Story 44.3: what the admin may be asked to provide before the generation.
            'generationFiles' => [] === $gameIds ? [] : GenerationFiles::forGames($this->games->findByIds($gameIds)),
        ];
    }

    /**
     * @param list<array{slotName: string, errors: list<string>}>|null $validationErrors
     *
     * @return array<string, mixed>
     */
    public function transition(
        string $sessionId,
        string $newStatus,
        ?string $host = null,
        ?int $port = null,
        ?string $password = null,
        ?array $validationErrors = null,
        ?int $bridgePort = null,
        ?string $runnerId = null,
        ?string $lastLogs = null,
        ?string $serverPassword = null,
    ): array {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false];
        }

        $now = $this->clock->now();

        if (null !== $runnerId && !$session->isLockedTo($runnerId)) {
            $this->logger->warning('session.transition.runner_mismatch', [
                'sessionId' => $sessionId,
                'expected' => $session->getRunnerId(),
                'got' => $runnerId,
                'to' => $newStatus,
            ]);

            return ['found' => true, 'errors' => ["Runner '$runnerId' non autorisé à modifier cette session."]];
        }

        $fromStatus = $session->getStatus();

        try {
            $session->transition($newStatus, $now, $host, $port, $password, $bridgePort, $serverPassword);
        } catch (\LogicException $e) {
            $this->logger->warning('session.transition.rejected', ['sessionId' => $sessionId, 'from' => $fromStatus, 'to' => $newStatus]);

            return ['found' => true, 'errors' => [$e->getMessage()]];
        }

        if (null !== $runnerId && null === $session->getRunnerId()) {
            $session->lockTo($runnerId, $now);
        }

        if (Session::STATUS_DRAFT === $newStatus && null !== $validationErrors) {
            $session->recordValidationErrors($validationErrors);

            $personalRun = $this->runs->findBySessionId($sessionId);
            if ($personalRun instanceof Run && Run::STATUS_STARTING === $personalRun->getStatus()) {
                $personalRun->resetAfterValidationFailure($now);
            }
        }

        if (null !== $lastLogs && in_array($newStatus, [Session::STATUS_FAILED, Session::STATUS_CRASHED], true)) {
            $session->recordLogs($lastLogs);
        }

        $shouldNotify = Session::STATUS_RUNNING === $newStatus && !$session->isNotified();
        if ($shouldNotify) {
            $session->markNotified($now);
        }

        if (Session::STATUS_RUNNING === $newStatus) {
            $personalRun = $this->runs->findBySessionId($sessionId);
            if ($personalRun instanceof Run) {
                $personalRun->markRunning($session->getHost() ?? '', $session->getPort() ?? 0, $now, $session->getPassword());
                // Story 41.37: its players get the run's bronze start, once. The job only reads the run's state,
                // so it may run before or after this commit.
                $this->messageBus->dispatch(new ReconcileRunBronzeJob($personalRun->getId()));
            }
        }

        if (Session::STATUS_CRASHED === $newStatus) {
            $personalRun = $this->runs->findBySessionId($sessionId);
            if ($personalRun instanceof Run) {
                $session->markIdle($session->getLastSaveKey(), true, $now);
                $personalRun->markStopped($now);
                $this->logger->info('session.crash_recovered_to_idle', ['sessionId' => $sessionId]);
            }
        }

        $this->sessions->flush();
        $this->publish($session);

        $this->logger->info('session.transition', ['sessionId' => $sessionId, 'from' => $fromStatus, 'to' => $session->getStatus()]);

        if ($shouldNotify) {
            $this->dispatchRunningNotifications($session);
            $this->dispatchFriendActivity($session);
            // Story 43.28: the players of a personal run hear that its server is up (ignored for an event).
            $this->messageBus->dispatch(NotifyRunPlayersJob::started($session->getId()));
        }

        return ['found' => true, 'session' => $session->payload()];
    }

    /**
     * Record a crash reported by the orchestrateur, mapping it to a *valid terminal* state by
     * the current status so the session never hangs (story 17.11):
     *  - generating/launching  → failed (terminal) + the personal run is reset off "starting"
     *    and the reason surfaced, so the owner can fix & retry;
     *  - running               → crashed (existing idle-recovery via transition()).
     * Any other state is logged at error level rather than silently succeeding.
     *
     * @return array<string, mixed>
     */
    public function recordCrash(string $sessionId, ?string $reason = null): array
    {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false];
        }

        $from = $session->getStatus();

        // Runtime crash keeps the existing crashed → idle recovery path.
        if (Session::STATUS_RUNNING === $from) {
            return $this->transition($sessionId, Session::STATUS_CRASHED, lastLogs: $reason);
        }

        if (!in_array($from, [Session::STATUS_GENERATING, Session::STATUS_LAUNCHING], true)) {
            // Crash from an unexpected state: don't 200 blindly - log it loudly.
            $this->logger->error('session.crash.unexpected_state', ['sessionId' => $sessionId, 'from' => $from]);

            return ['found' => true, 'errors' => ["Crash signalé depuis un état inattendu '$from'."]];
        }

        $now = $this->clock->now();
        $session->transition(Session::STATUS_FAILED, $now);

        // Story 9.40: attribute the failure to the faulty slot(s) when the generator's stderr
        // names them, so the right player sees the world's actionable message instead of a
        // generic "ça a planté".
        $report = GenerationFailureParser::parse($reason);
        $knownSlotNames = array_map(
            static fn (SessionSlot $slot): string => $slot->getSlotName(),
            $this->slots->findBySessionId($sessionId),
        );
        $session->recordValidationErrors($this->crashValidationErrors($knownSlotNames, $report));
        if ('' !== $report->cleanedLog) {
            $session->recordLogs($report->cleanedLog);
        }

        $personalRun = $this->runs->findBySessionId($sessionId);
        if ($personalRun instanceof Run && Run::STATUS_STARTING === $personalRun->getStatus()) {
            $personalRun->resetAfterValidationFailure($now);
        }

        $this->sessions->flush();
        $this->publish($session);

        // Story 9.41: notify the faulty players and the owner after the crash is committed.
        $this->messageBus->dispatch(new NotifyGenerationFailureJob(
            $sessionId,
            array_map(
                static fn (GenerationFailureFinding $finding): array => [
                    'slotName' => $finding->slotName,
                    'message' => $finding->message,
                ],
                $report->findings,
            ),
            $this->servedApworldHashes($sessionId),
        ));

        // Story 44.3: a generation that failed for want of a file proves the game needs it.
        $requiredFile = GenerationFailureParser::requiredFile($reason);
        if (null !== $requiredFile) {
            $gameIds = array_values(array_filter(array_map(
                static fn (SessionSlot $slot): string => $slot->getGameId(),
                $this->slots->findBySessionId($sessionId),
            ), static fn (string $gameId): bool => '' !== $gameId));
            $this->messageBus->dispatch(new RecordGenerationRequiredFileJob($gameIds, $requiredFile->toRecord()));
        }

        // Story 33.35: a generation refused by a player's file (an option out of bounds, an invalid YAML, a world
        // crashing on its settings) is shown to that player and the owner already - content to fix, not a fault of
        // the application, so it stays out of the error tracker. A failure nobody's slot explains stays an error.
        // A name the session does not know (a guess from a failure text) blames nobody.
        $blamesASlot = [] !== array_filter(
            $report->findings,
            static fn (GenerationFailureFinding $finding): bool => null !== $finding->slotName && in_array($finding->slotName, $knownSlotNames, true),
        );
        $this->logger->log(
            $blamesASlot ? LogLevel::WARNING : LogLevel::ERROR,
            'session.crash.failed',
            ['sessionId' => $sessionId, 'from' => $from, 'reason' => $reason],
        );

        return ['found' => true];
    }

    /**
     * The apworld each game of the session serves now, at the crash (story 38.4 review): the apworld
     * health reads it later, and an event slot records no hash of its own.
     *
     * @return array<string, string>
     */
    private function servedApworldHashes(string $sessionId): array
    {
        $gameIds = array_map(static fn (SessionSlot $slot): string => $slot->getGameId(), $this->slots->findBySessionId($sessionId));
        $hashes = [];
        foreach ($this->servedApworlds->servedApworlds() as $served) {
            if (\in_array($served->gameId, $gameIds, true)) {
                $hashes[$served->gameId] = $served->apworldHash;
            }
        }

        return $hashes;
    }

    /**
     * Maps parsed crash findings onto the session's real slots: attributed findings land on
     * their slot in the standard validation-errors channel; anything unattributable keeps the
     * generic "Génération" pseudo-slot entry (story 9.40).
     *
     * @param list<string> $knownSlotNames
     *
     * @return list<array{slotName: string, errors: list<string>}>
     */
    private function crashValidationErrors(array $knownSlotNames, GenerationFailureReport $report): array
    {
        /** @var array<string, list<string>> $bySlot */
        $bySlot = [];
        $generic = [];
        foreach ($report->findings as $finding) {
            if (null !== $finding->slotName && in_array($finding->slotName, $knownSlotNames, true)) {
                $bySlot[$finding->slotName][] = 'La génération a échoué à cause de ce slot : '.$finding->message;
            } else {
                $generic[] = 'La génération a échoué côté serveur : '.$finding->message;
            }
        }

        $errors = [];
        foreach ($bySlot as $slotName => $messages) {
            $errors[] = ['slotName' => $slotName, 'errors' => array_values(array_unique($messages))];
        }

        if ([] !== $generic) {
            $errors[] = ['slotName' => 'Génération', 'errors' => array_values(array_unique($generic))];
        } elseif ([] === $errors) {
            $errors[] = ['slotName' => 'Génération', 'errors' => ['La génération a échoué côté serveur. Vérifie ta configuration (YAML / jeux) puis relance.']];
        }

        return $errors;
    }

    /**
     * The bridge's heartbeat, which also names the slots a game client holds right now: play time is
     * counted from it (story 32.26).
     *
     * @param list<string> $connectedSlotNames
     *
     * @return array{found: bool}
     */
    public function heartbeat(string $sessionId, array $connectedSlotNames = []): array
    {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false];
        }

        if (Session::STATUS_RUNNING !== $session->getStatus()) {
            return ['found' => true];
        }

        $session->updateHeartbeat($this->clock->now());
        $this->slotPresence->record($sessionId, $connectedSlotNames);
        $this->sessions->flush();

        return ['found' => true];
    }

    /** @return array{found: bool, session?: SessionView} */
    public function forceReset(string $sessionId): array
    {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false];
        }

        $previous = $session->getStatus();

        $session->forceReset($this->clock->now());
        $this->sessions->flush();
        $this->publish($session);

        $this->logger->warning('session.force_reset', [
            'sessionId' => $sessionId,
            'previousStatus' => $previous,
        ]);

        $containerStatuses = [Session::STATUS_RUNNING, Session::STATUS_LAUNCHING, Session::STATUS_CRASHED];
        if (in_array($previous, $containerStatuses, true)) {
            $this->runnerGateway->stopSession($sessionId);
        }

        return ['found' => true, 'session' => $session->payload()];
    }

    /** Sets the join password a session runs with, `null` meaning it takes none (story 16.13). */
    public function applyJoinPassword(string $sessionId, ?string $password): void
    {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return;
        }

        $session->applyJoinPassword($password);
        $this->sessions->flush();
    }

    public function storePendingCredentials(
        string $sessionId,
        ?string $adminPassword = null,
        ?string $host = null,
        ?string $password = null,
    ): void {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return;
        }

        $session->storePendingCredentials($adminPassword, $host, $password);
        $this->sessions->flush();
    }

    /**
     * Transitions a session to RUNNING using credentials pre-stored before launch.
     * Called by the orchestrateur webhook on session.ready.
     *
     * If the session was marked CRASHED by the cleanup handler before the webhook
     * arrived (a timing race), step it through LAUNCHING first so the state
     * machine allows the RUNNING transition.
     *
     * @return array<string, mixed>
     */
    public function transitionToRunningFromOrchestrateur(string $sessionId, int $apPort, ?int $bridgePort): array
    {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false];
        }

        // Checked before anything is written: a portless report used to flush the intermediate
        // idle->restarting step, then fail on RUNNING and leave the session stuck (story 17.26).
        if ($apPort <= 0) {
            $this->logger->warning('session.ready.missing_port', ['sessionId' => $sessionId, 'status' => $session->getStatus()]);

            return ['found' => true, 'error' => 'invalid_port', 'errors' => ['Port invalide pour passer la session en running.']];
        }

        $now = $this->clock->now();
        $host = $this->runnerPublicHost;
        $password = $session->getPassword() ?? '';
        $serverPassword = $session->getAdminPassword();

        // session.ready is authoritative: the orchestrateur just reported the container running with a
        // live port. A relaunch acquires a fresh host port, so when a container is restarted while the
        // API still considers the session running, the API must adopt the new endpoint in place - the
        // RUNNING->RUNNING transition is illegal, so without this the webhook would be dropped and the
        // API would keep pointing players at the stale, now-freed port.
        if (Session::STATUS_RUNNING === $session->getStatus()) {
            $session->updateRunningEndpoint($host, $apPort, $bridgePort, $now);

            $personalRun = $this->runs->findBySessionId($sessionId);
            if ($personalRun instanceof Run) {
                $personalRun->markRunning($host, $apPort, $now, $session->getPassword());
            }

            $this->sessions->flush();
            $this->publish($session);

            $this->logger->info('session.endpoint_updated', ['sessionId' => $sessionId, 'port' => $apPort, 'bridgePort' => $bridgePort]);

            return ['found' => true, 'session' => $session->payload()];
        }

        // Otherwise bridge the session into a state that allows the RUNNING transition, so a
        // session.ready always converges however the API drifted out of sync (missed webhook, or the
        // session went idle/stopped/crashed before the relaunch landed). LAUNCHING and RESTARTING
        // already allow ->RUNNING directly.
        $from = $session->getStatus();
        $bridge = match ($from) {
            Session::STATUS_IDLE => Session::STATUS_RESTARTING,
            Session::STATUS_CRASHED, Session::STATUS_STOPPED, Session::STATUS_GENERATED => Session::STATUS_LAUNCHING,
            default => null,
        };
        if (null !== $bridge) {
            try {
                $session->transition($bridge, $now);
                $this->sessions->flush();
            } catch (\LogicException $e) {
                $this->logger->warning('session.transition.rejected', [
                    'sessionId' => $sessionId,
                    'from' => $from,
                    'to' => $bridge,
                ]);

                return ['found' => true, 'errors' => [$e->getMessage()]];
            }
        }

        return $this->transition($sessionId, Session::STATUS_RUNNING, $host, $apPort, $password, null, $bridgePort, null, null, $serverPassword);
    }

    /**
     * Forçage manuel (proprio de la run/entrée weekly, ou admin) de la résolution d'une session
     * bloquée dans un statut transitoire ("en attente"), sans attendre le seuil du watchdog. Seuls les
     * statuts réellement transitoires sont éligibles : `running` (session saine) n'en fait pas partie.
     *
     * @return array{found: bool, error: string|null, action?: string|null, to?: string|null}
     */
    public function forceReconcile(string $sessionId, string $callerId, bool $isAdmin): array
    {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false, 'error' => null];
        }

        if (!$isAdmin) {
            $personalRun = $this->runs->findBySessionId($sessionId);
            // Story 16.27: a co-organiser unblocks the run like its owner.
            $ownsPersonalRun = $personalRun instanceof Run && $personalRun->isAdministeredBy(
                $callerId,
                !$personalRun->isOwnedBy($callerId)
                    && true === $this->runParticipants->findByRunAndUser($personalRun->getId(), $callerId)?->isCoOwner(),
            );
            $weeklyEntry = $this->weeklyEntries->findByExternalSessionId($sessionId);
            $ownsWeeklyEntry = $weeklyEntry instanceof WeeklyEntry && $weeklyEntry->getUserId() === $callerId;

            if (!$ownsPersonalRun && !$ownsWeeklyEntry) {
                return ['found' => true, 'error' => 'forbidden'];
            }
        }

        $forceable = [
            Session::STATUS_VALIDATING,
            Session::STATUS_GENERATING,
            Session::STATUS_LAUNCHING,
            Session::STATUS_RESTARTING,
        ];
        if (!in_array($session->getStatus(), $forceable, true)) {
            return ['found' => true, 'error' => 'not_pending'];
        }

        $this->logger->warning('session.force_reconcile', ['sessionId' => $sessionId, 'from' => $session->getStatus(), 'callerId' => $callerId]);

        $result = $this->reconcilePending($sessionId);

        return ['found' => true, 'error' => null, 'action' => $result['action'] ?? null, 'to' => $result['to'] ?? null];
    }

    /**
     * Garde-fou : réconcilie une session bloquée dans un statut transitoire ("en attente") en forçant
     * une résolution selon son statut courant et l'état réel rapporté par l'orchestrateur :
     *  - restarting → running (resumeRunning) si l'orchestrateur tourne, sinon → idle (markRestartFailed) ;
     *  - generating/launching → l'état atteint (generated/running) si l'orchestrateur a progressé, sinon
     *    → failed (recordCrash, qui réinitialise le run lié en draft et remonte un message) ;
     *  - running → crashed récupéré en idle (relançable) + arrêt du container côté runner-managed ;
     *  - validating → draft (réinitialise le run) avec un message d'erreur.
     * Réutilisé par le watchdog planifié (au-delà du seuil) et par le forçage manuel (à la demande) :
     * chaque résolution passe par les transitions existantes, donc le run lié est avancé et la session
     * republiée sur Mercure.
     *
     * @return array{found: bool, from?: string, action?: string, to?: string|null}
     */
    public function reconcilePending(string $sessionId): array
    {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false];
        }

        $from = $session->getStatus();

        switch ($from) {
            case Session::STATUS_RESTARTING:
                $info = $this->runnerGateway->getSessionInfo($sessionId);
                if (null !== $info && 'running' === $info['status'] && null !== $info['apPort']) {
                    $this->recordRestarted($sessionId, '', $info['apPort'], $info['bridgePort'] ?? 0);

                    return ['found' => true, 'from' => $from, 'action' => 'forced_running', 'to' => Session::STATUS_RUNNING];
                }
                if ($this->isStillStarting($session, $info)) {
                    return ['found' => true, 'from' => $from, 'action' => 'skipped', 'to' => null];
                }
                $this->markRestartFailed($sessionId);

                return ['found' => true, 'from' => $from, 'action' => 'forced_idle', 'to' => Session::STATUS_IDLE];

            case Session::STATUS_GENERATING:
                $info = $this->runnerGateway->getSessionInfo($sessionId);
                if (null !== $info && 'generated' === $info['status']) {
                    $this->transition($sessionId, Session::STATUS_GENERATED);

                    return ['found' => true, 'from' => $from, 'action' => 'reconciled', 'to' => Session::STATUS_GENERATED];
                }
                // Story 17.35: a big multiworld generates for longer than the threshold. While the orchestrateur
                // still reports it generating, its own sweeper watches the container and reports a dead one.
                if (null !== $info && 'generating' === $info['status']) {
                    return ['found' => true, 'from' => $from, 'action' => 'skipped', 'to' => null];
                }
                $this->recordCrash($sessionId, "Génération bloquée : aucun retour de l'orchestrateur.");

                return ['found' => true, 'from' => $from, 'action' => 'forced_failed', 'to' => Session::STATUS_FAILED];

            case Session::STATUS_LAUNCHING:
                $info = $this->runnerGateway->getSessionInfo($sessionId);
                if (null !== $info && 'running' === $info['status'] && null !== $info['apPort']) {
                    $this->transitionToRunningFromOrchestrateur($sessionId, $info['apPort'], $info['bridgePort']);

                    return ['found' => true, 'from' => $from, 'action' => 'reconciled', 'to' => Session::STATUS_RUNNING];
                }
                if ($this->isStillStarting($session, $info)) {
                    return ['found' => true, 'from' => $from, 'action' => 'skipped', 'to' => null];
                }
                $this->recordCrash($sessionId, "Lancement bloqué : aucun retour de l'orchestrateur.");

                return ['found' => true, 'from' => $from, 'action' => 'forced_failed', 'to' => Session::STATUS_FAILED];

            case Session::STATUS_RUNNING:
                $to = $this->recoverStaleRunningToIdle($session);
                if (null !== $session->getRunnerId()) {
                    $this->runnerGateway->stopSession($sessionId);
                }

                return ['found' => true, 'from' => $from, 'action' => 'crash_recovered', 'to' => $to];

            case Session::STATUS_VALIDATING:
                $this->transition(
                    $sessionId,
                    Session::STATUS_DRAFT,
                    validationErrors: [['slotName' => 'Validation', 'errors' => ['Validation bloquée côté serveur : relance la partie.']]],
                );

                return ['found' => true, 'from' => $from, 'action' => 'forced_draft', 'to' => Session::STATUS_DRAFT];

            default:
                return ['found' => true, 'from' => $from, 'action' => 'skipped', 'to' => null];
        }
    }

    /**
     * Story 33.38: the orchestrateur reports "launching" then "starting" for the few seconds a normal start takes.
     * A forced resolution in that window used to fail a session that was about to run; until the session passes
     * its own threshold, nothing is forced. Past it, the watchdog still treats a start that never ends as stuck.
     *
     * @param array{status: string, bridgePort: int|null, apPort: int|null}|null $info
     */
    private function isStillStarting(Session $session, ?array $info): bool
    {
        return null !== $info
            && in_array($info['status'], ['launching', 'starting'], true)
            && !$session->isStale($this->clock->now());
    }

    /**
     * Recover a stale RUNNING session to a resumable resting state for *every* session type (personal,
     * weekly, event): crash → idle so the owner can relaunch from the retained save; a missing save just
     * restarts from the seed. The linked personal run (if any) is moved off "active". Falls back to a
     * forced reset (→ stopped) only if the crash→idle transition is somehow illegal.
     */
    private function recoverStaleRunningToIdle(Session $session): string
    {
        $now = $this->clock->now();

        try {
            $session->transition(Session::STATUS_CRASHED, $now);
            $session->markIdle($session->getLastSaveKey(), true, $now);
            $to = Session::STATUS_IDLE;
        } catch (\LogicException) {
            $session->forceReset($now);
            $to = Session::STATUS_STOPPED;
        }

        $personalRun = $this->runs->findBySessionId($session->getId());
        if ($personalRun instanceof Run) {
            try {
                $personalRun->markStopped($now);
            } catch (\Throwable $e) {
                $this->logger->error('session.reconcile.run_mark_stopped_failed', [
                    'sessionId' => $session->getId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->sessions->flush();
        $this->publish($session);

        return $to;
    }

    /** Story 43.11b: the first launch of a session, told to the friends who starred its players. Best-effort. */
    private function dispatchFriendActivity(Session $session): void
    {
        try {
            $this->messageBus->dispatch(FriendActivityJob::sessionStarted($session->getId()));
        } catch (\Throwable $e) {
            $this->logger->warning('friend_activity.dispatch_failed', ['sessionId' => $session->getId(), 'error' => $e->getMessage()]);
        }
    }

    private function dispatchRunningNotifications(Session $session): void
    {
        $slotsList = $this->slots->findBySessionId($session->getId());

        if ([] === $slotsList) {
            return;
        }

        /** @var array<string, list<string>> $slotNamesByRegistrationId */
        $slotNamesByRegistrationId = [];
        foreach ($slotsList as $slot) {
            $slotNamesByRegistrationId[$slot->getRegistrationId()][] = $slot->getSlotName();
        }

        $registrationIds = array_keys($slotNamesByRegistrationId);

        /** @var list<Registration> $regList */
        $regList = $this->registrations->findBy(['id' => $registrationIds]);

        if ([] === $regList) {
            return;
        }

        $userIds = array_values(array_unique(array_map(static fn (Registration $r) => $r->getUserId(), $regList)));

        $usersList = $this->users->findByIds($userIds);

        /** @var array<string, \App\Identity\Domain\Entity\User> $usersById */
        $usersById = [];
        foreach ($usersList as $user) {
            $usersById[$user->getId()] = $user;
        }

        $event = $this->events->findById($session->getEventId());
        $eventTitle = $event instanceof Event ? $event->getTitle() : $session->getEventId();

        foreach ($regList as $registration) {
            $user = $usersById[$registration->getUserId()] ?? null;
            if (null === $user) {
                continue;
            }

            $this->messageBus->dispatch(new SessionRunningMessage(
                sessionId: $session->getId(),
                registrationId: $registration->getId(),
                userId: $user->getId(),
                userEmail: $user->getEmail(),
                userDisplayName: $user->getDisplayName(),
                eventTitle: $eventTitle,
                host: $session->getHost() ?? '',
                port: $session->getPort() ?? 0,
                password: $session->getPassword() ?? '',
                slotNames: $slotNamesByRegistrationId[$registration->getId()] ?? [],
            ));
        }

        $this->logger->info('session.notifications.dispatched', ['sessionId' => $session->getId(), 'count' => count($regList)]);
    }

    /**
     * @param list<array<string, mixed>> $slots
     *
     * @return array{found: bool}
     */
    public function storeArchive(
        string $sessionId,
        ?string $archivedSavePath,
        ?string $archivedSpoilerPath,
        array $slots,
    ): array {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false];
        }

        $session->recordArchive($archivedSavePath, $archivedSpoilerPath);

        $registrationIds = [];
        foreach ($slots as $slotData) {
            $slotName = is_string($slotData['slot_name'] ?? null) ? $slotData['slot_name'] : null;
            if (null === $slotName || '' === $slotName) {
                continue;
            }

            $slot = $this->slots->findBySessionAndSlotName($sessionId, $slotName);

            if (!$slot instanceof SessionSlot) {
                continue;
            }

            $registrationIds[$slot->getRegistrationId()] = true;

            $goalAt = $slotData['goal_reached_at'] ?? null;
            $goalReachedAt = null;
            if (is_string($goalAt)) {
                try {
                    $goalReachedAt = new \DateTimeImmutable($goalAt);
                } catch (\Throwable) {
                    $goalReachedAt = null;
                }
            }

            // The archived run is authoritative - it may also clear a goal instant.
            $slot->syncFromArchive(
                is_int($slotData['checks_done'] ?? null) ? $slotData['checks_done'] : 0,
                is_int($slotData['items_received'] ?? null) ? $slotData['items_received'] : 0,
                $goalReachedAt,
            );
        }

        $this->sessions->flush();

        $this->logger->info('session.archive.stored', ['sessionId' => $sessionId, 'slot_count' => count($slots)]);

        // Post-commit (AC-A4): now that the final goal/check stats are persisted, (re)evaluate the
        // participants' achievements with a notification (story 30.26). Async, off this request path.
        $this->achievementRecomputeTrigger->recomputeForUsers($this->resolveParticipantUserIds(array_keys($registrationIds)));

        // Post-commit (AC-A4): (re)build the public session recap from the live feed (story 9.48).
        $this->messageBus->dispatch(new BuildSessionRecapJob($sessionId));

        return ['found' => true];
    }

    /**
     * Map slot registration ids to player user ids: an event slot points at a registration row
     * (registration.user_id is the player); a personal-run slot stores the user id directly.
     *
     * @param list<string> $registrationIds
     *
     * @return list<string>
     */
    private function resolveParticipantUserIds(array $registrationIds): array
    {
        $userIds = [];
        foreach ($registrationIds as $registrationId) {
            $registration = $this->registrations->findById($registrationId);
            $userIds[$registration instanceof Registration ? $registration->getUserId() : $registrationId] = true;
        }

        return array_keys($userIds);
    }

    /**
     * @return array{found: bool, error: string|null, sessionId: string|null, status: string|null}
     */
    public function initiateRestart(string $sessionId, string $callerId, bool $isAdmin): array
    {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false, 'error' => null, 'sessionId' => null, 'status' => null];
        }

        // A paused run is "idle" from the owner's POV, but the underlying session may be IDLE
        // (auto_shutdown), STOPPED (orchestrateur session.stopped) or CRASHED (the bridge died / the
        // containers were stopped out-of-band) - all are relaunchable from the retained volume/seed.
        if (!in_array($session->getStatus(), [Session::STATUS_IDLE, Session::STATUS_STOPPED, Session::STATUS_CRASHED], true)) {
            return ['found' => true, 'error' => 'invalid_session_status', 'sessionId' => null, 'status' => null];
        }

        // An idle run is always relaunchable without recreating it: the orchestrateur relaunch reloads
        // the latest save from the retained volume if present, otherwise restarts from the generated
        // seed (story 17.10). A missing save just means progress restarts from the beginning.
        $personalRun = $this->runs->findBySessionId($sessionId);

        $resumedByParticipant = false;

        if (!$isAdmin) {
            // A session belongs either to a personal run or to a weekly entry (story 17.13): the owner
            // of either may relaunch it. The weekly session id equals the entry's external session id.
            $ownsPersonalRun = $personalRun instanceof Run && $personalRun->isOwnedBy($callerId);

            // Story 16.14 : tout participant d'une run privée peut la reprendre, sans promotion ni
            // rôle. Sans ce droit, un propriétaire absent bloque la partie de tout le monde.
            //
            // Aucune condition de statut à ajouter ici, contrairement à `Run::isStartAllowedFor()`
            // qui garde le même droit sur `POST /runs/{id}/start` : les deux répondent à la même
            // question - « un participant ne doit jamais *lancer*, seulement *reprendre* » - mais ce
            // chemin-ci a déjà exclu le premier lancement plus haut, en exigeant une session dans un
            // état relançable. Une session existe donc, et la partie a déjà tourné.
            $resumedByParticipant = !$ownsPersonalRun
                && $personalRun instanceof Run
                && $this->runParticipants->findByRunAndUser($personalRun->getId(), $callerId) instanceof RunParticipant;

            $weeklyEntry = $this->weeklyEntries->findByExternalSessionId($sessionId);
            $ownsWeeklyEntry = $weeklyEntry instanceof WeeklyEntry && $weeklyEntry->getUserId() === $callerId;

            if (!$ownsPersonalRun && !$resumedByParticipant && !$ownsWeeklyEntry) {
                return ['found' => true, 'error' => 'forbidden', 'sessionId' => null, 'status' => null];
            }
        }

        $now = $this->clock->now();
        $session->markRestarting($now);

        if ($personalRun instanceof Run) {
            $personalRun->markRestarting($now);
        }

        $this->sessions->flush();
        $this->publish($session);

        $this->messageBus->dispatch(new ResumeRunJob(
            $sessionId,
            $session->getLastSaveKey() ?? '',
            $session->getPassword() ?? '',
            $session->getServerPassword() ?? '',
            $session->getBridgePort() ?? 0,
        ));

        // `byParticipant` (story 16.14) : sans cette trace, un propriétaire retrouve son serveur
        // rallumé sans aucun moyen de savoir par qui.
        $this->logger->info('session.restart.initiated', [
            'sessionId' => $sessionId,
            'callerId' => $callerId,
            'byParticipant' => $resumedByParticipant,
        ]);

        return ['found' => true, 'error' => null, 'sessionId' => $sessionId, 'status' => $session->getStatus()];
    }

    /**
     * @return array{found: bool, status: string|null}
     */
    public function recordRestarted(string $sessionId, string $host, int $port, int $bridgePort): array
    {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false, 'status' => null];
        }

        // Never fall back on the stored endpoint: a relaunch always gets a fresh port from the
        // orchestrateur, and the previous one may already belong to another session (story 17.26).
        $effectiveHost = '' !== trim($host) ? $host : $this->runnerPublicHost;
        $effectiveBridgePort = $bridgePort > 0 ? $bridgePort : null;
        $now = $this->clock->now();

        if (Session::STATUS_RUNNING === $session->getStatus()) {
            if ($port <= 0) {
                return ['found' => true, 'status' => 'already_running'];
            }

            // Same rule as session.ready: a running session adopts the endpoint it is reported on.
            $session->updateRunningEndpoint($effectiveHost, $port, $effectiveBridgePort, $now);
            $this->runs->findBySessionId($sessionId)?->markRunning($effectiveHost, $port, $now, $session->getPassword());
            $this->sessions->flush();
            $this->publish($session);
            $this->logger->info('session.endpoint_updated', ['sessionId' => $sessionId, 'port' => $port, 'bridgePort' => $effectiveBridgePort]);

            return ['found' => true, 'status' => 'already_running'];
        }

        if (Session::STATUS_RESTARTING !== $session->getStatus()) {
            return ['found' => true, 'status' => 'unexpected_status'];
        }

        if ($port <= 0) {
            $this->logger->warning('session.restarted.missing_port', ['sessionId' => $sessionId]);

            return ['found' => true, 'status' => 'invalid_endpoint'];
        }

        $session->resumeRunning($effectiveHost, $port, $effectiveBridgePort, $now);

        $personalRun = $this->runs->findBySessionId($sessionId);
        if ($personalRun instanceof Run) {
            $personalRun->markRunning($effectiveHost, $port, $now, $session->getPassword());
        }

        $this->sessions->flush();
        $this->publish($session);

        $this->logger->info('session.restarted', ['sessionId' => $sessionId, 'host' => $effectiveHost, 'port' => $port]);

        return ['found' => true, 'status' => 'running'];
    }

    /**
     * @return array{found: bool, error: string|null, status: string|null}
     */
    public function markRestartFailed(string $sessionId): array
    {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false, 'error' => null, 'status' => null];
        }

        if (Session::STATUS_IDLE === $session->getStatus()) {
            return ['found' => true, 'error' => null, 'status' => 'already_idle'];
        }

        if (Session::STATUS_RESTARTING !== $session->getStatus()) {
            return ['found' => true, 'error' => 'invalid_status', 'status' => null];
        }

        $now = $this->clock->now();

        try {
            $session->markRestartFailed($now);
        } catch (\LogicException $e) {
            return ['found' => true, 'error' => $e->getMessage(), 'status' => null];
        }

        $personalRun = $this->runs->findBySessionId($sessionId);
        if ($personalRun instanceof Run) {
            $personalRun->markStopped($now);
        }

        $this->sessions->flush();
        $this->publish($session);
        $this->messageBus->dispatch(new SessionRestartFailedMessage($sessionId));

        $this->logger->warning('session.restart_failed', ['sessionId' => $sessionId]);

        return ['found' => true, 'error' => null, 'status' => 'idle'];
    }

    /**
     * @return array{found: bool, status: string|null}
     */
    public function recordPaused(string $sessionId, ?string $saveKey, bool $failedSave): array
    {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false, 'status' => null];
        }

        if (Session::STATUS_IDLE === $session->getStatus()) {
            return ['found' => true, 'status' => 'already_idle'];
        }

        if (Session::STATUS_RUNNING !== $session->getStatus()) {
            return ['found' => true, 'status' => 'unexpected_status'];
        }

        $now = $this->clock->now();
        $session->markIdle($saveKey, $failedSave, $now);

        $personalRun = $this->runs->findBySessionId($sessionId);
        if ($personalRun instanceof Run) {
            $personalRun->markStopped($now);
        }

        $this->sessions->flush();
        $this->publish($session);

        $this->logger->info('session.paused', [
            'sessionId' => $sessionId,
            'saveKey' => $saveKey,
            'failedSave' => $failedSave,
        ]);

        if ($failedSave) {
            $this->messageBus->dispatch(new SessionPausedWithoutSaveMessage($sessionId));
        }

        return ['found' => true, 'status' => 'paused'];
    }

    /** @return array{found: bool} */
    public function recordActivity(string $sessionId, \DateTimeImmutable $occurredAt): array
    {
        $session = $this->sessions->findById($sessionId);
        if (!$session instanceof Session) {
            return ['found' => false];
        }

        $session->recordActivity($occurredAt);
        $this->sessions->flush();

        return ['found' => true];
    }

    /**
     * The `/sessions/{id}` topic is public: anyone holding a session id may read it. It only says that the session
     * changed (its id and status); each page then reads the session from its own authenticated endpoint (admin, or
     * the registrant's connection). The full payload carries the admin and server passwords and the logs.
     */
    private function publish(Session $session): void
    {
        $update = new Update(
            sprintf('/sessions/%s', $session->getId()),
            json_encode(['id' => $session->getId(), 'status' => $session->getStatus()], JSON_THROW_ON_ERROR),
        );
        try {
            $this->mercureHub->publish($update);
        } catch (\Throwable $e) {
            $this->logger->warning('session.mercure.publish_failed', [
                'sessionId' => $session->getId(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function generateId(): string
    {
        return bin2hex(random_bytes(16));
    }
}
