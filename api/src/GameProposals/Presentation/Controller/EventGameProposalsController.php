<?php

declare(strict_types=1);

namespace App\GameProposals\Presentation\Controller;

use App\GameProposals\Application\Command\ProposeGame;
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
            ['data' => ['proposalId' => $result->proposalId, 'created' => $result->created], 'meta' => []],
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
}
