<?php

declare(strict_types=1);

namespace App\Surveys\Application\Message;

use App\Communications\Application\Message\SurveyNoticeMessage;

/**
 * Story 51.7: one member told that a survey opened, or reminded. A community survey may speak to every account: one job
 * per recipient keeps the pass short, and a failing send is retried on its own instead of stopping the others.
 */
final readonly class NotifySurveyRecipientJob
{
    /**
     * @param array<string, mixed>     $payload the notification's payload
     * @param SurveyNoticeMessage|null $mail    the e-mail, when the survey sends some and the member has a verified address
     */
    public function __construct(
        public string $userId,
        public string $type,
        public array $payload,
        public ?SurveyNoticeMessage $mail,
    ) {
    }
}
