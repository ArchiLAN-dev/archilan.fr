<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sessions;

use App\Sessions\Infrastructure\Http\RunnerGateway;
use Archilan\OrchestratorClient\OrchestratorClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Story 38.8: a verdict says which Archipelago image produced it, and the API knows which one runs.
 */
final class RunnerGatewayImageTest extends TestCase
{
    public function testThePreflightPayloadCarriesTheImage(): void
    {
        $gateway = $this->gateway(new MockResponse((string) json_encode(['apworlds' => [
            ['hash' => 'h1', 'game' => 'Crystal Project', 'preflight' => [
                'status' => 'passed', 'checkedAt' => '2026-09-26T04:00:00Z', 'image' => 'ghcr.io/archilan-dev/archipelago:0.16.1', 'imageId' => 'sha256:abc123',
            ]],
            ['hash' => 'h0', 'game' => 'Old', 'preflight' => ['status' => 'passed', 'checkedAt' => '2026-07-01T10:00:00Z']],
        ]])));

        $verdicts = $gateway->fetchApworldPreflights();

        self::assertSame('ghcr.io/archilan-dev/archipelago:0.16.1', $verdicts['h1']['image'] ?? null);
        self::assertSame('sha256:abc123', $verdicts['h1']['imageId'] ?? null);
        self::assertNull($verdicts['h0']['image'] ?? null, 'a verdict older than the story has no image');
        self::assertNull($verdicts['h0']['imageId'] ?? null);
    }

    public function testThePreflightPayloadCarriesTheWarningOfAPass(): void
    {
        // Story 38.12: a pass the generator warned about (accessibility not met, as the Launcher allows).
        $gateway = $this->gateway(new MockResponse((string) json_encode(['apworlds' => [
            ['hash' => 'h1', 'game' => 'Dragon Ball Z Budokai Tenkaichi 2', 'preflight' => [
                'status' => 'passed', 'checkedAt' => '2026-09-28T04:00:00Z', 'warning' => 'Missing: [Discover: Evil Dragon]',
            ]],
            ['hash' => 'h0', 'game' => 'Clean', 'preflight' => ['status' => 'passed', 'checkedAt' => '2026-09-28T04:00:00Z']],
        ]])));

        $verdicts = $gateway->fetchApworldPreflights();

        self::assertSame('Missing: [Discover: Evil Dragon]', $verdicts['h1']['warning'] ?? null);
        self::assertSame('', $verdicts['h0']['warning'] ?? null, 'a clean pass has no warning');
        self::assertFalse($verdicts['h1']['blocks'], 'a pass with a warning never blocks');
    }

    public function testFetchRuntimeReturnsTheImageInUse(): void
    {
        $gateway = $this->gateway(new MockResponse((string) json_encode(['apImage' => 'ghcr.io/archilan-dev/archipelago:0.16.1', 'apImageId' => 'sha256:abc123'])));

        self::assertSame(['apImage' => 'ghcr.io/archilan-dev/archipelago:0.16.1', 'apImageId' => 'sha256:abc123'], $gateway->fetchRuntime());
    }

    public function testFetchRuntimeReturnsNullWhenTheRunnerIsDown(): void
    {
        $gateway = $this->gateway(new MockResponse('', ['error' => 'connection refused']));

        self::assertNull($gateway->fetchRuntime());
    }

    /** Story 33.35: a page reads the verdicts from the short-timeout client, and its timeout falls back to none. */
    public function testAPageGivesUpOnASlowOrchestrateur(): void
    {
        // An empty chunk is how MockHttpClient plays an inactivity timeout.
        $slow = new OrchestratorClient('http://runner', 'key', new MockHttpClient([new MockResponse(['', '']), new MockResponse(['', ''])]));
        // The gateway swallows every failure into its fallback, a fail() in the handler included: count the calls.
        $mainCalls = 0;
        $main = new MockHttpClient(static function () use (&$mainCalls): MockResponse {
            ++$mainCalls;

            return new MockResponse('[]', ['response_headers' => ['content-type' => 'application/json']]);
        });
        $gateway = new RunnerGateway(new OrchestratorClient('http://runner', 'key', $main), new NullLogger(), $slow);

        self::assertSame([], $gateway->fetchApworldPreflights(forPage: true));
        self::assertNull($gateway->fetchRuntime(forPage: true));
        self::assertSame(0, $mainCalls, 'a page must not wait on the main client');
    }

    /** Story 33.35 review: a background job waits for the real list; an empty one would read as "no apworld". */
    public function testABackgroundReadUsesTheMainClient(): void
    {
        $readCalls = 0;
        $read = new MockHttpClient(static function () use (&$readCalls): MockResponse {
            ++$readCalls;

            return new MockResponse('[]', ['response_headers' => ['content-type' => 'application/json']]);
        });
        $mainCalls = 0;
        $main = new MockHttpClient(static function () use (&$mainCalls): MockResponse {
            ++$mainCalls;

            return new MockResponse('[]', ['response_headers' => ['content-type' => 'application/json']]);
        });
        $gateway = new RunnerGateway(new OrchestratorClient('http://runner', 'key', $main), new NullLogger(), new OrchestratorClient('http://runner', 'key', $read));

        $gateway->fetchApworldPreflights();
        $gateway->fetchRuntime();

        self::assertSame(0, $readCalls);
        self::assertSame(2, $mainCalls);
    }

    private function gateway(MockResponse $response): RunnerGateway
    {
        return new RunnerGateway(new OrchestratorClient('http://runner', 'key', new MockHttpClient([$response])), new NullLogger());
    }
}
