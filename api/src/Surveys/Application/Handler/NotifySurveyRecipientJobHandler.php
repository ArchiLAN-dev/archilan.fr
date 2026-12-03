<?php

declare(strict_types=1);

namespace App\Surveys\Application\Handler;

use App\Community\Application\Support\Notifier;
use App\Surveys\Application\Message\NotifySurveyRecipientJob;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/** Story 51.7: the bell (and the devices, by the member's preferences), then the e-mail when there is one. */
#[AsMessageHandler]
final readonly class NotifySurveyRecipientJobHandler
{
    public function __construct(
        private Notifier $notifier,
        private MessageBusInterface $messageBus,
    ) {
    }

    public function __invoke(NotifySurveyRecipientJob $job): void
    {
        $this->notifier->notify($job->userId, $job->type, $job->payload);
        if (null !== $job->mail) {
            $this->messageBus->dispatch($job->mail);
        }
    }
}
