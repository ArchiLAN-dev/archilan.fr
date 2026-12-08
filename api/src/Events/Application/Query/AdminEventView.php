<?php

declare(strict_types=1);

namespace App\Events\Application\Query;

/**
 * Admin-facing read view of an {@see \App\Events\Domain\Entity\Event}. Produced by {@see AdminEventDrafts}
 * (list/get, and embedded as the `event` of its create/update/transition/configurePrivateAccess outcomes) and
 * returned by the event cover-image / gallery upload commands after they re-derive the media URLs; the admin
 * controllers serialize it verbatim as the `data` payload.
 */
final readonly class AdminEventView
{
    /**
     * @param list<string> $photoGallery
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $description,
        public string $status,
        public string $startsAt,
        public string $endsAt,
        public string $venue,
        public int $capacity,
        public int $confirmedRegistrations,
        public bool $isAtCapacity,
        public string $registrationOpensAt,
        public string $registrationClosesAt,
        public bool $isPublic,
        public string $visibility,
        public bool $hasPrivateAccessPassword,
        public bool $gameSelectionEnabled,
        public ?string $vodUrl,
        public ?string $recapPostSlug,
        public bool $hasRecap,
        public ?string $helloassoFormSlug,
        public ?string $coverImageUrl,
        public ?string $coverImageKey,
        public array $photoGallery,
        public string $createdAt,
        public string $updatedAt,
        public bool $featuredOnHome,
        /** Story 53.4: shown to the registrants only, never in a public payload. */
        public ?string $practicalInfo,
        public ?string $practicalInfoUpdatedAt,
        /** Story 53.8: the registrants get a mail the day before. */
        public bool $eveReminderEnabled = true,
        /** Story 47.5: the LAN media server the players publish to, null when local broadcasting is off. */
        public ?string $mediaServerHost = null,
        /** Story 56.5: the target the admin set (null = default) and the one that applies. */
        public ?int $targetHours = null,
        public ?float $effectiveTargetHours = null,
        /** Story 57.3: the vote on the games and when it ends (null while the vote is off). */
        public bool $gameVoteEnabled = false,
        public ?string $gameVoteClosesAt = null,
    ) {
    }
}
