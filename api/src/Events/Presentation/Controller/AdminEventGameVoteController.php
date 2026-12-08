<?php

declare(strict_types=1);

namespace App\Events\Presentation\Controller;

use App\Events\Application\Command\ConfigureGameVote;
use App\Shared\Infrastructure\Http\ApiAccessGuard;
use App\Shared\Presentation\Support\RequiresAuthTrait;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** Story 57.3: the admin opens the vote on the games of an event and sets when it ends. */
final readonly class AdminEventGameVoteController
{
    use RequiresAuthTrait;

    public function __construct(
        private ApiAccessGuard $apiAccessGuard,
        private ConfigureGameVote $configureGameVote,
    ) {
    }

    #[Route('/api/v1/admin/events/{eventId}/game-vote', name: 'api_events_admin_game_vote', methods: ['PUT'])]
    public function __invoke(Request $request, string $eventId): JsonResponse
    {
        $admin = $this->requireAuthenticatedAdmin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        try {
            $payload = json_decode($request->getContent() ?: '{}', true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $payload = null;
        }
        $enabled = is_array($payload) ? ($payload['enabled'] ?? null) : null;
        $closesAtRaw = is_array($payload) ? ($payload['closesAt'] ?? null) : null;
        if (!is_bool($enabled) || (null !== $closesAtRaw && !is_string($closesAtRaw))) {
            return $this->apiAccessGuard->errorResponse('validation_failed', 'Le champ enabled (booléen) est requis ; closesAt est une date ou null.', 422);
        }

        $closesAt = null;
        if (is_string($closesAtRaw)) {
            // An ISO 8601 date with its time and offset, as the browser's toISOString() writes it.
            if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})$/', $closesAtRaw)) {
                return $this->apiAccessGuard->errorResponse('validation_failed', 'closesAt doit être une date ISO 8601.', 422);
            }
            $closesAt = new \DateTimeImmutable($closesAtRaw);
        }

        $this->configureGameVote->configure($eventId, $enabled, $closesAt);

        return new JsonResponse(['data' => null, 'meta' => ['message' => $enabled ? 'Vote sur les jeux ouvert.' : 'Vote sur les jeux fermé.']]);
    }
}
