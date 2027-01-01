<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sessions;

use App\Sessions\Infrastructure\Http\RunnerGateway;
use Archilan\OrchestratorClient\Exception\ConflictException;
use Archilan\OrchestratorClient\OrchestratorClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Story 33.35: a relaunch already running on the orchestrateur is not a failure of the second resume.
 */
final class RunnerGatewayRelaunchTest extends TestCase
{
    public function testRelaunchFromSaveReturnsTrueWhenTheOrchestrateurAccepts(): void
    {
        self::assertTrue($this->gateway(new MockResponse('', ['http_code' => 202]))->relaunchFromSave('sess-1'));
    }

    public function testRelaunchFromSaveReturnsFalseWhenARelaunchIsAlreadyInProgress(): void
    {
        $response = new MockResponse((string) json_encode(['error' => 'already_in_progress']), ['http_code' => 409]);

        self::assertFalse($this->gateway($response)->relaunchFromSave('sess-1'));
    }

    public function testRelaunchFromSaveRethrowsAnyOtherConflict(): void
    {
        $response = new MockResponse((string) json_encode(['error' => 'no_save']), ['http_code' => 409]);

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Conflict: no_save');

        $this->gateway($response)->relaunchFromSave('sess-1');
    }

    private function gateway(MockResponse $response): RunnerGateway
    {
        return new RunnerGateway(new OrchestratorClient('http://runner', 'key', new MockHttpClient([$response])), new NullLogger());
    }
}
