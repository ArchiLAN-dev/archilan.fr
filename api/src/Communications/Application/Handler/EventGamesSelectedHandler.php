<?php

declare(strict_types=1);

namespace App\Communications\Application\Handler;

use App\Communications\Application\Email\EventGamesSelectedEmail;
use App\Communications\Application\Message\EventGamesSelectedMessage;
use App\Communications\Application\Service\ArchilanMailer;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class EventGamesSelectedHandler
{
    public function __construct(
        private ArchilanMailer $mailer,
        private string $siteUrl = '',
    ) {
    }

    public function __invoke(EventGamesSelectedMessage $message): void
    {
        $this->mailer->send(new EventGamesSelectedEmail(
            $message->userEmail,
            $message->userDisplayName,
            $message->eventTitle,
            $message->startsAt,
            $message->games,
            $message->eventUrl,
            $this->siteUrl,
        ));
    }
}
