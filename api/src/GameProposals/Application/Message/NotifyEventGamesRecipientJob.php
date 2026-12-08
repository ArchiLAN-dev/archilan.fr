<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Message;

use App\Communications\Application\Message\EventGamesSelectedMessage;

/** Story 57.5: one registrant told the games of the evening: the bell (and devices), then the e-mail the first time. */
final readonly class NotifyEventGamesRecipientJob
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public string $userId,
        public string $type,
        public array $payload,
        public ?EventGamesSelectedMessage $mail,
    ) {
    }
}
