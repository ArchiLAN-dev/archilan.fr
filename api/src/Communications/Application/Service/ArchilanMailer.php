<?php

declare(strict_types=1);

namespace App\Communications\Application\Service;

use App\Communications\Application\Email\ArchilanEmail;
use App\Shared\Application\Support\EmailMask;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final readonly class ArchilanMailer
{
    /**
     * Seconds before each new attempt after a transient SMTP refusal (#1229): the relay answered
     * "421 Service not available" once and the mail of the day before was lost for a member.
     */
    private const array TRANSIENT_RETRY_DELAYS = [2, 5];

    public function __construct(
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        private string $mailerSender,
        private ClockInterface $clock,
    ) {
    }

    public function send(ArchilanEmail $email): bool
    {
        $toName = $email->toName() ?? $email->to();

        $message = new Email()
            ->from(new Address($this->mailerSender, 'ArchiLAN'))
            ->to(new Address($email->to(), $toName))
            ->subject($email->subject())
            ->text($email->textBody());

        if (null !== $email->htmlBody()) {
            $message->html($email->htmlBody());
        }

        $attempt = 0;
        while (true) {
            try {
                $this->mailer->send($message);

                return true;
            } catch (\Throwable $e) {
                $delay = self::TRANSIENT_RETRY_DELAYS[$attempt] ?? null;
                if (null !== $delay && self::isTransient($e)) {
                    $this->logger->warning('archilan_mailer.send_retry', [
                        'recipient' => EmailMask::mask($email->to()),
                        'subject' => $email->subject(),
                        'attempt' => $attempt + 1,
                        'error' => $e->getMessage(),
                    ]);
                    $this->clock->sleep($delay);
                    ++$attempt;
                    continue;
                }

                // Story 33.35: an address that cannot receive mail (a typo at sign-up, a domain without mail) is the
                // member's to fix, not ours - it stays out of the error tracker. Any other final refusal (spam
                // filter, policy, size) may well be ours, and stays an error.
                $this->logger->log(self::isRecipientRejected($e) ? LogLevel::WARNING : LogLevel::ERROR, 'archilan_mailer.send_failed', [
                    'recipient' => EmailMask::mask($email->to()),
                    'subject' => $email->subject(),
                    'error' => $e->getMessage(),
                ]);

                return false;
            }
        }
    }

    /**
     * A permanent refusal of the recipient's address itself: a 5xx reply carrying an RFC 3463 addressing status
     * (`5.1.x`: unknown mailbox, unknown domain, domain refusing all mail as with a null MX `5.1.10`). `5.1.7` and
     * `5.1.8` are about the sender, our setup, and stay errors; a `5.1.x` inside an IP or a version is no status.
     */
    private static function isRecipientRejected(\Throwable $e): bool
    {
        return $e instanceof UnexpectedResponseException
            && $e->getCode() >= 500 && $e->getCode() < 600
            && 1 === preg_match('/(?<![\d.])5\.1\.(?![78](?![\d.]))\d{1,3}(?![\d.])/', $e->getMessage());
    }

    /** An SMTP 4xx reply is a temporary refusal: worth another attempt. A 5xx or anything else is final. */
    private static function isTransient(\Throwable $e): bool
    {
        return $e instanceof UnexpectedResponseException && $e->getCode() >= 400 && $e->getCode() < 500;
    }
}
