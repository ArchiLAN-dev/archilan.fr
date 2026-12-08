<?php

declare(strict_types=1);

namespace App\Events\Application\Query;

use App\Events\Domain\Entity\Event;
use App\Events\Domain\Repository\EventRepositoryInterface;
use App\Payments\Application\Support\HelloAssoConfig;
use App\Registrations\Application\Query\RegistrationCounter;
use App\Shared\Application\Support\PublicMediaUrlResolver;
use Psr\Clock\ClockInterface;

final readonly class PublicEventCatalog
{
    public function __construct(
        private EventRepositoryInterface $eventRepository,
        private RegistrationCounter $registrationCounter,
        private HelloAssoConfig $helloAssoConfig,
        private PublicMediaUrlResolver $publicMedia,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<array{id: string, title: string, description: string, status: string, startsAt: string, endsAt: string, venue: string, capacity: int, confirmedRegistrations: int, registrationOpensAt: string, registrationClosesAt: string, isPublic: bool, hasPrivateAccessPassword: bool, vodUrl: string|null, recapPostSlug: string|null, hasRecap: bool, checkoutEmbedUrl: string|null, checkoutUnavailable: bool, partners: list<array{partnerId: string, mention: string|null}>, featuredOnHome: bool, gameVote: array{closesAt: string, open: bool}|null}>
     */
    public function list(): array
    {
        $events = $this->eventRepository->findByStatuses(Event::PUBLIC_STATUSES);

        return array_map(fn (Event $event): array => [
            ...$this->payload($event),
        ], $events);
    }

    /**
     * @return array{id: string, title: string, description: string, status: string, startsAt: string, endsAt: string, venue: string, capacity: int, confirmedRegistrations: int, registrationOpensAt: string, registrationClosesAt: string, isPublic: bool, hasPrivateAccessPassword: bool, vodUrl: string|null, recapPostSlug: string|null, hasRecap: bool, checkoutEmbedUrl: string|null, checkoutUnavailable: bool, partners: list<array{partnerId: string, mention: string|null}>, featuredOnHome: bool, gameVote: array{closesAt: string, open: bool}|null}|null
     */
    public function get(string $eventId): ?array
    {
        $event = $this->eventRepository->findById($eventId);
        if (null === $event) {
            return null;
        }

        if (!$event->isVisiblePublicly()) {
            return null;
        }

        return $this->payload($event);
    }

    /**
     * @return array{id: string, title: string, description: string, status: string, startsAt: string, endsAt: string, venue: string, capacity: int, confirmedRegistrations: int, registrationOpensAt: string, registrationClosesAt: string, isPublic: bool, hasPrivateAccessPassword: bool, vodUrl: string|null, recapPostSlug: string|null, hasRecap: bool, checkoutEmbedUrl: string|null, checkoutUnavailable: bool, partners: list<array{partnerId: string, mention: string|null}>, featuredOnHome: bool, gameVote: array{closesAt: string, open: bool}|null}
     */
    private function payload(Event $event): array
    {
        $confirmedCount = $this->registrationCounter->countConfirmed($event->getId());
        $checkoutEmbedUrl = $this->buildCheckoutEmbedUrl($event, $confirmedCount);

        return [
            'id' => $event->getId(),
            'title' => $event->getTitle(),
            'description' => $event->getDescription(),
            'status' => $event->getStatus(),
            'startsAt' => $event->getStartsAt()->format(\DateTimeInterface::ATOM),
            'endsAt' => $event->getEndsAt()->format(\DateTimeInterface::ATOM),
            'venue' => $event->getVenue(),
            'capacity' => $event->getCapacity(),
            'confirmedRegistrations' => $confirmedCount,
            'registrationOpensAt' => $event->getRegistrationOpensAt()->format(\DateTimeInterface::ATOM),
            'registrationClosesAt' => $event->getRegistrationClosesAt()->format(\DateTimeInterface::ATOM),
            'isPublic' => $event->isPublic(),
            'hasPrivateAccessPassword' => $event->hasPrivateAccessPassword(),
            'vodUrl' => $event->getVodUrl(),
            'recapPostSlug' => $event->getRecapPostSlug(),
            'hasRecap' => $event->hasRecap(),
            'coverImageUrl' => $this->resolveCoverImageUrl($event),
            'photoGallery' => $this->resolvePhotoGallery($event),
            'checkoutEmbedUrl' => $checkoutEmbedUrl,
            'checkoutUnavailable' => $this->isCheckoutUnavailable($event, $confirmedCount, $checkoutEmbedUrl),
            // Story 45.3: references only, the frontend joins them to the visible partners.
            'partners' => $event->getPartners(),
            // Story 3.15: the admin's pick for the home page, which otherwise takes the next event.
            'featuredOnHome' => $event->isFeaturedOnHome(),
            // Story 57.3: the registrants propose games and vote for them, until closesAt.
            'gameVote' => $this->gameVote($event),
        ];
    }

    /**
     * @return array{closesAt: string, open: bool}|null
     */
    private function gameVote(Event $event): ?array
    {
        $closesAt = $event->getGameVoteClosesAt();
        if (null === $closesAt) {
            return null;
        }

        return ['closesAt' => $closesAt->format(DATE_ATOM), 'open' => $event->isGameVoteOpen($this->clock->now())];
    }

    private function resolveCoverImageUrl(Event $event): ?string
    {
        $key = $event->getCoverImageKey();
        if (null !== $key) {
            return $this->publicMedia->resolve($key);
        }

        return $event->getCoverImageUrl();
    }

    /**
     * @return list<string>
     */
    private function resolvePhotoGallery(Event $event): array
    {
        $result = [];
        foreach ($event->getPhotoGallery() as $item) {
            if ('upload' === $item['source']) {
                $result[] = $this->publicMedia->resolve($item['key'] ?? '');
            } else {
                $result[] = $item['url'] ?? '';
            }
        }

        return $result;
    }

    private function buildCheckoutEmbedUrl(Event $event, int $confirmedCount): ?string
    {
        if (!$this->canExposeCheckout($event, $confirmedCount)) {
            return null;
        }

        $formSlug = $event->getHelloassoFormSlug();

        if (null === $formSlug) {
            return null;
        }

        try {
            return $this->helloAssoConfig->buildEmbedUrl(HelloAssoConfig::FORM_TYPE_EVENT, $formSlug);
        } catch (\RuntimeException) {
            return null;
        }
    }

    private function isCheckoutUnavailable(Event $event, int $confirmedCount, ?string $checkoutEmbedUrl): bool
    {
        if (!$this->canExposeCheckout($event, $confirmedCount) || null === $event->getHelloassoFormSlug()) {
            return false;
        }

        return null === $checkoutEmbedUrl;
    }

    private function canExposeCheckout(Event $event, int $confirmedCount): bool
    {
        $now = $this->clock->now();

        return $event->isPublic()
            && Event::STATUS_PUBLISHED === $event->getStatus()
            && !$event->isAtCapacity($confirmedCount)
            && $event->getRegistrationOpensAt() <= $now
            && $event->getRegistrationClosesAt() >= $now;
    }
}
