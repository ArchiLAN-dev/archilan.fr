<?php

declare(strict_types=1);

namespace App\GameProposals\Presentation\Controller;

use App\GameProposals\Application\Command\CloseGameVote;
use App\GameProposals\Application\Command\SelectEventGames;
use App\Shared\Infrastructure\Http\ApiAccessGuard;
use App\Shared\Presentation\Support\RequiresAuthTrait;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** Story 57.5: the admin closes the vote on the games and retains the games of the evening. */
final readonly class AdminEventGamePicksController
{
    use RequiresAuthTrait;

    public function __construct(
        private ApiAccessGuard $apiAccessGuard,
        private CloseGameVote $closeGameVote,
        private SelectEventGames $selectEventGames,
    ) {
    }

    #[Route('/api/v1/admin/events/{eventId}/game-vote/close', name: 'api_events_admin_game_vote_close', methods: ['POST'])]
    public function close(Request $request, string $eventId): JsonResponse
    {
        $admin = $this->requireAuthenticatedAdmin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $this->closeGameVote->close($eventId);

        return new JsonResponse(['data' => null, 'meta' => ['message' => 'Vote clos.']]);
    }

    /** `{"proposalIds": ["…"]}`: the retained games, first of the programme first; [] takes them all out. */
    #[Route('/api/v1/admin/events/{eventId}/game-picks', name: 'api_events_admin_game_picks', methods: ['PUT'])]
    public function select(Request $request, string $eventId): JsonResponse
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
        $ids = is_array($payload) ? ($payload['proposalIds'] ?? null) : null;
        if (!is_array($ids) || !array_is_list($ids) || array_filter($ids, is_string(...)) !== $ids) {
            return $this->apiAccessGuard->errorResponse('validation_failed', 'Le champ proposalIds (liste d\'identifiants) est requis.', 422);
        }

        $this->selectEventGames->select($eventId, $ids);

        return new JsonResponse(['data' => null, 'meta' => ['message' => [] === $ids ? 'Programme vidé.' : 'Jeux retenus et annoncés aux inscrits.']]);
    }
}
