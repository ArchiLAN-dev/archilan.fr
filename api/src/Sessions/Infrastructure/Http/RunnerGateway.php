<?php

declare(strict_types=1);

namespace App\Sessions\Infrastructure\Http;

use App\Sessions\Application\Exception\RequiredGenerationFileExpiredException;
use App\Sessions\Application\Exception\RequiredGenerationFileRefusedException;
use App\Sessions\Application\Port\RunnerGatewayInterface;
use Archilan\OrchestratorClient\Apworlds\Response\ApworldPreflight;
use Archilan\OrchestratorClient\Apworlds\Response\ChoiceTemplateOption;
use Archilan\OrchestratorClient\Apworlds\Response\DictSubOption;
use Archilan\OrchestratorClient\Apworlds\Response\DictTemplateOption;
use Archilan\OrchestratorClient\Apworlds\Response\RangeTemplateOption;
use Archilan\OrchestratorClient\Apworlds\Response\TemplateOption;
use Archilan\OrchestratorClient\Apworlds\Response\TextTemplateOption;
use Archilan\OrchestratorClient\Apworlds\Response\ToggleTemplateOption;
use Archilan\OrchestratorClient\Apworlds\Response\WeightsTemplateOption;
use Archilan\OrchestratorClient\Exception\ConflictException;
use Archilan\OrchestratorClient\Exception\RequiredFileExpiredException;
use Archilan\OrchestratorClient\OrchestratorClient;
use Archilan\OrchestratorClient\RequiredFiles\Response\DeclaredFile;
use Archilan\OrchestratorClient\Sessions\Request\ConfigureRequest;
use Archilan\OrchestratorClient\Sessions\Request\ConfigureSlot;
use Archilan\OrchestratorClient\Sessions\Request\PreflightRequest;
use Archilan\OrchestratorClient\Sessions\Request\PreflightSlot;
use Archilan\OrchestratorClient\Sessions\Response\PreflightSlotResult;
use Psr\Log\LoggerInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final readonly class RunnerGateway implements RunnerGatewayInterface
{
    /** The orchestrateur's 409 code when a relaunch of the session is already running (story 33.35). */
    private const string RELAUNCH_ALREADY_IN_PROGRESS = 'already_in_progress';

    private OrchestratorClient $readClient;

    /**
     * @param OrchestratorClient|null $readClient story 33.35: a client with a short timeout, for the best-effort reads
     *                                            a page waits on and that already have a fallback (preflight verdicts,
     *                                            runtime). A slow orchestrateur then costs a few seconds instead of
     *                                            PHP's 30 s limit and a 500. Defaults to the main client.
     */
    public function __construct(
        private OrchestratorClient $client,
        private LoggerInterface $logger,
        ?OrchestratorClient $readClient = null,
    ) {
        $this->readClient = $readClient ?? $client;
    }

    public function preflight(string $sessionId, array $slots): array
    {
        try {
            $preflightSlots = [];
            foreach ($slots as $slot) {
                $preflightSlots[] = new PreflightSlot(
                    slotId: is_string($slot['slotId'] ?? null) ? $slot['slotId'] : '',
                    playerName: is_string($slot['playerName'] ?? null) ? $slot['playerName'] : '',
                    archipelagoGameName: is_string($slot['archipelagoGameName'] ?? null) ? $slot['archipelagoGameName'] : '',
                );
            }

            $result = $this->client->sessions()->preflight($sessionId, new PreflightRequest($preflightSlots));

            return [
                'valid' => $result->valid,
                'slots' => array_map(static fn (PreflightSlotResult $s) => [
                    'slotId' => $s->slotId,
                    'proposedName' => $s->proposedName,
                    'errors' => $s->errors,
                ], $result->slots),
            ];
        } catch (\Throwable $e) {
            $this->logger->error('runner.preflight_failed', ['sessionId' => $sessionId, 'error' => $e->getMessage()]);

            return ['error' => 'runner_unavailable'];
        }
    }

    public function uploadApworld(string $fileContents, string $filename, bool $withPartner = false): array
    {
        try {
            $result = $this->client->apworlds()->upload($fileContents, $filename, $withPartner);

            // Resolve archipelagoGameName: upload response only returns hash + options,
            // so we fetch the apworld list and match by hash. Non-fatal if list() fails.
            $archipelagoGameName = '';
            try {
                foreach ($this->client->apworlds()->list() as $entry) {
                    if ($entry->hash === $result->hash) {
                        $archipelagoGameName = $entry->game;
                        break;
                    }
                }
            } catch (\Throwable $e) {
                $this->logger->warning('runner.apworld_list_failed', ['hash' => $result->hash, 'error' => $e->getMessage()]);
            }

            // Fetch the default YAML template; non-fatal if it fails
            $defaultYaml = '';
            try {
                $defaultYaml = $this->client->apworlds()->getYamlTemplate($result->hash);
            } catch (\Throwable $e) {
                $this->logger->warning('runner.apworld_yaml_fetch_failed', ['hash' => $result->hash, 'error' => $e->getMessage()]);
            }

            return [
                'storageKey' => $result->hash.'.apworld',
                'hash' => $result->hash,
                'archipelagoGameName' => $archipelagoGameName,
                'defaultYaml' => $defaultYaml,
                'optionTypes' => $this->fetchOptionTypes($result->hash),
                'locationNames' => $this->fetchLocationNames($result->hash) ?? [],
            ];
        } catch (\Throwable $e) {
            $this->logger->error('runner.apworld_upload_failed', ['filename' => $filename, 'error' => $e->getMessage()]);

            return $this->classifyUploadError($e->getMessage());
        }
    }

    public function fetchOptionTypes(string $hash): array
    {
        $types = [];
        try {
            foreach ($this->client->apworlds()->getOptions($hash) as $option) {
                $types[$option->key] = self::describeOption($option);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('runner.apworld_options_fetch_failed', ['hash' => $hash, 'error' => $e->getMessage()]);
        }

        return $types;
    }

    /**
     * Story 9.33: what the apworld actually says an option is.
     *
     * Only range bounds used to survive this method, so the editor had to guess every other option
     * from the *shape of its value* - keys `true`/`false` mean toggle, numeric keys mean range, and
     * everything else falls to choice. That heuristic is what mis-read Pokemon Platinum's literal
     * `game_options` dict and coerced a player name to an int, crashing generation (story 4.17).
     *
     * The orchestrator already merges introspected types into this response; nothing upstream had to
     * change, the type simply stopped being dropped here.
     *
     * @return array{type: string, min?: int, max?: int, default?: int|string|bool|null, values?: list<string>, keys?: array<string, array{values: list<string>}>}
     */
    private static function describeOption(TemplateOption $option): array
    {
        if ($option instanceof RangeTemplateOption) {
            return [
                'type' => 'range',
                // Kept at the top level and unrenamed: the range-bounds consumers of stories 9.25
                // and 4.16 read them exactly here.
                'min' => $option->rangeMin,
                'max' => $option->rangeMax,
                'default' => $option->default,
            ];
        }

        if ($option instanceof ChoiceTemplateOption) {
            return ['type' => 'choice', 'default' => $option->default, 'values' => array_values(array_filter($option->validValues, is_string(...)))];
        }

        if ($option instanceof ToggleTemplateOption) {
            return ['type' => 'toggle', 'default' => $option->default];
        }

        if ($option instanceof DictTemplateOption) {
            // A mapping of setting names to literal values, not a weighted distribution. Telling the
            // editor which it is stops it from running a player name through a weight coercion
            // (story 4.17, whose guard stays as the fallback for apworlds not re-introspected).
            //
            // Mind the two fields: `values` carries the sub-setting NAMES (`validKeys`), `keys`
            // carries the values each of them accepts (story 9.51). They look alike on the wire and
            // mean opposite things - swapping them puts key names in the player's dropdown.
            $spec = ['type' => 'dict', 'values' => array_values($option->validKeys)];
            if ([] !== $option->keys) {
                $spec['keys'] = array_map(
                    static fn (DictSubOption $sub): array => ['values' => $sub->values],
                    $option->keys,
                );
            }

            return $spec;
        }

        if ($option instanceof WeightsTemplateOption) {
            return ['type' => 'weights', 'values' => array_values(array_filter($option->validValues, is_string(...)))];
        }

        if ($option instanceof TextTemplateOption) {
            return ['type' => 'text', 'default' => $option->default];
        }

        // A type the vendored client does not model yet degrades to "unknown" rather than to a wrong
        // answer: the editor then falls back to its value-shape heuristic, which is what it did for
        // every option before this story.
        return ['type' => 'unknown'];
    }

    public function reintrospectApworld(string $hash): bool
    {
        try {
            $this->client->apworlds()->reintrospect($hash);

            return true;
        } catch (\Throwable $e) {
            // Warning, not error: one world that cannot be introspected must not abort a catalogue
            // sweep, and the previous introspection is still there.
            $this->logger->warning('runner.apworld_reintrospect_failed', ['hash' => $hash, 'error' => $e->getMessage()]);

            return false;
        }
    }

    public function fetchLocationNames(string $hash): ?array
    {
        try {
            return $this->client->apworlds()->getLocations($hash);
        } catch (\Throwable $e) {
            $this->logger->warning('runner.apworld_locations_fetch_failed', ['hash' => $hash, 'error' => $e->getMessage()]);

            return null;
        }
    }

    public function fetchItems(string $hash): array
    {
        try {
            $items = $this->client->apworlds()->getItems($hash);

            return ['items' => $items->items, 'groups' => $items->groups];
        } catch (\Throwable $e) {
            // An orchestrator older than story 9.58 answers 404: the editors simply get no item hints.
            $this->logger->info('runner.apworld_items_fetch_failed', ['hash' => $hash, 'error' => $e->getMessage()]);

            return ['items' => [], 'groups' => []];
        }
    }

    /**
     * @return array{error: string, detail?: string}
     */
    private function classifyUploadError(string $message): array
    {
        if (!str_contains($message, 'generate_template exited 1:')) {
            return ['error' => 'runner_unavailable'];
        }

        if (str_contains($message, 'File is not a zip file')) {
            return ['error' => 'invalid_file'];
        }

        if (str_contains($message, 'No game registered from the apworld')) {
            return ['error' => 'template_failed', 'detail' => 'Cet apworld ne contient pas de jeu Archipelago (apworld client-only ou tracker sans composant serveur).'];
        }

        $detail = null;
        $lines = preg_split('/\r?\n/', $message) ?: [];

        // Prefer the exception message from our own warning line:
        // "Warning: failed to load <file> (<pkg>): <ExceptionType: message>"
        foreach ($lines as $line) {
            if (1 === preg_match('/^Warning: failed to load .+\((.+)\): (.+)$/', trim($line), $m)) {
                $detail = $m[2];
                break;
            }
        }

        // Fallback: last line that looks like a Python exception (ExceptionType: message)
        if (null === $detail) {
            foreach (array_reverse($lines) as $line) {
                $line = trim($line);
                if (1 === preg_match('/^[A-Z][A-Za-z]+Error: .+/', $line) || 1 === preg_match('/^[A-Z][A-Za-z]+Exception: .+/', $line)) {
                    $detail = $line;
                    break;
                }
            }
        }

        return null !== $detail
            ? ['error' => 'template_failed', 'detail' => $detail]
            : ['error' => 'template_failed'];
    }

    public function fetchApworldPreflights(bool $forPage = false): array
    {
        try {
            $verdicts = [];
            foreach (($forPage ? $this->readClient : $this->client)->apworlds()->list() as $entry) {
                // Apworlds uploaded before the preflight existed have no verdict: surface
                // them with an empty status so the backfill can find them (never blocking).
                $verdicts[$entry->hash] = null !== $entry->preflight
                    ? $this->preflightPayload($entry->preflight)
                    : ['status' => '', 'error' => '', 'checkedAt' => '', 'overridden' => false, 'blocks' => false, 'warning' => ''];
            }

            return $verdicts;
        } catch (\Throwable $e) {
            $this->logger->warning('runner.apworld_preflights_fetch_failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    public function fetchDeclaredFiles(string $hash): array
    {
        try {
            return array_map(self::declaredFile(...), $this->client->apworlds()->getDeclaredFiles($hash));
        } catch (\Throwable $e) {
            $this->logger->warning('runner.declared_files_fetch_failed', ['hash' => $hash, 'error' => $e->getMessage()]);

            return [];
        }
    }

    public function fetchOfficialDeclaredFiles(): ?array
    {
        try {
            $official = $this->client->runtime()->getDeclaredFiles();
        } catch (\Throwable $e) {
            $this->logger->warning('runner.official_declared_files_fetch_failed', ['error' => $e->getMessage()]);

            return null;
        }

        $games = [];
        foreach ($official->games as $game => $files) {
            $games[$game] = array_map(self::declaredFile(...), $files);
        }

        return $games;
    }

    /** @return array{setting: string, file: string, extension: string, description: ?string, md5s: list<string>} */
    private static function declaredFile(DeclaredFile $file): array
    {
        return [
            'setting' => $file->setting,
            'file' => $file->file,
            'extension' => $file->extension,
            'description' => $file->description,
            'md5s' => $file->md5s,
        ];
    }

    public function fetchRuntime(bool $forPage = false): ?array
    {
        try {
            $runtime = ($forPage ? $this->readClient : $this->client)->runtime()->get();

            return ['apImage' => $runtime->apImage, 'apImageId' => $runtime->apImageId];
        } catch (\Throwable $e) {
            $this->logger->warning('runner.runtime_fetch_failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public function runApworldPreflight(string $hash, array $requiredFileIds = [], bool $withPartner = false): bool
    {
        try {
            $this->client->apworlds()->runPreflight($hash, $requiredFileIds, $withPartner);

            return true;
        } catch (\Throwable $e) {
            $this->logger->warning('runner.apworld_preflight_rerun_failed', ['hash' => $hash, 'error' => $e->getMessage()]);

            return false;
        }
    }

    public function overrideApworldPreflight(string $hash, bool $overridden): ?array
    {
        try {
            return $this->preflightPayload($this->client->apworlds()->overridePreflight($hash, $overridden));
        } catch (\Throwable $e) {
            $this->logger->warning('runner.apworld_preflight_override_failed', ['hash' => $hash, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @return array{status: string, error: string, checkedAt: string, overridden: bool, blocks: bool, image: string|null, imageId: string|null, warning: string, withRequiredFiles: bool, withPartner: bool}
     */
    private function preflightPayload(ApworldPreflight $preflight): array
    {
        return [
            'status' => $preflight->status,
            'error' => $preflight->error,
            'checkedAt' => $preflight->checkedAt,
            'overridden' => $preflight->overridden,
            'blocks' => $preflight->blocksUsage(),
            // Story 38.8: the Archipelago image the verdict was produced with, null before that story.
            'image' => $preflight->image,
            'imageId' => $preflight->imageId,
            // Story 38.12: what the generator reported on a pass (accessibility not met, as the Launcher
            // allows); empty otherwise.
            'warning' => $preflight->warning,
            // Story 44.6: the test was given the file its world reads, which only an admin can provide.
            'withRequiredFiles' => $preflight->withRequiredFiles,
            // Story 38.30: the test had a partner player, for a meta-game that cannot generate solo.
            'withPartner' => $preflight->withPartner,
            // Story 38.33: a pending test that left the queue and is generating, since then; null while it waits.
            'startedAt' => $preflight->startedAt,
        ];
    }

    public function setApworldTemplate(string $hash, string $template): bool
    {
        try {
            $this->client->apworlds()->setYamlTemplate($hash, $template);

            return true;
        } catch (\Throwable $e) {
            $this->logger->warning('runner.apworld_template_write_failed', ['hash' => $hash, 'error' => $e->getMessage()]);

            return false;
        }
    }

    public function regenerateApworldTemplate(string $hash): array
    {
        try {
            return ['template' => $this->client->apworlds()->regenerateYamlTemplate($hash)];
        } catch (\Throwable $e) {
            $this->logger->warning('runner.apworld_template_regenerate_failed', ['hash' => $hash, 'error' => $e->getMessage()]);

            return ['error' => $e->getMessage()];
        }
    }

    public function startSlotPreflight(string $playerYaml, ?string $apworldHash, array $requiredFileIds = []): ?string
    {
        try {
            return $this->client->preflight()->start($playerYaml, $apworldHash, $requiredFileIds)->id;
        } catch (\Throwable $e) {
            $this->logger->warning('runner.slot_preflight_start_failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public function getSlotPreflight(string $jobId): ?array
    {
        try {
            $job = $this->client->preflight()->get($jobId);

            $measures = [];
            foreach ($job->measures as $measure) {
                $measures[] = [
                    'name' => $measure->name,
                    'game' => $measure->game,
                    'locations' => $measure->locations,
                    'ownProgression' => $measure->ownProgression,
                    'hostedProgression' => $measure->hostedProgression,
                ];
            }

            return ['status' => $job->status, 'error' => $job->error, 'measures' => $measures];
        } catch (\Throwable $e) {
            $this->logger->warning('runner.slot_preflight_poll_failed', ['jobId' => $jobId, 'error' => $e->getMessage()]);

            return null;
        }
    }

    public function configureSession(string $sessionId, array $slots): array
    {
        try {
            $configureSlots = [];
            foreach ($slots as $slot) {
                $configureSlots[] = ConfigureSlot::fromRawYaml($slot['apworldHash'], $this->buildPlayerYaml($slot['slotName'], $slot['playerYaml']));
            }

            $result = $this->client->sessions()->configure($sessionId, new ConfigureRequest($configureSlots));

            $errors = [];
            foreach ($result->slots as $slotResult) {
                if ([] !== $slotResult->errors) {
                    $errors[] = ['playerName' => $slotResult->playerName, 'errors' => array_values($slotResult->errors)];
                }
            }

            return ['valid' => $result->valid, 'errors' => $errors];
        } catch (\Throwable $e) {
            $this->logger->error('runner.configure_failed', ['sessionId' => $sessionId, 'error' => $e->getMessage()]);

            return ['valid' => false, 'errors' => [['playerName' => '', 'errors' => ['Orchestrateur indisponible: '.$e->getMessage()]]]];
        }
    }

    /**
     * @param array<string, mixed> $generationOptions
     * @param list<string>         $requiredFileIds
     */
    public function generateSession(string $sessionId, string $adminPassword, ?string $seed = null, array $generationOptions = [], array $requiredFileIds = []): void
    {
        try {
            $this->client->sessions()->generate($sessionId, $adminPassword, $seed, $generationOptions, $requiredFileIds);
        } catch (RequiredFileExpiredException $e) {
            throw new RequiredGenerationFileExpiredException($e);
        }
    }

    public function stageRequiredFile(string $setting, string $path, string $filename): string
    {
        try {
            return $this->client->requiredFiles()->stage($setting, $path, $filename)->stagedFileId;
        } catch (\Throwable $e) {
            // The setting and the name only: never the content of a file we must not keep.
            $this->logger->error('runner.required_file.stage_failed', ['setting' => $setting, 'filename' => $filename, 'error' => $e->getMessage()]);

            throw new RequiredGenerationFileRefusedException($e->getMessage(), 0, $e);
        }
    }

    public function releaseRequiredFile(string $stagedFileId): void
    {
        try {
            $this->client->requiredFiles()->release($stagedFileId);
        } catch (\Throwable $e) {
            $this->logger->warning('runner.required_file.release_failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @param array<string, scalar> $serverOptions
     */
    public function launchSession(string $sessionId, string $adminPassword, ?string $serverPassword, array $serverOptions = []): void
    {
        $this->client->sessions()->launch($sessionId, $adminPassword, $serverPassword, $serverOptions);
    }

    public function stopSession(string $sessionId): void
    {
        try {
            $this->client->sessions()->stop($sessionId);
        } catch (\Throwable $e) {
            $this->logger->warning('runner.stop_failed', ['sessionId' => $sessionId, 'error' => $e->getMessage()]);
        }
    }

    public function restartSession(string $sessionId): void
    {
        $this->client->sessions()->restart($sessionId);
    }

    public function relaunchFromSave(string $sessionId): bool
    {
        try {
            $this->client->sessions()->relaunchFromSave($sessionId);
        } catch (ConflictException $e) {
            if (self::RELAUNCH_ALREADY_IN_PROGRESS === $e->errorCode) {
                return false;
            }

            throw $e;
        }

        return true;
    }

    public function getSessionInfo(string $sessionId): ?array
    {
        try {
            $response = $this->client->sessions()->get($sessionId);

            return ['status' => $response->status, 'bridgePort' => $response->bridgePort, 'apPort' => $response->apPort];
        } catch (\Archilan\OrchestratorClient\Exception\SessionNotFoundException) {
            return null;
        } catch (\Throwable $e) {
            $this->logger->warning('runner.get_session_info_failed', ['sessionId' => $sessionId, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * The player YAML the generator receives: the player's own text, with only its `name:` line forced to the slot name.
     *
     * It used to be parsed into PHP arrays and dumped again, and every shape PHP cannot hold broke a game: an empty list
     * became `{}` (Starcraft 2), `352e9` became a float (Beat Saber), a weight keyed `0` became a sequence (Silksong,
     * #1226), and a quoted numeric key `'1': 0` became an int that Archipelago rejects as an unknown option key (NSMBW
     * `starcoin_requirement_world_unlock`). The slot preflight already sent the raw text, so a file could pass alone
     * and fail in the group. Now both read the same file.
     */
    private function buildPlayerYaml(string $slotName, string $rawYaml): string
    {
        if (str_starts_with($rawYaml, "\u{FEFF}")) {
            $rawYaml = substr($rawYaml, 3);
        }

        // A player YAML with no resolvable game can never generate; fail loudly at configure
        // time (the caller marks the session failed) instead of staging a broken file.
        if ('' === $this->resolveGame($slotName, $rawYaml)) {
            throw new \RuntimeException(sprintf('Player YAML for slot "%s" has no resolvable game.', $slotName));
        }

        // Archipelago reads every document of a file as one more player: a slot is one player (story 9.61 review).
        if (self::documentCount($rawYaml) > 1) {
            throw new \RuntimeException(sprintf('Player YAML for slot "%s" holds several documents; a slot is one player.', $slotName));
        }

        $nameLine = "name: '".str_replace("'", "''", $slotName)."'";
        $eol = str_contains($rawYaml, "\r\n") ? "\r\n" : "\n";

        // The top-level key however it is written (`name:`, `name :`, `'name':`, `"name":`), with the indented lines of
        // a value that spans several (`name: |`, a weighted mapping): a second key would let PyYAML keep the player's.
        $count = 0;
        $named = preg_replace_callback(
            '/^(?:name|\'name\'|"name")[ \t]*:[^\r\n]*(?:\r?\n[ \t]+[^\r\n]*)*/m',
            static fn (): string => $nameLine,
            $rawYaml,
            1,
            $count,
        );
        if (null !== $named && 1 === $count) {
            return $named;
        }

        // No top-level `name:` line: add one, after the document marker if there is one (comments and directives may
        // come before it; a line put above them would start a document of its own).
        if (1 === preg_match('/\A(?:[ \t]*(?:[#%][^\r\n]*)?\r?\n)*---[^\r\n]*\r?\n/', $rawYaml, $marker)) {
            return $marker[0].$nameLine.$eol.substr($rawYaml, strlen($marker[0]));
        }

        return $nameLine.$eol.$rawYaml;
    }

    /** The documents of a YAML stream holding anything but comments: `---` starts one, `...` ends one. */
    private static function documentCount(string $rawYaml): int
    {
        $documents = 0;
        $hasContent = false;
        foreach (preg_split('/\r?\n/', $rawYaml) ?: [] as $line) {
            if (1 === preg_match('/^(?:---|\.\.\.)(?:[ \t]|$)/', $line)) {
                if ($hasContent) {
                    ++$documents;
                }
                // Content may follow the marker on its line (`--- !tag`, `--- {a: 1}`).
                $hasContent = str_starts_with($line, '---') && 1 === preg_match('/^---[ \t]+[^ \t#]/', $line);
                continue;
            }
            if (!$hasContent && 1 === preg_match('/^[ \t]*[^ \t#%]/', $line)) {
                $hasContent = true;
            }
        }

        return $documents + ($hasContent ? 1 : 0);
    }

    /**
     * The `game:` of a player YAML, '' when there is none. Only read, never re-dumped: Symfony is stricter than PyYAML
     * on a few files (a float weight key `0.5: 50`), so a parse failure falls back to the top-level line.
     */
    private function resolveGame(string $slotName, string $rawYaml): string
    {
        try {
            $parsed = Yaml::parse($rawYaml);

            return is_array($parsed) && is_string($parsed['game'] ?? null) ? trim($parsed['game']) : '';
        } catch (ParseException $e) {
            $this->logger->warning('runner.player_yaml_parse_failed', [
                'slotName' => $slotName,
                'error' => $e->getMessage(),
            ]);
        }

        if (1 !== preg_match('/^game:[ \t]*([^\r\n#]*)/m', $rawYaml, $match)) {
            return '';
        }

        return trim($match[1], " \t'\"");
    }
}
