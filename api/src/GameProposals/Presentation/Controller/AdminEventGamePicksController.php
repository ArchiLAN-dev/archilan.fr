<?php

declare(strict_types=1);

namespace App\GameProposals\Presentation\Controller;

use App\GameProposals\Application\Command\CloseGameVote;
use App\GameProposals\Application\Command\ModerateGameProposals;
use App\GameProposals\Application\Command\SelectEventGames;
use App\GameProposals\Application\Query\AdminGameProposals;
use App\Shared\Infrastructure\Http\ApiAccessGuard;
use App\Shared\Presentation\Support\RequiresAuthTrait;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** Story 57.5: the admin closes the vote and retains the games of the evening; story 57.6: sees and moderates it. */
final readonly class AdminEventGamePicksController
{
    use RequiresAuthTrait;

    public function __construct(
        private ApiAccessGuard $apiAccessGuard,
        private CloseGameVote $closeGameVote,
        private SelectEventGames $selectEventGames,
        private AdminGameProposals $adminGameProposals,
        private ModerateGameProposals $moderate,
    ) {
    }

    /** Story 57.6: every proposal with the names of its voters and owners, for the admins only. */
    #[Route('/api/v1/admin/events/{eventId}/game-proposals', name: 'api_events_admin_game_proposals', methods: ['GET'])]
    public function list(Request $request, string $eventId): JsonResponse
    {
        $admin = $this->requireAuthenticatedAdmin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $data = $this->adminGameProposals->forEvent($eventId);
        if (null === $data) {
            return $this->apiAccessGuard->errorResponse('game_vote_not_found', 'Pas de vote sur les jeux pour cet événement.', 404);
        }

        return new JsonResponse(['data' => $data, 'meta' => []]);
    }

    /** Story 57.6: `{"reason": "…"}`, shown to the proposal's author. */
    #[Route('/api/v1/admin/events/{eventId}/game-proposals/{proposalId}', name: 'api_events_admin_game_proposals_remove', methods: ['DELETE'])]
    public function remove(Request $request, string $eventId, string $proposalId): JsonResponse
    {
        $admin = $this->requireAuthenticatedAdmin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $reason = $this->payload($request)['reason'] ?? null;
        if (!is_string($reason)) {
            return $this->apiAccessGuard->errorResponse('validation_failed', 'Le champ reason (texte) est requis.', 422);
        }
        $this->moderate->remove($eventId, $proposalId, $reason);

        return new JsonResponse(['data' => null, 'meta' => ['message' => 'Proposition retirée.']]);
    }

    /** Story 57.6: `{"closed": bool}`; closed, the registrants still vote on the list but propose no more. */
    #[Route('/api/v1/admin/events/{eventId}/game-proposals-closed', name: 'api_events_admin_game_proposals_closed', methods: ['PUT'])]
    public function closeProposals(Request $request, string $eventId): JsonResponse
    {
        $admin = $this->requireAuthenticatedAdmin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $closed = $this->payload($request)['closed'] ?? null;
        if (!is_bool($closed)) {
            return $this->apiAccessGuard->errorResponse('validation_failed', 'Le champ closed (booléen) est requis.', 422);
        }
        $this->moderate->closeProposals($eventId, $closed);

        return new JsonResponse(['data' => null, 'meta' => ['message' => $closed ? 'Propositions fermées.' : 'Propositions rouvertes.']]);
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

        $ids = $this->payload($request)['proposalIds'] ?? null;
        if (!is_array($ids) || !array_is_list($ids) || array_filter($ids, is_string(...)) !== $ids) {
            return $this->apiAccessGuard->errorResponse('validation_failed', 'Le champ proposalIds (liste d\'identifiants) est requis.', 422);
        }

        $this->selectEventGames->select($eventId, $ids);

        return new JsonResponse(['data' => null, 'meta' => ['message' => [] === $ids ? 'Programme vidé.' : 'Jeux retenus et annoncés aux inscrits.']]);
    }

    /**
     * @return array<mixed>
     */
    private function payload(Request $request): array
    {
        try {
            $payload = json_decode($request->getContent() ?: '{}', true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return is_array($payload) ? $payload : [];
    }
}
