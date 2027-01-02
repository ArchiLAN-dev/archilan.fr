<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sessions;

use App\Sessions\Infrastructure\Http\RunnerGateway;
use Archilan\OrchestratorClient\OrchestratorClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The generator must read the file the player wrote, the one the slot preflight already validated alone.
 *
 * Each case below once broke a group generation while the file passed alone, because the YAML was parsed into PHP
 * arrays and dumped again: an empty list became `{}` (Starcraft 2), `352e9` became a float (Beat Saber), a weight
 * keyed `0` became a sequence (Silksong, #1226), and the quoted numeric keys of NSMBW's
 * `starcoin_requirement_world_unlock` became ints, rejected by Archipelago as unknown option keys. Only the `name:`
 * line may change.
 */
final class RunnerGatewayPlayerYamlTest extends TestCase
{
    private const string HASH = 'ab12cd34ab12cd34ab12cd34ab12cd34ab12cd34ab12cd34ab12cd34ab12cd34';

    private ?string $capturedBody = null;

    /** @return iterable<string, array{string}> */
    public static function playerFiles(): iterable
    {
        yield 'NSMBW, quoted numeric keys' => [<<<'YAML'
            name: Player{number}
            description: Default NSMBW Template
            game: NSMBW
            requires:
              version: 0.6.8
            NSMBW:
              include_inventory_powerups:
                '25': 50
                random: 0
              starcoin_requirement_world_unlock:
                '1': 0
                '2': 0
                '9': 0
              level_elements_included:
                - Check Point
                - '!-Switch'
                - ?-Switch
              death_link_group:
                '': 50
              level_shuffle_plando: {}
              start_inventory: {}

            YAML];

        yield 'Starcraft 2, empty lists and dicts' => [<<<'YAML'
            name: Starcraftinemao
            game: Starcraft 2
            Starcraft 2:
              start_inventory: {}
              local_items: []
              custom_mission_order:
                Default Campaign:
                  entry_rules: []
                  global:
                    missions: []

            YAML];

        yield 'Beat Saber, exponent-looking strings' => [<<<'YAML'
            name: masterkafey_BS
            game: Beat Saber
            Beat Saber:
              songs:
                'Touch Tone Telephone':
                  levelid: 352e9
                Other:
                  levelid: 1E5   # a comment stays a comment
              ratio: 1.5e+3

            YAML];

        yield 'Silksong, weights keyed 0, 1, 2' => [<<<'YAML'
            name: firemann_KS
            game: 'Hollow Knight: Silksong'
            'Hollow Knight: Silksong':
              vog_area_hints:
                0: 50
              bench_count:
                0: 10
                1: 20

            YAML];
    }

    #[DataProvider('playerFiles')]
    public function testThePlayerFileReachesTheGeneratorUntouchedExceptItsName(string $playerYaml): void
    {
        $sent = $this->sentPlayerYaml('slot_A', $playerYaml);

        // Every file opens on its `name:` line: the expected text is built without the pattern under test.
        [, $rest] = explode("\n", $playerYaml, 2);
        self::assertSame("name: 'slot_A'\n".$rest, $sent);
    }

    public function testOnlyTheTopLevelNameIsForced(): void
    {
        $sent = $this->sentPlayerYaml('slot_A', "game: Foo\nFoo:\n  name: kept\nname: Player1\n");

        self::assertSame("game: Foo\nFoo:\n  name: kept\nname: 'slot_A'\n", $sent);
    }

    public function testANameIsAddedWhenThePlayerFileHasNone(): void
    {
        self::assertSame("name: 'slot_A'\ngame: Foo\n", $this->sentPlayerYaml('slot_A', "game: Foo\n"));
        self::assertSame("---\nname: 'slot_A'\ngame: Foo\n", $this->sentPlayerYaml('slot_A', "---\ngame: Foo\n"));
    }

    /** @return iterable<string, array{string, string}> */
    public static function nameKeys(): iterable
    {
        yield 'a space before the colon' => ["name : Player1\ngame: Foo\n", "name: 'slot_A'\ngame: Foo\n"];
        yield 'a single-quoted key' => ["'name': Player1\ngame: Foo\n", "name: 'slot_A'\ngame: Foo\n"];
        yield 'a double-quoted key' => ["\"name\": Player1\ngame: Foo\n", "name: 'slot_A'\ngame: Foo\n"];
        yield 'a block scalar' => ["name: |\n  Player1\n  more\ngame: Foo\n", "name: 'slot_A'\ngame: Foo\n"];
        yield 'a weighted mapping' => ["name:\n  Alice: 50\n  Bob: 50\ngame: Foo\n", "name: 'slot_A'\ngame: Foo\n"];
    }

    #[DataProvider('nameKeys')]
    public function testTheTopLevelNameIsFoundHoweverItIsWritten(string $playerYaml, string $expected): void
    {
        self::assertSame($expected, $this->sentPlayerYaml('slot_A', $playerYaml));
    }

    public function testANameIsAddedAfterTheCommentsAndDirectivesBeforeTheDocumentMarker(): void
    {
        self::assertSame(
            "# my file\n%YAML 1.1\n---\nname: 'slot_A'\ngame: Foo\n",
            $this->sentPlayerYaml('slot_A', "# my file\n%YAML 1.1\n---\ngame: Foo\n"),
        );
    }

    public function testAnAddedNameKeepsCarriageReturnLineEndings(): void
    {
        self::assertSame("name: 'slot_A'\r\ngame: Foo\r\n", $this->sentPlayerYaml('slot_A', "game: Foo\r\n"));
    }

    /** @return iterable<string, array{string}> */
    public static function severalDocuments(): iterable
    {
        yield 'two players' => ["name: A\ngame: Foo\n---\nname: B\ngame: Foo\n"];
        yield 'two marked documents' => ["---\nname: A\ngame: Foo\n---\nname: B\ngame: Bar\n"];
        yield 'a document after an end marker' => ["game: Foo\n...\ngame: Bar\n"];
    }

    #[DataProvider('severalDocuments')]
    public function testAFileWithSeveralDocumentsIsRefusedBeforeReachingTheGenerator(string $playerYaml): void
    {
        $result = $this->gateway()->configureSession('session-1', [[
            'apworldHash' => self::HASH,
            'slotName' => 'slot_A',
            'playerYaml' => $playerYaml,
        ]]);

        self::assertFalse($result['valid']);
        self::assertNull($this->capturedBody);
    }

    public function testMarkersAroundASingleDocumentAreNotSeveralDocuments(): void
    {
        self::assertSame(
            "---\nname: 'slot_A'\ngame: Foo\n...\n# end\n",
            $this->sentPlayerYaml('slot_A', "---\nname: x\ngame: Foo\n...\n# end\n"),
        );
    }

    public function testASlotNameWithAQuoteIsEscaped(): void
    {
        $sent = $this->sentPlayerYaml("d'Artagnan", "name: x\ngame: Foo\n");

        self::assertSame("name: 'd''Artagnan'\ngame: Foo\n", $sent);
    }

    public function testCarriageReturnLineEndingsAreKept(): void
    {
        $sent = $this->sentPlayerYaml('slot_A', "name: x\r\ngame: Foo\r\nFoo:\r\n  a: '1'\r\n");

        self::assertSame("name: 'slot_A'\r\ngame: Foo\r\nFoo:\r\n  a: '1'\r\n", $sent);
    }

    public function testALeadingByteOrderMarkIsDropped(): void
    {
        $sent = $this->sentPlayerYaml('slot_A', "\u{FEFF}name: x\ngame: Foo\n");

        self::assertSame("name: 'slot_A'\ngame: Foo\n", $sent);
    }

    public function testAFileSymfonyCannotParseStillGoesThroughWhenItNamesItsGame(): void
    {
        // Symfony refuses float keys ("Numeric keys are not supported"); PyYAML reads them.
        $playerYaml = "name: x\ngame: shapez\nshapez:\n  ratio:\n    0.5: 50\n";

        $sent = $this->sentPlayerYaml('slot_A', $playerYaml);

        self::assertSame("name: 'slot_A'\ngame: shapez\nshapez:\n  ratio:\n    0.5: 50\n", $sent);
    }

    public function testAFileWithoutAGameIsRefusedBeforeReachingTheGenerator(): void
    {
        $result = $this->gateway()->configureSession('session-1', [[
            'apworldHash' => self::HASH,
            'slotName' => 'slot_A',
            'playerYaml' => "name: x\nFoo:\n  a: 1\n",
        ]]);

        self::assertFalse($result['valid']);
        self::assertNull($this->capturedBody);
    }

    private function sentPlayerYaml(string $slotName, string $playerYaml): string
    {
        $this->gateway()->configureSession('session-1', [[
            'apworldHash' => self::HASH,
            'slotName' => $slotName,
            'playerYaml' => $playerYaml,
        ]]);

        $decoded = json_decode($this->capturedBody ?? '', true);
        self::assertIsArray($decoded);
        $slots = $decoded['slots'] ?? [];
        self::assertIsArray($slots);
        $slot = $slots[0] ?? [];
        self::assertIsArray($slot);
        $yaml = $slot['playerYaml'] ?? null;
        self::assertIsString($yaml);

        return $yaml;
    }

    private function gateway(): RunnerGateway
    {
        /** @param array<string, mixed> $options */
        $handler = function (string $method, string $url, array $options): MockResponse {
            $body = $options['body'] ?? null;
            $this->capturedBody = is_string($body) ? $body : '';

            return new MockResponse(
                '{"valid":true,"slots":[]}',
                ['response_headers' => ['content-type' => 'application/json']],
            );
        };

        return new RunnerGateway(
            new OrchestratorClient('http://runner', 'key', new MockHttpClient($handler)),
            new NullLogger(),
        );
    }
}
