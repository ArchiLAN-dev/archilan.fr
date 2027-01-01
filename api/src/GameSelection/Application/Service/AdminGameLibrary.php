<?php

declare(strict_types=1);

namespace App\GameSelection\Application\Service;

use App\CatalogSync\Application\Exception\ApworldTooLargeException;
use App\CatalogSync\Application\Service\ApworldVersionChecker;
use App\GameSelection\Application\Command\SubmitApworldCandidate;
use App\GameSelection\Application\Port\GameUsageCounterInterface;
use App\GameSelection\Application\Query\AdminGameListQueryInterface;
use App\GameSelection\Application\Support\ApworldIntrospectionNormalizer;
use App\GameSelection\Application\Support\ApworldTestState;
use App\GameSelection\Application\Support\GamePlatformResolver;
use App\GameSelection\Application\Support\GameTutorialSeeder;
use App\GameSelection\Application\Support\InstallStepsNormalizer;
use App\GameSelection\Application\Support\InstallStepsReader;
use App\GameSelection\Domain\Entity\Game;
use App\GameSelection\Domain\Entity\GameCatalogSync;
use App\GameSelection\Domain\Enum\ApworldCandidateOrigin;
use App\GameSelection\Domain\Enum\ApworldCandidateStatus;
use App\GameSelection\Domain\Repository\ApworldCandidateRepositoryInterface;
use App\GameSelection\Domain\Repository\GameFollowRepositoryInterface;
use App\GameSelection\Domain\Repository\GameRepositoryInterface;
use App\GameSelection\Domain\Service\ArchipelagoImageFreshness;
use App\GameSelection\Domain\ValueObject\PlatformCategory;
use App\Identity\Application\Support\ValidationErrors;
use App\Sessions\Application\Exception\RequiredGenerationFileRefusedException;
use App\Sessions\Application\Port\RunnerGatewayInterface;
use App\Sessions\Application\Query\SlotForecastQueryInterface;
use App\Sessions\Application\Service\RequiredGenerationFiles;
use App\Sessions\Application\Support\GenerationFailureParser;
use App\Sessions\Application\Support\ProvidedGenerationFile;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final readonly class AdminGameLibrary
{
    /** Review of epic 44: a ROM game's test is run again by the admin, with the file. */
    private const string RERUN_WITH_FILE = 'Template enregistré. Ce jeu lit un fichier à la génération : relance le test avec lui depuis « Tester la génération ».';

    /** Mirrors GAME_DESCRIPTION_MAX in the frontend's content-limits.ts. */
    private const int MAX_DESCRIPTION = 5000;

    public function __construct(
        private GameRepositoryInterface $gameRepository,
        private AdminGameListQueryInterface $adminGameListQuery,
        private LoggerInterface $logger,
        private RunnerGatewayInterface $runnerGateway,
        private ClockInterface $clock,
        private ApworldVersionChecker $apworldVersionChecker,
        private GameUsageCounterInterface $gameUsageCounter,
        private GamePlatformResolver $platformResolver,
        private InstallStepsNormalizer $stepsNormalizer,
        private GameTutorialSeeder $tutorialSeeder,
        private InstallStepsReader $stepsReader,
        private SubmitApworldCandidate $submitCandidate,
        private ApworldCandidateRepositoryInterface $candidates,
        private RequiredGenerationFiles $requiredGenerationFiles,
        private GameFollowRepositoryInterface $follows,
        private SlotForecastQueryInterface $forecasts,
    ) {
    }

    /**
     * Replace a game's install tutorial with the given ordered steps (story 31.1).
     *
     * @param array<mixed> $rawSteps
     *
     * @return array{found: bool, game?: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function saveTutorial(string $gameId, array $rawSteps): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $result = $this->stepsNormalizer->normalize($rawSteps);
        if ([] !== $result['errors']) {
            return ['found' => true, 'errors' => ['steps' => $result['errors']]];
        }

        $game->updateInstallSteps($result['steps']);
        $this->gameRepository->save($game);

        $this->logger->info('game.tutorial_saved', ['gameId' => $gameId, 'stepCount' => count($result['steps'])]);

        return ['found' => true, 'game' => $this->detailPayload($game), 'errors' => []];
    }

    /**
     * Story 56.2: the admin's estimate of the game's pace, in checks per hour; null clears it. The controller bounds
     * the value (1 to Game::MAX_ESTIMATED_CHECKS_PER_HOUR).
     *
     * @return array{found: bool, game?: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function saveEstimatedPace(string $gameId, ?int $checksPerHour): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $game->estimatePace($checksPerHour);
        $this->gameRepository->save($game);

        return ['found' => true, 'game' => $this->detailPayload($game), 'errors' => []];
    }

    /**
     * Save the admin-only free-text notes for a game (story 3.12). Empty/whitespace clears them.
     *
     * @return array{found: bool, game?: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function saveNotes(string $gameId, ?string $notes): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $game->recordAdminNotes($notes);
        $this->gameRepository->save($game);

        $this->logger->info('game.admin_notes_saved', ['gameId' => $gameId, 'hasNotes' => null !== $game->getAdminNotes()]);

        return ['found' => true, 'game' => $this->detailPayload($game), 'errors' => []];
    }

    /**
     * Whether the test generations of this game add a partner player (story 38.30): a meta-game such as Tombola
     * cannot generate solo. The current verdict stays until the admin reruns the test.
     *
     * @return array{found: bool, game?: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function changeTestPartner(string $gameId, bool $withPartner): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $game->changeTestPartner($withPartner);
        $this->gameRepository->save($game);

        $this->logger->info('game.test_partner_changed', ['gameId' => $gameId, 'withPartner' => $withPartner]);

        return ['found' => true, 'game' => $this->detailPayload($game), 'errors' => []];
    }

    /**
     * An admin says a generation does not actually need this file (story 44.3): it stops being mandatory
     * for the launcher. A false positive, e.g. a failure that named the file for another reason.
     *
     * @return array{found: bool, game?: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function clearRequiredAtGeneration(string $gameId, string $setting, string $adminId): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }
        if (!$game->clearRequiredAtGeneration($setting)) {
            return ['found' => true, 'errors' => ['setting' => ['Ce fichier n\'est pas marqué comme nécessaire à la génération.']]];
        }
        $this->gameRepository->save($game);

        $this->logger->info('game.required_file_cleared', ['gameId' => $gameId, 'setting' => $setting, 'adminId' => $adminId]);

        return ['found' => true, 'game' => $this->detailPayload($game), 'errors' => []];
    }

    /**
     * Seed a draft install tutorial from existing data (bundled / apworld / sheet links). Only
     * overwrites an existing tutorial when $force is true.
     *
     * @return array{found: bool, game?: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function seedTutorial(string $gameId, bool $force): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        if ($force || [] === $game->getInstallSteps()) {
            $game->updateInstallSteps($this->tutorialSeeder->buildFor($game));
            $this->gameRepository->save($game);
            $this->logger->info('game.tutorial_seeded', ['gameId' => $gameId]);
        }

        return ['found' => true, 'game' => $this->detailPayload($game), 'errors' => []];
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, perPage: int, totalPages: int}
     */
    public function list(int $page = 1, int $perPage = 50, string $search = '', ?string $availability = null, ?bool $yamlReady = null, ?bool $apworldReady = null, string $sort = 'name', string $dir = 'asc'): array
    {
        $result = $this->adminGameListQuery->find($page, $perPage, $search, $availability, $yamlReady, $apworldReady, $sort, $dir);
        $totalPages = $result['total'] > 0 ? (int) ceil($result['total'] / $perPage) : 1;

        // Story 9.38: join the upload-time preflight verdict by apworld hash. One runner
        // call for the whole page; on runner error the verdicts are simply absent (fail open).
        $items = $result['items'];
        if ([] !== array_filter($items, static fn (array $item): bool => is_string($item['apworldHash'] ?? null))) {
            $verdicts = $this->runnerGateway->fetchApworldPreflights(forPage: true);
            foreach ($items as $i => $item) {
                $hash = $item['apworldHash'] ?? null;
                $verdict = is_string($hash) ? ($verdicts[$hash] ?? null) : null;
                // An empty status means "never checked" - present it as no verdict at all.
                $items[$i]['apworldPreflight'] = (null !== $verdict && '' !== $verdict['status']) ? $verdict : null;
            }
        }

        return [
            'items' => $items,
            'total' => $result['total'],
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detail(string $gameId): ?array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return null;
        }

        return $this->detailPayload($game);
    }

    /** A template is a whole YAML file with comments: 64 KB is generous and still bounded. */
    private const int DEFAULT_YAML_MAX_BYTES = 65536;

    /**
     * Curates what the sub-settings of one dict option accept (story 9.52).
     *
     * Most `OptionDict` classes declare no vocabulary at all - Archipelago does not ask them to -
     * so introspection has nothing to report and the editor can only offer free text fields. This
     * is where a human says what the apworld does not.
     *
     * The curation is stored apart from the introspected table and merged on read, so a later
     * re-introspection refreshes what the apworld says without touching what we decided. Passing
     * null - or an empty map - hands the option back to introspection.
     *
     * @param array<string, array{values: list<string>, closed: bool}>|null $subOptions
     *
     * @return array{found: bool, errors: array<string, list<string>>, game?: array<string, mixed>}
     */
    public function saveDictOptionValues(string $gameId, string $optionKey, ?array $subOptions): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $errors = new ValidationErrors();

        if ('' === trim($optionKey)) {
            $errors->add('option', 'Option manquante.');
        }

        $clean = [];
        foreach ($subOptions ?? [] as $subKey => $spec) {
            if ('' === trim($subKey)) {
                $errors->add('values', 'Un réglage sans nom ne peut pas porter de valeurs.');
                continue;
            }

            $values = [];
            foreach ($spec['values'] as $value) {
                $value = trim($value);
                if ('' !== $value && !in_array($value, $values, true)) {
                    $values[] = $value;
                }
            }

            // One value is not a choice. Storing it would put a dropdown on screen that offers the
            // player nothing to choose, which reads as a bug rather than as a curation.
            if (count($values) < 2) {
                $errors->add('values', sprintf('"%s" : indique au moins deux valeurs distinctes, ou retire le réglage.', $subKey));
                continue;
            }

            $clean[$subKey] = ['values' => $values, 'closed' => $spec['closed']];
        }

        $errs = $errors->toArray();
        if ([] !== $errs) {
            return ['found' => true, 'errors' => $errs];
        }

        $game->overrideDictOptionValues($optionKey, [] === $clean ? null : $clean, $this->clock->now());
        $this->gameRepository->save($game);

        $this->logger->info('game.dict_option_values_saved', [
            'gameId' => $gameId,
            'option' => $optionKey,
            'subOptions' => array_keys($clean),
            'cleared' => [] === $clean,
        ]);

        return ['found' => true, 'errors' => [], 'game' => $this->detailPayload($game)];
    }

    /**
     * Story 56.5: replaces a game's option presets (short, medium, long). Each value is checked against the game's
     * option table: a toggle takes a boolean, a choice one of its values, a range an integer within its bounds. Other
     * options (free text, plando, item links) are not preset. An empty list clears them.
     *
     * @return array{found: bool, errors: array<string, list<string>>, game?: array<string, mixed>}
     */
    public function saveOptionPresets(string $gameId, mixed $raw): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $errors = new ValidationErrors();
        $types = $game->getEffectiveOptionTypes() ?? [];
        $presets = [];
        $names = [];
        if (!is_array($raw) || !array_is_list($raw)) {
            $errors->add('presets', 'Les préréglages sont une liste.');
            $raw = [];
        }
        if (count($raw) > Game::MAX_OPTION_PRESETS) {
            $errors->add('presets', sprintf('Au plus %d préréglages par jeu.', Game::MAX_OPTION_PRESETS));
        }
        foreach ($raw as $entry) {
            $name = is_array($entry) && is_string($entry['name'] ?? null) ? trim($entry['name']) : '';
            if ('' === $name || mb_strlen($name) > 40) {
                $errors->add('name', 'Chaque préréglage a un nom de 1 à 40 caractères.');
                continue;
            }
            if (isset($names[mb_strtolower($name)])) {
                $errors->add('name', sprintf('Le nom "%s" est utilisé deux fois.', $name));
                continue;
            }
            $names[mb_strtolower($name)] = true;

            $values = [];
            foreach (is_array($entry['values'] ?? null) ? $entry['values'] : [] as $key => $value) {
                $key = (string) $key;
                $problem = self::presetValueProblem($types[$key] ?? null, $value);
                if (null !== $problem) {
                    $errors->add('values', sprintf('%s, "%s" : %s', $name, $key, $problem));
                    continue;
                }
                if (is_int($value) || is_string($value) || is_bool($value)) {
                    $values[$key] = $value;
                }
            }
            if ([] === $values) {
                $errors->add('values', sprintf('"%s" ne règle aucune option.', $name));
                continue;
            }
            $presets[] = ['name' => $name, 'values' => $values];
        }

        $errs = $errors->toArray();
        if ([] !== $errs) {
            return ['found' => true, 'errors' => $errs];
        }

        $game->defineOptionPresets($presets, $this->clock->now());
        $this->gameRepository->save($game);
        $this->logger->info('game.option_presets_saved', ['gameId' => $gameId, 'presets' => count($presets)]);

        return ['found' => true, 'errors' => [], 'game' => $this->detailPayload($game)];
    }

    /**
     * Story 56.7: the numeric options that change the size of the world, in the order a search tries them. An empty
     * list clears them.
     *
     * @return array{found: bool, errors: array<string, list<string>>, game?: array<string, mixed>}
     */
    public function saveSizeOptions(string $gameId, mixed $raw): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $errors = new ValidationErrors();
        $types = $game->getEffectiveOptionTypes() ?? [];
        $keys = [];
        if (!is_array($raw) || !array_is_list($raw)) {
            $errors->add('options', 'Les options de taille sont une liste.');
            $raw = [];
        }
        if (count($raw) > Game::MAX_SIZE_OPTIONS) {
            $errors->add('options', sprintf('Au plus %d options de taille par jeu.', Game::MAX_SIZE_OPTIONS));
        }
        foreach ($raw as $key) {
            if (!is_string($key) || in_array($key, $keys, true)) {
                continue;
            }
            $spec = $types[$key] ?? null;
            $type = is_array($spec) && is_string($spec['type'] ?? null) ? $spec['type'] : (isset($spec['min'], $spec['max']) ? 'range' : '');
            if ('range' !== $type || !is_int($spec['min'] ?? null) || !is_int($spec['max'] ?? null)) {
                $errors->add('options', sprintf('"%s" n\'est pas une option numérique de ce jeu.', $key));
                continue;
            }
            $keys[] = $key;
        }

        $errs = $errors->toArray();
        if ([] !== $errs) {
            return ['found' => true, 'errors' => $errs];
        }

        $game->designateSizeOptions($keys, $this->clock->now());
        $this->gameRepository->save($game);
        $this->logger->info('game.size_options_saved', ['gameId' => $gameId, 'options' => $keys]);

        return ['found' => true, 'errors' => [], 'game' => $this->detailPayload($game)];
    }

    /**
     * Why a preset value does not fit its option, or null when it does.
     *
     * @param array<string, mixed>|null $spec
     */
    private static function presetValueProblem(?array $spec, mixed $value): ?string
    {
        if (null === $spec) {
            return 'option inconnue de ce jeu.';
        }
        $type = is_string($spec['type'] ?? null) ? $spec['type'] : (isset($spec['min'], $spec['max']) ? 'range' : '');
        $min = is_int($spec['min'] ?? null) ? $spec['min'] : null;
        $max = is_int($spec['max'] ?? null) ? $spec['max'] : null;

        return match ($type) {
            'toggle' => is_bool($value) ? null : 'oui ou non attendu.',
            'choice' => is_string($value) && is_array($spec['values'] ?? null) && in_array($value, $spec['values'], true) ? null : 'une des valeurs du choix attendue.',
            'range' => is_int($value) && null !== $min && null !== $max && $value >= $min && $value <= $max
                ? null
                : sprintf('un nombre entre %s et %s attendu.', $min ?? '?', $max ?? '?'),
            default => "ce type d'option ne se prérègle pas.",
        };
    }

    /**
     * Set or clear the admin platform override (story 9.47). IGDB lists every platform the
     * game was released on; the Archipelago world often supports only one, and the catalog
     * should advertise the latter. Passing null restores the IGDB-derived list.
     *
     * @param list<string>|null $families
     *
     * @return array{found: bool, errors: array<string, list<string>>, game?: array<string, mixed>}
     */
    public function savePlatformFamilies(string $gameId, ?array $families): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        if (null !== $families) {
            $errors = new ValidationErrors();
            $selectable = PlatformCategory::selectableFamilies();

            if ([] === $families) {
                // An empty selection would drop the game out of every platform filter; clearing
                // the override is the explicit way to say "use IGDB".
                $errors->add('platforms', 'Sélectionne au moins une plateforme, ou reviens aux plateformes IGDB.');
            }

            foreach ($families as $family) {
                if (!in_array($family, $selectable, true)) {
                    $errors->add('platforms', sprintf('Plateforme inconnue : "%s".', $family));
                }
            }

            $errs = $errors->toArray();
            if ([] !== $errs) {
                return ['found' => true, 'errors' => $errs];
            }
        }

        $game->overridePlatformFamilies($families, $this->clock->now());
        $this->gameRepository->save($game);

        $this->logger->info('game.platforms_overridden', [
            'gameId' => $gameId,
            'families' => $families,
            'cleared' => null === $families,
        ]);

        return ['found' => true, 'errors' => [], 'game' => $this->detailPayload($game)];
    }

    /**
     * Replace the default YAML template served to players (story 9.45).
     *
     * The stored copy next to the apworld is updated too, because the upload preflight reads
     * THAT file: without the sync, a template an admin just fixed would keep failing its own
     * check. A runner outage never blocks the player-facing save - it only leaves the verdict
     * stale, which the caller reports.
     *
     * @return array{found: bool, errors: array<string, list<string>>, game?: array<string, mixed>, warning?: string}
     */
    public function saveDefaultYaml(string $gameId, string $defaultYaml): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $errors = $this->validateDefaultYaml($game, $defaultYaml);
        if ([] !== $errors) {
            return ['found' => true, 'errors' => $errors];
        }

        $game->overrideDefaultYaml($defaultYaml, $this->clock->now());
        $this->gameRepository->save($game);

        $warning = null;
        $hash = $game->getApworldHash();
        if (null !== $hash && '' !== $hash) {
            if ($this->runnerGateway->setApworldTemplate($hash, $defaultYaml)) {
                // The verdict must describe the template we now serve, not the previous one - unless the game reads a
                // file at generation: a run without it would only replace the verdict with a missing-file failure.
                if ($game->needsAFileAtGeneration()) {
                    $warning = self::RERUN_WITH_FILE;
                } else {
                    $this->runnerGateway->runApworldPreflight($hash, [], $game->testsWithPartner());
                }
            } else {
                $warning = 'Template enregistré, mais le runner est indisponible : le verdict du test reste celui de la version précédente.';
            }
        }

        $this->logger->info('game.default_yaml_edited', ['gameId' => $gameId, 'bytes' => \strlen($defaultYaml)]);

        $payload = ['found' => true, 'errors' => [], 'game' => $this->detailPayload($game)];

        return null !== $warning ? [...$payload, 'warning' => $warning] : $payload;
    }

    /**
     * Regenerate the template from the stored apworld (story 9.46): undoes an edit, and
     * repairs a game whose template failed at upload. A world that still cannot produce a
     * template leaves the stored value untouched and returns the actionable error.
     *
     * @return array{found: bool, errors: array<string, list<string>>, game?: array<string, mixed>, warning?: string}
     */
    public function regenerateDefaultYaml(string $gameId): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $hash = $game->getApworldHash();
        if (null === $hash || '' === $hash) {
            return ['found' => true, 'errors' => ['apworld' => ['Ce jeu n\'a pas d\'apworld configuré.']]];
        }

        $result = $this->runnerGateway->regenerateApworldTemplate($hash);
        $template = $result['template'] ?? null;
        if (!is_string($template) || '' === trim($template)) {
            $detail = is_string($result['error'] ?? null) ? GenerationFailureParser::summarize($result['error']) : '';

            return ['found' => true, 'errors' => ['apworld' => [
                '' !== $detail
                    ? 'La régénération a échoué : '.$detail
                    : 'La régénération a échoué : cet apworld ne produit pas de template.',
            ]]];
        }

        $game->overrideDefaultYaml($template, $this->clock->now());
        // The regenerated template may expose different options/locations than the edited one.
        $game->recordOptionTypes($this->runnerGateway->fetchOptionTypes($hash));
        $game->recordLocationNames($this->runnerGateway->fetchLocationNames($hash) ?? []);
        $items = ApworldIntrospectionNormalizer::items($this->runnerGateway->fetchItems($hash));
        $game->recordItemNames($items['items'], $items['groups']);
        $game->recordDeclaredRequiredFiles($this->runnerGateway->fetchDeclaredFiles($hash));
        $this->gameRepository->save($game);

        $warning = null;
        if ($game->needsAFileAtGeneration()) {
            $warning = self::RERUN_WITH_FILE;
        } else {
            $this->runnerGateway->runApworldPreflight($hash, [], $game->testsWithPartner());
        }

        $this->logger->info('game.default_yaml_regenerated', ['gameId' => $gameId, 'hash' => $hash]);

        $payload = ['found' => true, 'errors' => [], 'game' => $this->detailPayload($game)];

        return null !== $warning ? [...$payload, 'warning' => $warning] : $payload;
    }

    /**
     * @return array<string, list<string>>
     */
    private function validateDefaultYaml(Game $game, string $defaultYaml): array
    {
        $errors = new ValidationErrors();

        if ('' === trim($defaultYaml)) {
            $errors->add('defaultYaml', 'Le template ne peut pas être vide.');

            return $errors->toArray();
        }

        if (\strlen($defaultYaml) > self::DEFAULT_YAML_MAX_BYTES) {
            $errors->add('defaultYaml', sprintf('Le template dépasse la taille maximale (%d Ko).', self::DEFAULT_YAML_MAX_BYTES / 1024));

            return $errors->toArray();
        }

        try {
            $parsed = Yaml::parse($defaultYaml);
        } catch (ParseException $e) {
            $errors->add('defaultYaml', 'YAML invalide : '.$e->getMessage());

            return $errors->toArray();
        }

        $game_ = is_array($parsed) && is_string($parsed['game'] ?? null) ? $parsed['game'] : null;
        if (null === $game_) {
            $errors->add('defaultYaml', 'Le template doit contenir un champ "game".');

            return $errors->toArray();
        }

        $expected = $game->getArchipelagoGameName();
        if (null !== $expected && '' !== $expected && $game_ !== $expected) {
            $errors->add('defaultYaml', sprintf('Le champ "game" doit valoir "%s" (trouvé "%s").', $expected, $game_));
        }

        return $errors->toArray();
    }

    /**
     * Re-run the upload-time preflight test generation of this game's apworld (story 9.38), with the files an
     * admin provided (story 44.6): handed to the orchestrator during the request, never stored, and dropped
     * again when the runner does not take the test. A refused file is reported under `requiredFiles`.
     *
     * @param list<ProvidedGenerationFile> $files
     *
     * @return array{found: bool, errors: array<string, list<string>>}
     */
    public function rerunApworldPreflight(string $gameId, array $files = []): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $hash = $game->getApworldHash();
        if (null === $hash || '' === $hash) {
            return ['found' => true, 'errors' => ['apworld' => ['Ce jeu n\'a pas d\'apworld configuré.']]];
        }

        try {
            $fileIds = $this->requiredGenerationFiles->stage($files);
        } catch (RequiredGenerationFileRefusedException) {
            return ['found' => true, 'errors' => ['requiredFiles' => ['Le fichier n\'a pas pu être transmis. Réessaie dans un instant.']]];
        }

        if (!$this->runnerGateway->runApworldPreflight($hash, $fileIds, $game->testsWithPartner())) {
            $this->requiredGenerationFiles->release($fileIds);

            return ['found' => true, 'errors' => ['apworld' => ['Le runner est indisponible, réessaie plus tard.']]];
        }

        $this->logger->info('game.apworld_preflight_rerun', ['gameId' => $gameId, 'hash' => $hash, 'files' => \count($fileIds)]);

        return ['found' => true, 'errors' => []];
    }

    /**
     * Toggle the "force allow" override on this game's apworld preflight verdict (story 9.38 AC4).
     *
     * @return array{found: bool, errors: array<string, list<string>>, preflight?: array{status: string, error: string, checkedAt: string, overridden: bool, blocks: bool, image?: string|null, imageId?: string|null}}
     */
    public function overrideApworldPreflight(string $gameId, bool $overridden): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $hash = $game->getApworldHash();
        if (null === $hash || '' === $hash) {
            return ['found' => true, 'errors' => ['apworld' => ['Ce jeu n\'a pas d\'apworld configuré.']]];
        }

        $verdict = $this->runnerGateway->overrideApworldPreflight($hash, $overridden);
        if (null === $verdict) {
            return ['found' => true, 'errors' => ['apworld' => ['Le runner est indisponible, réessaie plus tard.']]];
        }

        $this->logger->info('game.apworld_preflight_override', ['gameId' => $gameId, 'hash' => $hash, 'overridden' => $overridden]);

        return ['found' => true, 'errors' => [], 'preflight' => $verdict];
    }

    /**
     * The verdict of the apworld the game serves, the image in use and whether the verdict was produced on
     * it (stories 9.38, 38.8). Part of every game payload - the detail and every save answer - so a save
     * never hands the page a game without its verdict. The image in use is only asked for a verdict that
     * ran (passed or failed): pending and skipped ones claim no image. Null when unknown: the page says
     * nothing rather than something false.
     *
     * @return array{apworldPreflight: array<string, mixed>|null, archipelagoRuntime: array{apImage: string, apImageId: string|null}|null, apworldPreflightOnCurrentImage: bool|null}
     */
    private function preflightPayload(Game $game): array
    {
        $preflight = $this->preflightForGame($game);
        $ran = null !== $preflight && \in_array($preflight['status'], ['passed', 'failed'], true);
        $runtime = $ran ? $this->runnerGateway->fetchRuntime(forPage: true) : null;

        return [
            'apworldPreflight' => $preflight,
            'archipelagoRuntime' => $runtime,
            'apworldPreflightOnCurrentImage' => null !== $preflight && null !== $runtime
                ? ArchipelagoImageFreshness::isCurrent($preflight['image'] ?? null, $preflight['imageId'] ?? null, $runtime['apImage'], $runtime['apImageId'])
                : null,
        ];
    }

    /**
     * @return array{status: string, error: string, checkedAt: string, overridden: bool, blocks: bool, image?: string|null, imageId?: string|null, warning?: string, withRequiredFiles?: bool, withPartner?: bool, summary: string}|null
     */
    private function preflightForGame(Game $game): ?array
    {
        $hash = $game->getApworldHash();
        if (null === $hash || '' === $hash) {
            return null;
        }

        $verdict = $this->runnerGateway->fetchApworldPreflights(forPage: true)[$hash] ?? null;
        if (null === $verdict || '' === $verdict['status']) {
            return null;
        }

        // Story 38.16: the page shows what failed in one line, the raw tail only on demand.
        $verdict['summary'] = 'failed' === $verdict['status'] ? GenerationFailureParser::summarize($verdict['error']) : '';

        return $verdict;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{game?: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function create(array $input): array
    {
        $parsed = $this->parse($input);
        $errors = $this->validate($parsed);
        $this->validateUniqueSlug($parsed['slug'], null, $errors);

        if ([] !== $errors) {
            return ['errors' => $errors];
        }

        $game = Game::create(
            $parsed['name'],
            $parsed['slug'],
            $parsed['description'],
            $parsed['coverImageUrl'],
            $parsed['coverImageAlt'],
            $parsed['coverImageCredit'],
            $parsed['availability'],
            $this->clock->now(),
        );

        $catalogParsed = $this->parseCatalogSync($input);
        if ($this->hasCatalogSyncData($catalogParsed)) {
            $sync = new GameCatalogSync($game);
            $sync->update($catalogParsed['catalogSheetName'], $catalogParsed['apworldSourceUrl'], $catalogParsed['apworldDeployedVersion'], $catalogParsed['igdbId']);
            $game->attachCatalogSync($sync);
        }

        if (null !== $game->getIgdbId()) {
            $this->platformResolver->resolve($game);
        }

        $this->gameRepository->save($game);

        $this->logger->info('game.created', ['gameId' => $game->getId(), 'name' => $game->getName()]);

        return ['game' => $this->detailPayload($game), 'errors' => []];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{found: bool, game?: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function update(string $gameId, array $input): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $parsed = $this->parse($input);
        $errors = $this->validate($parsed);
        $this->validateUniqueSlug($parsed['slug'], $game->getId(), $errors);

        if ([] !== $errors) {
            return ['found' => true, 'errors' => $errors];
        }

        $game->update(
            $parsed['name'],
            $parsed['slug'],
            $parsed['description'],
            $parsed['coverImageUrl'],
            $parsed['coverImageAlt'],
            $parsed['coverImageCredit'],
            $parsed['availability'],
            $this->clock->now(),
        );

        // Only touched when the caller actually sent the key: other PATCH callers (the catalogue
        // section) re-send a partial field set, and applying a missing key would wipe the field.
        if (array_key_exists('archipelagoDescription', $input)) {
            $game->recordArchipelagoDescription($parsed['archipelagoDescription']);
        }

        if (true === $parsed['availabilityLocked']) {
            $game->lockAvailability();
        } elseif (false === $parsed['availabilityLocked']) {
            $game->unlockAvailability();
        }

        // Kill switch (story 11.4): tri-state like availabilityLocked - absent key leaves the
        // state untouched, so partial PATCH callers cannot re-enable a game by accident.
        if (true === $parsed['disabled']) {
            $game->disable(
                array_key_exists('disabledMessage', $input) ? $parsed['disabledMessage'] : $game->getDisabledMessage(),
                $this->clock->now(),
            );
        } elseif (false === $parsed['disabled']) {
            $game->enable();
        } elseif ($game->isDisabled() && array_key_exists('disabledMessage', $input)) {
            $game->disable($parsed['disabledMessage'], $this->clock->now());
        }

        $previousIgdbId = $game->getIgdbId();

        $catalogParsed = $this->parseCatalogSync($input);
        $sync = $game->getCatalogSync();
        if (null === $sync) {
            if ($this->hasCatalogSyncData($catalogParsed)) {
                $sync = new GameCatalogSync($game);
                $sync->update($catalogParsed['catalogSheetName'], $catalogParsed['apworldSourceUrl'], $catalogParsed['apworldDeployedVersion'], $catalogParsed['igdbId']);
                $game->attachCatalogSync($sync);
            }
        } else {
            // PATCH semantics: only overwrite a catalog-sync field when its key is present in the
            // request. The edit form does not round-trip apworld_deployed_version / igdb_id, so a
            // full overwrite would silently wipe them (and the apworld update status / IGDB-derived
            // steam & platforms that depend on them). Absent keys keep their stored value; a key
            // present but empty still clears intentionally.
            $sync->update(
                array_key_exists('catalog_sheet_name', $input) ? $catalogParsed['catalogSheetName'] : $sync->getCatalogSheetName(),
                array_key_exists('apworld_source_url', $input) ? $catalogParsed['apworldSourceUrl'] : $sync->getApworldSourceUrl(),
                array_key_exists('apworld_deployed_version', $input) ? $catalogParsed['apworldDeployedVersion'] : $sync->getApworldDeployedVersion(),
                array_key_exists('igdb_id', $input) ? $catalogParsed['igdbId'] : $sync->getIgdbId(),
            );
        }

        // Re-resolve IGDB platforms when the link changed to a new (non-null) igdbId, so the
        // catalog/detail platforms stay correct without waiting for the bulk backfill. Clearing
        // the link is left untouched (conservative - no surprise platform wipe on save).
        $newIgdbId = $game->getIgdbId();
        if (null !== $newIgdbId && $newIgdbId !== $previousIgdbId) {
            $this->platformResolver->resolve($game);
        }

        $this->gameRepository->save($game);

        $this->logger->info('game.updated', ['gameId' => $gameId]);

        return ['found' => true, 'game' => $this->detailPayload($game), 'errors' => []];
    }

    /**
     * An admin brings a new apworld (file or GitHub import). Since story 38.6 it becomes a candidate
     * in test: the game keeps serving its current apworld until the verdict promotes the candidate,
     * which the five-minute apworld pass decides. The returned payload shows the candidate.
     *
     * @return array{found: bool, game?: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function configureApworld(string $gameId, string $fileContents, string $filename, ?string $versionTag = null, ?string $adminId = null, bool $holdForApproval = false): array
    {
        $submission = $this->submitCandidate->submit($gameId, $fileContents, $filename, $versionTag, ApworldCandidateOrigin::Manual, $adminId, $holdForApproval);
        if (!$submission->gameFound) {
            return ['found' => false, 'errors' => []];
        }
        if ([] !== $submission->errors) {
            return ['found' => true, 'errors' => ['file' => $submission->errors]];
        }

        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        return ['found' => true, 'game' => $this->detailPayload($game), 'errors' => []];
    }

    /**
     * @return array{found: bool, assets?: list<array{name: string, downloadUrl: string, size: int, tag: ?string}>, errors: array<string, list<string>>}
     */
    public function listGithubAssets(string $gameId): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $sourceUrl = $game->getCatalogSync()?->getApworldSourceUrl();

        if (null === $sourceUrl) {
            return ['found' => true, 'errors' => ['github' => ['Aucune URL source APWorld configurée pour ce jeu.']]];
        }

        if (!$this->apworldVersionChecker->isAvailable() && !$this->apworldVersionChecker->isDirectApworldUrl($sourceUrl)) {
            return ['found' => true, 'errors' => ['github' => ['GITHUB_TOKEN non configuré.']]];
        }

        try {
            $assets = $this->apworldVersionChecker->listAssets($game);
        } catch (\Throwable $e) {
            return ['found' => true, 'errors' => ['github' => ['Impossible de contacter la source : '.$e->getMessage()]]];
        }

        if (null === $assets) {
            return ['found' => true, 'errors' => ['github' => ['Aucune release trouvée pour cette URL.']]];
        }

        return ['found' => true, 'assets' => $assets, 'errors' => []];
    }

    /**
     * @return array{found: bool, game?: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function importFromGithub(string $gameId, ?string $assetDownloadUrl = null, ?string $assetName = null, ?string $assetTag = null, ?string $adminId = null, bool $holdForApproval = false): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        $sourceUrl = $game->getCatalogSync()?->getApworldSourceUrl();

        if (null === $sourceUrl || '' === $sourceUrl) {
            return ['found' => true, 'errors' => ['github' => ['Aucune URL source APWorld configurée pour ce jeu.']]];
        }

        if (!$this->apworldVersionChecker->isAvailable() && !$this->apworldVersionChecker->isDirectApworldUrl($sourceUrl)) {
            return ['found' => true, 'errors' => ['github' => ['GITHUB_TOKEN non configuré - impossible de télécharger depuis GitHub.']]];
        }

        // If a specific asset was pre-selected by the caller, skip the GitHub check.
        // The caller passes the release tag alongside the asset (see listAssets), so the
        // deployed version is still recorded without a second GitHub round-trip.
        if (null !== $assetDownloadUrl && null !== $assetName) {
            $resolvedDownloadUrl = $assetDownloadUrl;
            $resolvedAssetName = $assetName;
            $latestTag = '' !== (string) $assetTag ? $assetTag : null;
        } else {
            try {
                $info = $this->apworldVersionChecker->check($game);
                $this->gameRepository->save($game);
            } catch (\Throwable $e) {
                $this->logger->error('github.check_failed', ['gameId' => $gameId, 'message' => $e->getMessage()]);

                return ['found' => true, 'errors' => ['github' => ['Impossible de contacter GitHub : '.$e->getMessage()]]];
            }

            if (null === $info) {
                return ['found' => true, 'errors' => ['github' => ['Aucune release trouvée pour cette URL GitHub.']]];
            }

            if (null === $info->assetDownloadUrl || null === $info->assetName) {
                return ['found' => true, 'errors' => ['github' => ['Aucun asset .apworld trouvé dans la dernière release ('.$info->latestTag.').']]];
            }

            $resolvedDownloadUrl = $info->assetDownloadUrl;
            $resolvedAssetName = $info->assetName;
            $latestTag = $info->latestTag;
        }

        try {
            $fileContents = $this->apworldVersionChecker->downloadAsset($resolvedDownloadUrl);
        } catch (ApworldTooLargeException $e) {
            $this->logger->warning('github.download_refused', ['gameId' => $gameId, 'url' => $resolvedDownloadUrl, 'message' => $e->getMessage()]);

            return ['found' => true, 'errors' => ['github' => ['Échec du téléchargement de l\'asset : '.$e->getMessage()]]];
        } catch (\Throwable $e) {
            $this->logger->error('github.download_failed', ['gameId' => $gameId, 'url' => $resolvedDownloadUrl, 'message' => $e->getMessage()]);

            return ['found' => true, 'errors' => ['github' => ['Échec du téléchargement de l\'asset : '.$e->getMessage()]]];
        }

        // The tag travels with the candidate and becomes the deployed version on promotion (story
        // 38.6): recording it now would claim a version the game does not serve yet.
        $result = $this->configureApworld($gameId, $fileContents, $resolvedAssetName, $latestTag, $adminId, $holdForApproval);

        if ([] !== $result['errors']) {
            return $result;
        }

        $this->logger->info('game.apworld_imported_from_github', [
            'gameId' => $gameId,
            'tag' => $latestTag,
            'asset' => $resolvedAssetName,
        ]);

        return $result;
    }

    /**
     * @return array{found: bool, errors: array<string, list<string>>}
     */
    public function remove(string $gameId): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        if ($this->usageCount($game) > 0) {
            return ['found' => true, 'errors' => ['game' => ['Ce jeu est déjà utilisé et ne peut pas être supprimé.']]];
        }

        $this->gameRepository->remove($game);
        $this->follows->deleteByGameId($gameId);

        $this->logger->info('game.removed', ['gameId' => $gameId]);

        return ['found' => true, 'errors' => []];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{name: string, slug: string, description: string, archipelagoDescription: ?string, coverImageUrl: ?string, coverImageAlt: string, coverImageCredit: string, availability: string, availabilityLocked: bool|null, disabled: bool|null, disabledMessage: ?string}
     */
    private function parse(array $input): array
    {
        $rawCoverImageUrl = $input['coverImageUrl'] ?? null;

        return [
            'name' => is_string($input['name'] ?? null) ? trim($input['name']) : '',
            'slug' => is_string($input['slug'] ?? null) ? Game::normalizeSlug($input['slug']) : '',
            'description' => is_string($input['description'] ?? null) ? trim($input['description']) : '',
            'archipelagoDescription' => is_string($input['archipelagoDescription'] ?? null) ? trim($input['archipelagoDescription']) : null,
            'coverImageUrl' => is_string($rawCoverImageUrl) && '' !== trim($rawCoverImageUrl) ? trim($rawCoverImageUrl) : null,
            'coverImageAlt' => is_string($input['coverImageAlt'] ?? null) ? trim($input['coverImageAlt']) : '',
            'coverImageCredit' => is_string($input['coverImageCredit'] ?? null) ? trim($input['coverImageCredit']) : '',
            'availability' => is_string($input['availability'] ?? null) ? trim($input['availability']) : '',
            'availabilityLocked' => isset($input['availability_locked']) ? (bool) $input['availability_locked'] : null,
            'disabled' => isset($input['disabled']) ? (bool) $input['disabled'] : null,
            'disabledMessage' => is_string($input['disabledMessage'] ?? null) ? trim($input['disabledMessage']) : null,
        ];
    }

    /**
     * @param array{name: string, slug: string, description: string, archipelagoDescription: ?string, coverImageUrl: ?string, coverImageAlt: string, coverImageCredit: string, availability: string, disabledMessage: ?string} $input
     *
     * @return array<string, list<string>>
     */
    private function validate(array $input): array
    {
        $errors = new ValidationErrors();

        foreach (['name' => 'Le nom est requis.', 'slug' => 'Le slug est requis.', 'description' => 'La description est requise.'] as $field => $message) {
            if ('' === $input[$field]) {
                $errors->add($field, $message);
            }
        }

        // Was unbounded TEXT; markdown makes long input more attractive, so cap it (story 10.10).
        if (mb_strlen($input['description']) > self::MAX_DESCRIPTION) {
            $errors->add('description', sprintf('La description ne peut pas dépasser %d caractères.', self::MAX_DESCRIPTION));
        }

        if (null !== $input['archipelagoDescription'] && mb_strlen($input['archipelagoDescription']) > self::MAX_DESCRIPTION) {
            $errors->add('archipelagoDescription', sprintf('La description Archipelago ne peut pas dépasser %d caractères.', self::MAX_DESCRIPTION));
        }

        if ('' !== $input['slug'] && 1 !== preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $input['slug'])) {
            $errors->add('slug', 'Le slug doit contenir seulement des minuscules, chiffres et tirets.');
        }

        if (!in_array($input['availability'], Game::supportedAvailabilities(), true)) {
            $errors->add('availability', 'État de disponibilité invalide.');
        }

        if (null !== $input['disabledMessage'] && mb_strlen($input['disabledMessage']) > 500) {
            $errors->add('disabledMessage', 'Le message de désactivation ne peut pas dépasser 500 caractères.');
        }

        return $errors->toArray();
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function validateUniqueSlug(string $slug, ?string $currentGameId, array &$errors): void
    {
        if ('' === $slug) {
            return;
        }

        $existing = $this->gameRepository->findBySlug($slug);

        if ($existing instanceof Game && $existing->getId() !== $currentGameId) {
            $errors['slug'][] = 'Ce slug est déjà utilisé.';
        }
    }

    private function usageCount(Game $game): int
    {
        return $this->gameUsageCounter->count($game->getId());
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Game $game): array
    {
        return [
            'id' => $game->getId(),
            'name' => $game->getName(),
            'slug' => $game->getSlug(),
            'description' => $game->getDescription(),
            'archipelagoDescription' => $game->getArchipelagoDescription(),
            'coverImageUrl' => $game->getCoverImageUrl(),
            'coverImageAlt' => $game->getCoverImageAlt(),
            'coverImageCredit' => $game->getCoverImageCredit(),
            'availability' => $game->getAvailability(),
            'disabled' => $game->isDisabled(),
            'disabledMessage' => $game->getDisabledMessage(),
            'archipelagoGameName' => $game->getArchipelagoGameName(),
            'isYamlReady' => $game->isYamlReady(),
            'isApworldReady' => $game->isApworldReady(),
            'apworldHash' => $game->getApworldHash(),
            'apworldUploadedAt' => $game->getApworldUploadedAt()?->format(\DateTimeInterface::ATOM),
            'usageCount' => $this->usageCount($game),
            'createdAt' => $game->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'updatedAt' => $game->getUpdatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /** @return array{slots: int, meanGap: float}|null */
    private function durationCalibration(string $gameId): ?array
    {
        $calibration = $this->forecasts->gameCalibration($gameId);

        return null === $calibration ? null : ['slots' => $calibration['slots'], 'meanGap' => round($calibration['meanRatio'] - 1, 3)];
    }

    /**
     * @return array<string, mixed>
     */
    private function detailPayload(Game $game): array
    {
        $sync = $game->getCatalogSync();

        return array_merge($this->payload($game), [
            'defaultYaml' => $game->getDefaultYaml(),
            'optionTypes' => $game->getEffectiveOptionTypes(),
            // The curation on its own, beside the merged table above: the admin screen has to show
            // which sub-settings it decided, and which ones the apworld declared by itself.
            'dictOptionValues' => $game->getDictOptionValues(),
            // Story 56.5: the presets a player applies to their YAML.
            'optionPresets' => $game->getOptionPresets(),
            'sizeOptions' => $game->getSizeOptions(),
            'locationNames' => $game->getLocationNames(),
            // Story 9.58: the item hints, for the weekly template editor.
            'itemNames' => $game->getItemNames(),
            'itemGroups' => $game->getItemGroups(),
            // Story 44.3: the files the world declares, and which ones a failed generation proved needed.
            'requiredFiles' => $game->getRequiredFiles(),
            'adminNotes' => $game->getAdminNotes(),
            // Story 56.2: the admin's pace estimate, used while our games do not measure it.
            'estimatedChecksPerHour' => $game->getEstimatedChecksPerHour(),
            // Story 56.8: how far the real durations of its slots were from the expected ones.
            'durationCalibration' => $this->durationCalibration($game->getId()),
            'catalogSheetName' => $sync?->getCatalogSheetName(),
            'apworldSourceUrl' => $sync?->getApworldSourceUrl(),
            'apworldDeployedVersion' => $sync?->getApworldDeployedVersion(),
            'apworldLatestVersion' => $sync?->getApworldLatestVersion(),
            'apworldCheckedAt' => $sync?->getApworldCheckedAt()?->format(\DateTimeInterface::ATOM),
            'apworldReleaseUrl' => $sync?->getApworldReleaseUrl(),
            'availabilityLocked' => $game->isAvailabilityLocked(),
            'testWithPartner' => $game->testsWithPartner(),
            'igdbId' => $sync?->getIgdbId(),
            'steamAppId' => $sync?->getSteamAppId(),
            'platforms' => $game->platformFamilies(),
            'platformsOverridden' => $game->hasPlatformOverride(),
            'selectablePlatforms' => PlatformCategory::selectableFamilies(),
            'installSteps' => $this->stepsReader->present($game->getInstallSteps()),
            'updateStatus' => $game->computeApworldUpdateStatus(),
            'apworldCandidate' => $this->candidatePayload($game),
        ], $this->preflightPayload($game));
    }

    /**
     * The new apworld version waiting for, or refused by, its test (story 38.6), or tested and waiting for the
     * admin's approval (story 38.14). A promoted or superseded candidate is history: the page shows the served
     * apworld instead.
     *
     * @return array{id: string, status: string, apworldHash: string, versionTag: ?string, origin: string, heldForApproval: bool, submittedAt: string, decidedAt: ?string, rejectionReason: ?string}|null
     */
    private function candidatePayload(Game $game): ?array
    {
        $candidate = $this->candidates->findLatestForGame($game->getId());
        if (null === $candidate || !\in_array($candidate->getStatus(), [ApworldCandidateStatus::Testing, ApworldCandidateStatus::Awaiting, ApworldCandidateStatus::Rejected, ApworldCandidateStatus::Expired], true)) {
            return null;
        }

        return [
            'id' => $candidate->getId(),
            'status' => $candidate->getStatus()->value,
            'apworldHash' => $candidate->getApworldHash(),
            'versionTag' => $candidate->getVersionTag(),
            'origin' => $candidate->getOrigin()->value,
            'heldForApproval' => $candidate->isHeldForApproval(),
            'submittedAt' => $candidate->getSubmittedAt()->format(\DateTimeInterface::ATOM),
            'decidedAt' => $candidate->getDecidedAt()?->format(\DateTimeInterface::ATOM),
            'rejectionReason' => null === $candidate->getRejectionReason() ? null : GenerationFailureParser::summarize($candidate->getRejectionReason()),
            'test' => ApworldCandidateStatus::Testing === $candidate->getStatus() ? $this->candidateTest($candidate->getApworldHash()) : null,
        ];
    }

    /**
     * Story 38.33: where the test of a candidate in test stands on the orchestrator - generating since when,
     * waiting for a slot, finished, or not coming at all.
     *
     * @return array{state: string, startedAt: string|null}
     */
    private function candidateTest(string $hash): array
    {
        $verdict = $this->runnerGateway->fetchApworldPreflights(forPage: true)[$hash] ?? null;
        $state = ApworldTestState::of($verdict);

        return [
            'state' => $state->value,
            'startedAt' => ApworldTestState::Running === $state ? ($verdict['startedAt'] ?? null) : null,
        ];
    }

    /**
     * Force a re-resolution of the game's IGDB platforms (curated families), independent of any
     * field change. Used by the "Synchroniser depuis IGDB" control on the admin editor.
     *
     * @return array{found: bool, game?: array<string, mixed>, errors: array<string, list<string>>}
     */
    public function resyncPlatforms(string $gameId): array
    {
        $game = $this->gameRepository->findById($gameId);
        if (!$game instanceof Game) {
            return ['found' => false, 'errors' => []];
        }

        if (null === $game->getIgdbId()) {
            return ['found' => true, 'errors' => ['platforms' => ['Aucun identifiant IGDB associé à ce jeu.']]];
        }

        if (!$this->platformResolver->resolve($game)) {
            return ['found' => true, 'errors' => ['platforms' => ['Impossible de contacter IGDB pour le moment.']]];
        }

        $this->gameRepository->save($game);

        $this->logger->info('game.platforms_resynced', ['gameId' => $gameId]);

        return ['found' => true, 'game' => $this->detailPayload($game), 'errors' => []];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array{catalogSheetName: ?string, apworldSourceUrl: ?string, apworldDeployedVersion: ?string, igdbId: ?int}
     */
    private function parseCatalogSync(array $input): array
    {
        $catalogSheetName = is_string($input['catalog_sheet_name'] ?? null) && '' !== trim($input['catalog_sheet_name'])
            ? trim($input['catalog_sheet_name'])
            : null;

        $rawSourceUrl = is_string($input['apworld_source_url'] ?? null) ? trim($input['apworld_source_url']) : '';
        $apworldSourceUrl = '' !== $rawSourceUrl
            ? (Game::normalizeApworldSourceUrl($rawSourceUrl) ?? $rawSourceUrl)
            : null;

        $apworldDeployedVersion = is_string($input['apworld_deployed_version'] ?? null) && '' !== trim($input['apworld_deployed_version'])
            ? trim($input['apworld_deployed_version'])
            : null;

        $igdbId = is_int($input['igdb_id'] ?? null) ? $input['igdb_id'] : null;

        return [
            'catalogSheetName' => $catalogSheetName,
            'apworldSourceUrl' => $apworldSourceUrl,
            'apworldDeployedVersion' => $apworldDeployedVersion,
            'igdbId' => $igdbId,
        ];
    }

    /**
     * @param array{catalogSheetName: ?string, apworldSourceUrl: ?string, apworldDeployedVersion: ?string, igdbId: ?int} $parsed
     */
    private function hasCatalogSyncData(array $parsed): bool
    {
        return null !== $parsed['catalogSheetName']
            || null !== $parsed['apworldSourceUrl']
            || null !== $parsed['igdbId'];
    }
}
