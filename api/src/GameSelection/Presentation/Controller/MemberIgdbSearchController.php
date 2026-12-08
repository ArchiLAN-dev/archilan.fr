<?php

declare(strict_types=1);

namespace App\GameSelection\Presentation\Controller;

use App\GameSelection\Application\Query\MemberIgdbSearch;
use App\GameSelection\Application\Query\MemberIgdbSearchStatus;
use App\Shared\Infrastructure\Http\ApiAccessGuard;
use App\Shared\Presentation\Support\RequiresAuthTrait;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/** Story 57.2: any signed-in member searches IGDB, to propose a game for an evening. */
final readonly class MemberIgdbSearchController
{
    use RequiresAuthTrait;

    public function __construct(
        private ApiAccessGuard $apiAccessGuard,
        private MemberIgdbSearch $search,
    ) {
    }

    #[Route('/api/v1/igdb/search', name: 'api_game_selection_member_igdb_search', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->requireAuthenticatedUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $result = $this->search->search($request->query->getString('q'), $user->getId());

        return match ($result['status']) {
            MemberIgdbSearchStatus::Found => new JsonResponse(['data' => $result['games'], 'meta' => []]),
            MemberIgdbSearchStatus::QueryTooShort => $this->apiAccessGuard->errorResponse('igdb_query_too_short', 'Tape au moins deux lettres.', 422),
            MemberIgdbSearchStatus::Limited => $this->apiAccessGuard->errorResponse('igdb_search_limited', 'Trop de recherches d\'un coup : attends une minute.', 429),
            MemberIgdbSearchStatus::Unavailable => $this->apiAccessGuard->errorResponse('igdb_unavailable', 'La recherche de jeux ne répond pas pour le moment.', 502),
        };
    }
}
