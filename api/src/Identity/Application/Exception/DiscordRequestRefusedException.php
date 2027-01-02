<?php

declare(strict_types=1);

namespace App\Identity\Application\Exception;

/**
 * Story 33.35: Discord refused the bot's request for good, for a reason on the member's side - 403 (the role sits above
 * the bot's own, or the member owns the server), 404 Unknown Member. Asking again changes nothing, unlike a 429 or a
 * 5xx. A rejected token or an unknown role or server is our configuration: a plain error.
 */
final class DiscordRequestRefusedException extends \RuntimeException
{
    public function __construct(
        public readonly int $statusCode,
        string $operation,
    ) {
        parent::__construct(sprintf('Discord Bot API failed to %s: expected 204, got %d.', $operation, $statusCode));
    }
}
