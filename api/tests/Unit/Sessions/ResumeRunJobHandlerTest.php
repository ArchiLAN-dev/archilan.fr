<?php

declare(strict_types=1);

namespace App\Tests\Unit\Sessions;

use App\Sessions\Application\Handler\ResumeRunJobHandler;
use App\Sessions\Application\Message\ResumeRunJob;
use App\Sessions\Application\Port\RunnerGatewayInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class ResumeRunJobHandlerTest extends TestCase
{
    public function testInvokeRelaunchesFromSaveViaOrchestrateur(): void
    {
        $gateway = $this->createMock(RunnerGatewayInterface::class);
        $gateway->expects(self::once())->method('relaunchFromSave')->with('sess-1')->willReturn(true);

        $handler = new ResumeRunJobHandler($gateway, new NullLogger());
        $handler(new ResumeRunJob('sess-1', 'orchestrateur:volume', 'pw', 'admin-pw', 25000));
    }

    public function testInvokeEndsQuietlyWhenARelaunchIsAlreadyInProgress(): void
    {
        $gateway = self::createStub(RunnerGatewayInterface::class);
        $gateway->method('relaunchFromSave')->willReturn(false);

        $infos = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');
        $logger->method('info')->willReturnCallback(static function (string $message) use (&$infos): void {
            $infos[] = $message;
        });

        $handler = new ResumeRunJobHandler($gateway, $logger);
        $handler(new ResumeRunJob('sess-1', 'orchestrateur:volume', 'pw', 'admin-pw', 25000));

        self::assertSame(['runner.resume_job.started', 'runner.resume_job.already_in_progress'], $infos);
    }
}
