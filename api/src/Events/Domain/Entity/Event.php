<?php

declare(strict_types=1);

namespace App\Events\Domain\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
final class Event
{
    /** Story 56.5: the default target leaves a fifth of the event for the rest (meals, sleep, ends of game). */
    public const float DEFAULT_TARGET_MARGIN = 0.2;
    public const int MAX_TARGET_HOURS = 2000;
    public const string STATUS_DRAFT = 'draft';
    public const string STATUS_PUBLISHED = 'published';
    public const string STATUS_IN_PROGRESS = 'in-progress';
    public const string STATUS_COMPLETED = 'completed';

    public const array PUBLIC_STATUSES = [
        self::STATUS_PUBLISHED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
    ];

    /** Story 45.3: the epic's ceiling of five partners also holds per event. */
    public const int MAX_PARTNERS = 5;
    public const int PARTNER_MENTION_MAX_LENGTH = 120;

    /** Story 53.4: the registrants-only practical information, in markdown. */
    public const int PRACTICAL_INFO_MAX_LENGTH = 10000;
    /** Story 47.5: a bare host name (no scheme, no port), lowercase, at least one dot. */
    public const string MEDIA_SERVER_HOST_PATTERN = '/^(?=.{4,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/';

    /**
     * @return list<string>
     */
    public static function supportedStatuses(): array
    {
        return [
            self::STATUS_DRAFT,
            self::STATUS_PUBLISHED,
            self::STATUS_IN_PROGRESS,
            self::STATUS_COMPLETED,
        ];
    }

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'string', length: 32)]
        private string $id,
        #[ORM\Column(type: 'string', length: 120)]
        private string $title,
        #[ORM\Column(type: 'text')]
        private string $description,
        #[ORM\Column(type: 'string', length: 20)]
        private string $status,
        #[ORM\Column(name: 'starts_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $startsAt,
        #[ORM\Column(name: 'ends_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $endsAt,
        #[ORM\Column(type: 'string', length: 160)]
        private string $venue,
        #[ORM\Column(type: 'integer')]
        private int $capacity,
        #[ORM\Column(name: 'registration_opens_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $registrationOpensAt,
        #[ORM\Column(name: 'registration_closes_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $registrationClosesAt,
        #[ORM\Column(name: 'is_public', type: 'boolean')]
        private bool $isPublic,
        #[ORM\Column(name: 'private_access_password_hash', type: 'string', length: 255, nullable: true)]
        private ?string $privateAccessPasswordHash,
        #[ORM\Column(name: 'game_selection_enabled', type: 'boolean')]
        private bool $gameSelectionEnabled,
        /** @var list<array{gameId: string}> */
        #[ORM\Column(name: 'game_selection_config', type: Types::JSON)]
        private array $gameSelectionConfig,
        #[ORM\Column(name: 'vod_url', type: 'string', length: 500, nullable: true)]
        private ?string $vodUrl,
        #[ORM\Column(name: 'recap_post_slug', type: 'string', length: 120, nullable: true)]
        private ?string $recapPostSlug,
        #[ORM\Column(name: 'created_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $createdAt,
        #[ORM\Column(name: 'updated_at', type: 'datetimetz_immutable')]
        private \DateTimeImmutable $updatedAt,
        #[ORM\Column(name: 'game_selection_max', type: 'integer', nullable: true)]
        private ?int $gameSelectionMaxPerRegistrant = null,
        #[ORM\Column(name: 'capacity_notification_sent_at', type: 'datetimetz_immutable', nullable: true)]
        private ?\DateTimeImmutable $capacityNotificationSentAt = null,
        #[ORM\Column(name: 'helloasso_form_slug', type: 'string', length: 120, nullable: true)]
        private ?string $helloassoFormSlug = null,
        #[ORM\Column(name: 'cover_image_url', type: 'string', length: 2048, nullable: true)]
        private ?string $coverImageUrl = null,
        /** @var list<mixed>|null */
        #[ORM\Column(name: 'photo_gallery', type: Types::JSON, nullable: true)]
        private ?array $photoGallery = null,
        #[ORM\Column(name: 'cover_image_key', type: 'string', length: 500, nullable: true)]
        private ?string $coverImageKey = null,
        /** @var list<mixed>|null Story 45.3: partner references, joined to the Content partners by id on read. */
        #[ORM\Column(name: 'partners', type: Types::JSON, nullable: true)]
        private ?array $partners = null,
        /** Story 3.15: the admin's pick for the home page; the command keeps at most one event featured. */
        #[ORM\Column(name: 'featured_on_home', type: 'boolean', options: ['default' => false])]
        private bool $featuredOnHome = false,
        /** Story 53.4: never public (it may hold the wifi or a door code); read by registrants and admins only. */
        #[ORM\Column(name: 'practical_info', type: 'text', nullable: true)]
        private ?string $practicalInfo = null,
        #[ORM\Column(name: 'practical_info_updated_at', type: 'datetimetz_immutable', nullable: true)]
        private ?\DateTimeImmutable $practicalInfoUpdatedAt = null,
        /** Story 53.8: the registrants get a mail the day before; the admin can switch it off for an event. */
        #[ORM\Column(name: 'eve_reminder_enabled', type: 'boolean', options: ['default' => true])]
        private bool $eveReminderEnabled = true,
        /** Story 47.5: the LAN media server (MediaMTX) the players publish to; null = no local broadcasting. */
        #[ORM\Column(name: 'media_server_host', type: 'string', length: 253, nullable: true)]
        private ?string $mediaServerHost = null,
        /** Story 56.5: how long a world should last at this event, in hours; null = the event's length minus 20 %. */
        #[ORM\Column(name: 'target_hours', type: 'integer', nullable: true)]
        private ?int $targetHours = null,
        /** Story 57.3: the registrants propose games for the evening and vote for them. */
        #[ORM\Column(name: 'game_vote_enabled', type: 'boolean', options: ['default' => false])]
        private bool $gameVoteEnabled = false,
        /** Story 57.3: when proposals and votes close; set whenever the vote is on. */
        #[ORM\Column(name: 'game_vote_closes_at', type: 'datetimetz_immutable', nullable: true)]
        private ?\DateTimeImmutable $gameVoteClosesAt = null,
        /** Story 57.5: when the admin closed the vote by hand, before its date. */
        #[ORM\Column(name: 'game_vote_closed_at', type: 'datetimetz_immutable', nullable: true)]
        private ?\DateTimeImmutable $gameVoteClosedAt = null,
        /** Story 57.5: when the games of the evening were first announced to the registrants (the e-mail goes once). */
        #[ORM\Column(name: 'game_vote_announced_at', type: 'datetimetz_immutable', nullable: true)]
        private ?\DateTimeImmutable $gameVoteAnnouncedAt = null,
        /** Story 57.6: the admin closed the proposals; the registrants still vote on the list. */
        #[ORM\Column(name: 'game_proposals_closed_at', type: 'datetimetz_immutable', nullable: true)]
        private ?\DateTimeImmutable $gameProposalsClosedAt = null,
    ) {
    }

    /**
     * @param list<string|array{source: string, url?: string, key?: string}>|null $photoGallery
     */
    public static function draft(
        string $title,
        string $description,
        \DateTimeImmutable $startsAt,
        \DateTimeImmutable $endsAt,
        string $venue,
        int $capacity,
        \DateTimeImmutable $registrationOpensAt,
        \DateTimeImmutable $registrationClosesAt,
        bool $isPublic,
        \DateTimeImmutable $now,
        ?string $coverImageUrl = null,
        ?array $photoGallery = null,
    ): self {
        return new self(
            bin2hex(random_bytes(16)),
            trim($title),
            trim($description),
            self::STATUS_DRAFT,
            $startsAt,
            $endsAt,
            trim($venue),
            $capacity,
            $registrationOpensAt,
            $registrationClosesAt,
            $isPublic,
            null,
            false,
            [],
            null,
            null,
            $now,
            $now,
            coverImageUrl: self::nullableTrim($coverImageUrl),
            photoGallery: self::normalizePhotoGallery($photoGallery),
        );
    }

    /**
     * @param list<string|array{source: string, url?: string, key?: string}>|null $photoGallery
     */
    public function updateDetails(
        string $title,
        string $description,
        \DateTimeImmutable $startsAt,
        \DateTimeImmutable $endsAt,
        string $venue,
        int $capacity,
        \DateTimeImmutable $registrationOpensAt,
        \DateTimeImmutable $registrationClosesAt,
        bool $isPublic,
        \DateTimeImmutable $now,
        ?string $coverImageUrl = null,
        ?array $photoGallery = null,
    ): void {
        $this->title = trim($title);
        $this->description = trim($description);
        $this->startsAt = $startsAt;
        $this->endsAt = $endsAt;
        $this->venue = trim($venue);
        $this->capacity = $capacity;
        $this->registrationOpensAt = $registrationOpensAt;
        $this->registrationClosesAt = $registrationClosesAt;
        $this->isPublic = $isPublic;
        $this->coverImageUrl = self::nullableTrim($coverImageUrl);
        $this->photoGallery = self::normalizePhotoGallery($photoGallery);
        $this->updatedAt = $now;
    }

    public function transitionTo(string $targetStatus, \DateTimeImmutable $now): void
    {
        if (!in_array($targetStatus, self::supportedStatuses(), true)) {
            throw new \DomainException('Unsupported event status.');
        }

        if ($targetStatus === $this->status) {
            return;
        }

        $allowedTransitions = [
            self::STATUS_DRAFT => [self::STATUS_PUBLISHED],
            self::STATUS_PUBLISHED => [self::STATUS_DRAFT, self::STATUS_IN_PROGRESS],
            self::STATUS_IN_PROGRESS => [self::STATUS_PUBLISHED, self::STATUS_COMPLETED],
            self::STATUS_COMPLETED => [self::STATUS_PUBLISHED],
        ];

        if (!in_array($targetStatus, $allowedTransitions[$this->status] ?? [], true)) {
            throw new \DomainException(sprintf('Cannot transition event from %s to %s.', $this->status, $targetStatus));
        }

        $this->status = $targetStatus;
        // Story 3.15: an unpublished event leaves the home page; republishing it does not bring it back.
        if (self::STATUS_DRAFT === $targetStatus) {
            $this->featuredOnHome = false;
        }
        $this->updatedAt = $now;
    }

    public function isVisiblePublicly(): bool
    {
        return in_array($this->status, self::PUBLIC_STATUSES, true);
    }

    /** Story 3.15: only a public event can be featured on the home page; a draft has nothing to show yet. */
    public function featureOnHome(\DateTimeImmutable $now): void
    {
        if (!$this->isVisiblePublicly()) {
            throw new \DomainException('event_featured_not_public');
        }

        $this->featuredOnHome = true;
        $this->updatedAt = $now;
    }

    public function removeFromHome(\DateTimeImmutable $now): void
    {
        $this->featuredOnHome = false;
        $this->updatedAt = $now;
    }

    public function isFeaturedOnHome(): bool
    {
        return $this->featuredOnHome;
    }

    public function configurePrivateAccessPassword(string $passwordHash, \DateTimeImmutable $now): void
    {
        // Application layer already validates isPublic; guard enforces the domain invariant directly.
        if ($this->isPublic) {
            throw new \DomainException('Private access password can only be configured on private events.');
        }

        $this->privateAccessPasswordHash = $passwordHash;
        $this->updatedAt = $now;
    }

    public function hasPrivateAccessPassword(): bool
    {
        return null !== $this->privateAccessPasswordHash;
    }

    public function verifyPrivateAccessPassword(string $password): bool
    {
        if (null === $this->privateAccessPasswordHash) {
            return false;
        }

        return password_verify($password, $this->privateAccessPasswordHash);
    }

    public function isAtCapacity(int $confirmedCount): bool
    {
        return $confirmedCount >= $this->capacity;
    }

    public function isCapacityNotificationSent(): bool
    {
        return null !== $this->capacityNotificationSentAt;
    }

    public function markCapacityNotificationSent(\DateTimeImmutable $now): void
    {
        $this->capacityNotificationSentAt = $now;
        $this->updatedAt = $now;
    }

    public function getHelloassoFormSlug(): ?string
    {
        return $this->helloassoFormSlug;
    }

    public function linkHelloassoForm(?string $slug, \DateTimeImmutable $now): void
    {
        $this->helloassoFormSlug = self::nullableTrim($slug);
        $this->updatedAt = $now;
    }

    /**
     * Story 53.4: blank text removes the information. The date moves only when the text changes, so saving the rest of
     * the event does not make the registrants believe something new was written.
     */
    public function writePracticalInfo(?string $markdown, \DateTimeImmutable $now): void
    {
        $markdown = self::nullableTrim($markdown);
        if (null !== $markdown && mb_strlen($markdown) > self::PRACTICAL_INFO_MAX_LENGTH) {
            throw new \DomainException('event_practical_info_too_long');
        }

        if ($markdown === $this->practicalInfo) {
            return;
        }

        $this->practicalInfo = $markdown;
        $this->practicalInfoUpdatedAt = null === $markdown ? null : $now;
        $this->updatedAt = $now;
    }

    /** Story 53.8: whether the registrants get the mail of the day before. */
    public function switchEveReminder(bool $enabled, \DateTimeImmutable $now): void
    {
        if ($enabled === $this->eveReminderEnabled) {
            return;
        }
        $this->eveReminderEnabled = $enabled;
        $this->updatedAt = $now;
    }

    public function isEveReminderEnabled(): bool
    {
        return $this->eveReminderEnabled;
    }

    public static function isValidMediaServerHost(string $host): bool
    {
        return 1 === preg_match(self::MEDIA_SERVER_HOST_PATTERN, $host);
    }

    /** Story 47.5: where the players send their screen on the LAN; blank or null switches local broadcasting off. */
    public function pointMediaServer(?string $host, \DateTimeImmutable $now): void
    {
        $host = null === $host ? null : strtolower(trim($host));
        if ('' === $host) {
            $host = null;
        }
        if (null !== $host && !self::isValidMediaServerHost($host)) {
            throw new \DomainException('event_media_server_invalid');
        }
        if ($host === $this->mediaServerHost) {
            return;
        }
        $this->mediaServerHost = $host;
        $this->updatedAt = $now;
    }

    /** Story 56.5: the target a world is measured against; null or 0 goes back to the default. */
    public function aimFor(?int $hours, \DateTimeImmutable $now): void
    {
        $hours = null === $hours || $hours <= 0 ? null : $hours;
        if (null !== $hours && $hours > self::MAX_TARGET_HOURS) {
            throw new \DomainException('event_target_hours_invalid');
        }
        if ($hours === $this->targetHours) {
            return;
        }
        $this->targetHours = $hours;
        $this->updatedAt = $now;
    }

    /** The target the admin set, null when the default applies. */
    public function getTargetHours(): ?int
    {
        return $this->targetHours;
    }

    /** Story 56.5: the target in hours, the admin's or the event's length minus 20 %; null for an event of no length. */
    public function targetHours(): ?float
    {
        if (null !== $this->targetHours) {
            return (float) $this->targetHours;
        }
        $hours = ($this->endsAt->getTimestamp() - $this->startsAt->getTimestamp()) / 3600;

        return $hours > 0 ? $hours * (1 - self::DEFAULT_TARGET_MARGIN) : null;
    }

    public function getMediaServerHost(): ?string
    {
        return $this->mediaServerHost;
    }

    public function getPracticalInfo(): ?string
    {
        return $this->practicalInfo;
    }

    public function getPracticalInfoUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->practicalInfoUpdatedAt;
    }

    public function getCoverImageUrl(): ?string
    {
        return $this->coverImageUrl;
    }

    public function getCoverImageKey(): ?string
    {
        return $this->coverImageKey;
    }

    public function attachCoverImage(string $key, \DateTimeImmutable $now): void
    {
        $this->coverImageKey = $key;
        $this->updatedAt = $now;
    }

    public function clearCoverImageKey(?\DateTimeImmutable $now = null): void
    {
        $this->coverImageKey = null;
        if (null !== $now) {
            $this->updatedAt = $now;
        }
    }

    /**
     * @return list<array{source: string, url?: string, key?: string}>
     */
    public function getPhotoGallery(): array
    {
        /** @var list<array{source: string, url?: string, key?: string}> $result */
        $result = [];
        foreach ($this->photoGallery ?? [] as $rawItem) {
            if (is_string($rawItem) && '' !== $rawItem) {
                $result[] = ['source' => 'url', 'url' => $rawItem];
                continue;
            }
            if (!is_array($rawItem)) {
                continue;
            }
            $source = $rawItem['source'] ?? null;
            if (!is_string($source) || '' === $source) {
                continue;
            }
            /** @var array{source: string, url?: string, key?: string} $entry */
            $entry = ['source' => $source];
            $url = $rawItem['url'] ?? null;
            if (is_string($url) && '' !== $url) {
                $entry['url'] = $url;
            }
            $key = $rawItem['key'] ?? null;
            if (is_string($key) && '' !== $key) {
                $entry['key'] = $key;
            }
            $result[] = $entry;
        }

        return $result;
    }

    public function getPhotoGalleryCount(): int
    {
        return count($this->getPhotoGallery());
    }

    public function appendGalleryUpload(string $key): void
    {
        $gallery = $this->getPhotoGallery();
        $gallery[] = ['source' => 'upload', 'key' => $key];
        $this->photoGallery = $gallery;
    }

    public function removeGalleryItem(int $index): bool
    {
        $gallery = $this->getPhotoGallery();
        if ($index < 0 || $index >= count($gallery)) {
            return false;
        }
        array_splice($gallery, $index, 1);
        $this->photoGallery = [] === $gallery ? null : $gallery;

        return true;
    }

    /**
     * @param list<array{gameId: string}> $config
     */
    public function configureGameSelection(bool $enabled, array $config, \DateTimeImmutable $now, ?int $maxPerRegistrant = null): void
    {
        $this->gameSelectionEnabled = $enabled;
        $this->gameSelectionConfig = $config;
        $this->gameSelectionMaxPerRegistrant = $maxPerRegistrant;
        $this->updatedAt = $now;
    }

    public function isGameSelectionEnabled(): bool
    {
        return $this->gameSelectionEnabled;
    }

    /**
     * Story 57.3: the registrants propose games and vote for them, until `closesAt` (by default the day before the
     * event starts; never after it starts). Independent of the Archipelago selection: an event may have both.
     *
     * @throws \DomainException game_vote_closes_after_start
     */
    public function configureGameVote(bool $enabled, ?\DateTimeImmutable $closesAt, \DateTimeImmutable $now): void
    {
        if ($enabled) {
            $closesAt ??= $this->gameVoteClosesAt ?? $this->startsAt->modify('-1 day');
            if ($closesAt > $this->startsAt) {
                throw new \DomainException('game_vote_closes_after_start');
            }
            // A new closing date, later than the manual close, opens the vote again; saving the same one does not.
            $changed = null === $this->gameVoteClosesAt || $closesAt->getTimestamp() !== $this->gameVoteClosesAt->getTimestamp();
            if ($changed && null !== $this->gameVoteClosedAt && $closesAt > $this->gameVoteClosedAt) {
                $this->gameVoteClosedAt = null;
            }
            $this->gameVoteClosesAt = $closesAt;
        }
        $this->gameVoteEnabled = $enabled;
        $this->updatedAt = $now;
    }

    public function isGameVoteEnabled(): bool
    {
        return $this->gameVoteEnabled;
    }

    public function getGameVoteClosesAt(): ?\DateTimeImmutable
    {
        return $this->gameVoteEnabled ? $this->gameVoteClosesAt : null;
    }

    /** Story 57.3: proposals and votes are taken until the closing time; story 57.5: or until the admin closes it. */
    public function isGameVoteOpen(\DateTimeImmutable $now): bool
    {
        return $this->gameVoteEnabled && null === $this->gameVoteClosedAt && null !== $this->gameVoteClosesAt && $now < $this->gameVoteClosesAt;
    }

    /** Story 57.6: new games are taken while the vote is open and the admin did not close the proposals. */
    public function areGameProposalsOpen(\DateTimeImmutable $now): bool
    {
        return $this->isGameVoteOpen($now) && null === $this->gameProposalsClosedAt;
    }

    /** Story 57.6: the admin closes the proposals (the vote goes on) or opens them again. */
    public function closeGameProposals(bool $closed, \DateTimeImmutable $now): void
    {
        if ($closed === (null !== $this->gameProposalsClosedAt)) {
            return;
        }
        $this->gameProposalsClosedAt = $closed ? $now : null;
        $this->updatedAt = $now;
    }

    public function areGameProposalsClosedByAdmin(): bool
    {
        return null !== $this->gameProposalsClosedAt;
    }

    /** Story 57.5: the admin closes the vote before its date; closing a closed vote changes nothing. */
    public function closeGameVote(\DateTimeImmutable $now): void
    {
        if (!$this->isGameVoteOpen($now)) {
            return;
        }
        $this->gameVoteClosedAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Story 57.5: records the announcement of the games; true the first time only (the e-mail goes then, the later
     * changes are told by a notification).
     */
    public function announceGames(\DateTimeImmutable $now): bool
    {
        if (null !== $this->gameVoteAnnouncedAt) {
            return false;
        }
        $this->gameVoteAnnouncedAt = $now;

        return true;
    }

    public function getGameSelectionMaxPerRegistrant(): ?int
    {
        return $this->gameSelectionMaxPerRegistrant;
    }

    /**
     * @return list<array{gameId: string}>
     */
    public function getGameSelectionConfig(): array
    {
        return $this->gameSelectionConfig;
    }

    public function attachRecap(?string $vodUrl, ?string $recapPostSlug, \DateTimeImmutable $now): void
    {
        if (self::STATUS_COMPLETED !== $this->status) {
            throw new \DomainException('Recap can only be attached to completed events.');
        }

        $this->vodUrl = $vodUrl;
        $this->recapPostSlug = $recapPostSlug;
        $this->updatedAt = $now;
    }

    /**
     * Story 45.3: the partners thanked on this event, in the admin's order. A reference only: a partner hidden or
     * deleted on the Content side simply drops out at display.
     *
     * @param list<array{partnerId: string, mention: string|null}> $partners
     */
    public function choosePartners(array $partners, \DateTimeImmutable $now): void
    {
        if (count($partners) > self::MAX_PARTNERS) {
            throw new \DomainException('event_partners_too_many');
        }

        $normalized = [];
        $seen = [];
        foreach ($partners as $partner) {
            $partnerId = trim($partner['partnerId']);
            if (1 !== preg_match('/^[a-f0-9]{32}$/', $partnerId)) {
                throw new \DomainException('event_partner_id_invalid');
            }
            if (isset($seen[$partnerId])) {
                throw new \DomainException('event_partner_duplicate');
            }
            $seen[$partnerId] = true;

            $mention = self::nullableTrim($partner['mention']);
            if (null !== $mention && mb_strlen($mention) > self::PARTNER_MENTION_MAX_LENGTH) {
                throw new \DomainException('event_partner_mention_too_long');
            }

            $normalized[] = ['partnerId' => $partnerId, 'mention' => $mention];
        }

        $this->partners = [] === $normalized ? null : $normalized;
        $this->updatedAt = $now;
    }

    /**
     * @return list<array{partnerId: string, mention: string|null}>
     */
    public function getPartners(): array
    {
        $result = [];
        foreach ($this->partners ?? [] as $raw) {
            if (!is_array($raw) || !is_string($raw['partnerId'] ?? null)) {
                continue;
            }
            $mention = $raw['mention'] ?? null;
            $result[] = ['partnerId' => $raw['partnerId'], 'mention' => is_string($mention) ? $mention : null];
        }

        return $result;
    }

    public function getVodUrl(): ?string
    {
        return $this->vodUrl;
    }

    public function getRecapPostSlug(): ?string
    {
        return $this->recapPostSlug;
    }

    public function hasRecap(): bool
    {
        return null !== $this->vodUrl || null !== $this->recapPostSlug;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getStartsAt(): \DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): \DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function getVenue(): string
    {
        return $this->venue;
    }

    public function getCapacity(): int
    {
        return $this->capacity;
    }

    public function getRegistrationOpensAt(): \DateTimeImmutable
    {
        return $this->registrationOpensAt;
    }

    public function getRegistrationClosesAt(): \DateTimeImmutable
    {
        return $this->registrationClosesAt;
    }

    public function isPublic(): bool
    {
        return $this->isPublic;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private static function nullableTrim(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }

        $trimmed = trim($value);

        return '' === $trimmed ? null : $trimmed;
    }

    /**
     * @param list<string|array{source: string, url?: string, key?: string}>|null $items
     *
     * @return list<array{source: string, url?: string, key?: string}>|null
     */
    private static function normalizePhotoGallery(?array $items): ?array
    {
        if (null === $items) {
            return null;
        }

        $normalized = [];
        foreach ($items as $item) {
            if (is_string($item)) {
                $trimmed = trim($item);
                if ('' !== $trimmed) {
                    $normalized[] = ['source' => 'url', 'url' => $trimmed];
                }
                continue;
            }

            if ('upload' === $item['source'] && isset($item['key']) && '' !== trim($item['key'])) {
                $normalized[] = ['source' => 'upload', 'key' => trim($item['key'])];
                continue;
            }

            if ('url' === $item['source'] && isset($item['url']) && '' !== trim($item['url'])) {
                $normalized[] = ['source' => 'url', 'url' => trim($item['url'])];
            }
        }

        return [] === $normalized ? null : $normalized;
    }
}
