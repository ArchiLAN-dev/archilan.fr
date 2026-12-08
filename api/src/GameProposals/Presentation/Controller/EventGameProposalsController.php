<?php

declare(strict_types=1);

namespace App\GameProposals\Presentation\Controller;

use App\GameProposals\Application\Command\ProposeGame;
use App\GameProposals\Application\Command\ReactToGameProposal;
use App\GameProposals\Application\Command\WithdrawGameProposal;
use App\GameProposals\Application\Query\EventGameProposals;
use App\Shared\Infrastructure\Http\ApiAccessGuard;
use App\Shared\Presentation\Support\RequiresAuthTrait;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** Story 57.3: the games proposed for an evening; registrants propose and withdraw their own. */
final readonly class EventGameProposalsController
{
    use RequiresAuthTrait;

    public function __construct(
        private ApiAccessGuard $apiAccessGuard,
        private EventGameProposals $proposals,
        private ProposeGame $proposeGame,
        private WithdrawGameProposal $withdrawGameProposal,
        private ReactToGameProposal $reactToGameProposal,
    ) {
    }

    #[Route('/api/v1/events/{eventId}/game-proposals', name: 'api_events_game_proposals', methods: ['GET'])]
    public function list(Request $request, string $eventId): JsonResponse
    {
        $data = $this->proposals->forEvent($eventId, $this->apiAccessGuard->optionalUser($request)?->getId());
        if (null === $data) {
            return $this->apiAccessGuard->errorResponse('game_vote_not_found', 'Pas de vote sur les jeux pour cet événement.', 404);
        }

        return new JsonResponse(['data' => $data, 'meta' => []]);
    }

    #[Route('/api/v1/events/{eventId}/game-proposals', name: 'api_events_game_proposals_propose', methods: ['POST'])]
    public function propose(Request $request, string $eventId): JsonResponse
    {
        $user = $this->requireAuthenticatedUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        try {
            $payload = json_decode($request->getContent() ?: '{}', true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $payload = null;
        }
        $igdbId = is_array($payload) ? ($payload['igdbId'] ?? null) : null;
        if (!is_int($igdbId) || $igdbId <= 0) {
            return $this->apiAccessGuard->errorResponse('validation_failed', 'Le champ igdbId (entier positif) est requis.', 422);
        }

        // Failures (no vote, closed, not registered, limit, unknown game) are typed ApplicationFailures mapped to HTTP.
        $result = $this->proposeGame->propose($eventId, $user->getId(), $igdbId);

        return new JsonResponse(
            [
                'data' => ['proposalId' => $result->proposalId, 'created' => $result->created],
                // Story 57.4: a game already proposed is not an error, the member's vote went to it.
                'meta' => $result->created ? [] : ['message' => 'Ce jeu est déjà proposé : ton vote est compté.'],
            ],
            $result->created ? 201 : 200,
        );
    }

    #[Route('/api/v1/events/{eventId}/game-proposals/{proposalId}', name: 'api_events_game_proposals_withdraw', methods: ['DELETE'])]
    public function withdraw(Request $request, string $eventId, string $proposalId): JsonResponse
    {
        $user = $this->requireAuthenticatedUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $this->withdrawGameProposal->withdraw($eventId, $proposalId, $user->getId());

        return new JsonResponse(['data' => null, 'meta' => ['message' => 'Proposition retirée.']]);
    }

    /** Story 57.4: `{"voted": bool}`, idempotent. */
    #[Route('/api/v1/events/{eventId}/game-proposals/{proposalId}/vote', name: 'api_events_game_proposals_vote', methods: ['PUT'])]
    public function vote(Request $request, string $eventId, string $proposalId): JsonResponse
    {
        return $this->react($request, 'voted', fn (string $userId, bool $value) => $this->reactToGameProposal->vote($eventId, $proposalId, $userId, $value));
    }

    /** Story 57.4: `{"owned": bool}`, idempotent; apart from the vote. */
    #[Route('/api/v1/events/{eventId}/game-proposals/{proposalId}/owned', name: 'api_events_game_proposals_owned', methods: ['PUT'])]
    public function owned(Request $request, string $eventId, string $proposalId): JsonResponse
    {
        return $this->react($request, 'owned', fn (string $userId, bool $value) => $this->reactToGameProposal->own($eventId, $proposalId, $userId, $value));
    }

    /**
     * @param \Closure(string, bool): void $apply
     */
    private function react(Request $request, string $field, \Closure $apply): JsonResponse
    {
        $user = $this->requireAuthenticatedUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        try {
            $payload = json_decode($request->getContent() ?: '{}', true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $payload = null;
        }
        $value = is_array($payload) ? ($payload[$field] ?? null) : null;
        if (!is_bool($value)) {
            return $this->apiAccessGuard->errorResponse('validation_failed', sprintf('Le champ %s (booléen) est requis.', $field), 422);
        }

        // Failures (not registered, vote over, proposal gone) are typed ApplicationFailures mapped to HTTP.
        $apply($user->getId(), $value);

        return new JsonResponse(['data' => null, 'meta' => []]);
    }
}
