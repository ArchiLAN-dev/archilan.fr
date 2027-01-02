<?php

declare(strict_types=1);

namespace App\Tests\Unit\Communications;

use App\Communications\Application\Email\ArchilanEmail;
use App\Communications\Application\Service\ArchilanMailer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * #1229: the SMTP relay refused a mail once with "421 Service not available" and the member never got it. A 4xx
 * reply is retried twice, a few seconds apart; a 5xx or any other failure is final.
 */
final class ArchilanMailerTest extends TestCase
{
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-27T10:00:00+00:00');
    }

    public function testATransientRefusalIsRetriedUntilTheMailLeaves(): void
    {
        $mailer = new ScriptedMailer([self::smtp(421), null]);

        self::assertTrue($this->archilanMailer($mailer)->send(new PlainTestEmail()));
        self::assertSame(2, $mailer->attempts);
        self::assertEquals(new \DateTimeImmutable('2026-11-27T10:00:02+00:00'), $this->clock->now());
    }

    public function testATransientRefusalThatLastsGivesUpAfterTwoRetries(): void
    {
        $mailer = new ScriptedMailer([self::smtp(421), self::smtp(421), self::smtp(421), null]);

        self::assertFalse($this->archilanMailer($mailer)->send(new PlainTestEmail()));
        self::assertSame(3, $mailer->attempts);
        self::assertEquals(new \DateTimeImmutable('2026-11-27T10:00:07+00:00'), $this->clock->now());
    }

    public function testAFinalRefusalIsNotRetried(): void
    {
        $mailer = new ScriptedMailer([self::smtp(550), null]);

        self::assertFalse($this->archilanMailer($mailer)->send(new PlainTestEmail()));
        self::assertSame(1, $mailer->attempts);
    }

    public function testAnotherFailureIsNotRetried(): void
    {
        $mailer = new ScriptedMailer([new \RuntimeException('boom'), null]);

        self::assertFalse($this->archilanMailer($mailer)->send(new PlainTestEmail()));
        self::assertSame(1, $mailer->attempts);
    }

    /** Story 33.35: a domain refusing all mail (here the real `gmail.fr` reply) is the member's typo, a warning. */
    public function testARecipientAddressRefusedForGoodIsAWarning(): void
    {
        $refusal = new UnexpectedResponseException('Expected response code "250/251/252" but got code "556", with message "556 5.1.10 <[email]>: Recipient address rejected: Domain gmail.fr does not accept mail (nullMX)".', 556);

        self::assertSame([LogLevel::WARNING], $this->failureLevels($refusal));
    }

    public function testAnyOtherFinalRefusalStaysAnError(): void
    {
        // A spam filter answers 5xx too, with a 5.7.x status: that one may be about us.
        $spam = new UnexpectedResponseException('Expected response code "250" but got code "550", with message "550 5.7.1 Message rejected as spam".', 550);

        self::assertSame([LogLevel::ERROR], $this->failureLevels($spam));
        self::assertSame([LogLevel::ERROR], $this->failureLevels(new \RuntimeException('boom')));
    }

    /** @return iterable<string, array{string}> */
    public static function notTheRecipient(): iterable
    {
        yield 'bad sender mailbox' => ['553 5.1.7 <noreply@archilan.fr>: Sender address rejected'];
        yield 'bad sender system' => ['553 5.1.8 <noreply@archilan.fr>: Sender address rejected: Domain not found'];
        yield 'an IP holding 5.1.20' => ['554 5.7.1 Client host [10.5.1.20] blocked'];
    }

    #[DataProvider('notTheRecipient')]
    public function testARefusalThatIsNotAboutTheRecipientStaysAnError(string $reply): void
    {
        // Story 33.35 review: a broken sender on our side must reach the error tracker.
        $refusal = new UnexpectedResponseException(sprintf('Expected response code "250" but got code "%d", with message "%s".', (int) $reply, $reply), (int) $reply);

        self::assertSame([LogLevel::ERROR], $this->failureLevels($refusal));
    }

    public function testAnUnknownRecipientMailboxIsAWarning(): void
    {
        $refusal = new UnexpectedResponseException('Expected response code "250" but got code "550", with message "550 5.1.1 <x@example.com>: Recipient address rejected: User unknown".', 550);

        self::assertSame([LogLevel::WARNING], $this->failureLevels($refusal));
    }

    /** @return list<mixed> the level of each `archilan_mailer.send_failed` record */
    private function failureLevels(\Throwable $failure): array
    {
        $levels = [];
        $logger = self::createStub(LoggerInterface::class);
        $logger->method('log')->willReturnCallback(static function (mixed $level, string|\Stringable $message) use (&$levels): void {
            if ('archilan_mailer.send_failed' === (string) $message) {
                $levels[] = $level;
            }
        });

        new ArchilanMailer(new ScriptedMailer([$failure]), $logger, 'noreply@archilan.fr', $this->clock)->send(new PlainTestEmail());

        return $levels;
    }

    private function archilanMailer(MailerInterface $mailer): ArchilanMailer
    {
        return new ArchilanMailer($mailer, new NullLogger(), 'noreply@archilan.fr', $this->clock);
    }

    private static function smtp(int $code): UnexpectedResponseException
    {
        return new UnexpectedResponseException(sprintf('Expected response code "250" but got code "%d".', $code), $code);
    }
}

final class ScriptedMailer implements MailerInterface
{
    public int $attempts = 0;

    /**
     * @param list<\Throwable|null> $outcomes one per attempt: the failure to throw, or null for a sent mail
     */
    public function __construct(private array $outcomes)
    {
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): void
    {
        $outcome = $this->outcomes[$this->attempts] ?? null;
        ++$this->attempts;
        if (null !== $outcome) {
            throw $outcome;
        }
    }
}

final class PlainTestEmail extends ArchilanEmail
{
    public function to(): string
    {
        return 'alice@example.org';
    }

    public function toName(): string
    {
        return 'Alice';
    }

    public function subject(): string
    {
        return 'Test';
    }

    public function textBody(): string
    {
        return 'Bonjour';
    }
}
