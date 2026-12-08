<?php

declare(strict_types=1);

namespace App\GameProposals\Application\Handler;

use App\Community\Application\Support\Notifier;
use App\GameProposals\Application\Message\NotifyEventGamesRecipientJob;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler]
final readonly class NotifyEventGamesRecipientJobHandler
{
    public function __construct(
        private Notifier $notifier,
        private MessageBusInterface $messageBus,
    ) {
    }

    public function __invoke(NotifyEventGamesRecipientJob $job): void
    {
        $this->notifier->notify($job->userId, $job->type, $job->payload);
        if (null !== $job->mail) {
            $this->messageBus->dispatch($job->mail);
        }
    }
}
