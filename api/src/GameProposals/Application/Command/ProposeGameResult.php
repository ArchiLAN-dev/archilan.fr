<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Command;

/** Story 57.3: the proposal of that game for the event, new or already there (then `created` is false). */
final readonly class ProposeGameResult
{
    public function __construct(
        public string $proposalId,
        public bool $created,
    ) {
    }
}
