<?php

declare(strict_types=1);

namespace App\Sessions\Presentation\Controller;

use App\Identity\Domain\Entity\User;
use App\Sessions\Application\Command\ResumeSetAsideCheck;
use App\Sessions\Application\Command\SetCheckAside;
use App\Sessions\Application\Query\SetAsideChecksQuery;
use App\Shared\Infrastructure\Http\ApiAccessGuard;
use App\Shared\Presentation\Support\RequiresAuthTrait;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The checks a player sets aside on their slot (story 9.62): read from the slot page and the progress grid, written
 * by a player of the slot. The access rules live in `SetAsideCheckAccess`.
 */
final readonly class SetAsideCheckController
{
    use RequiresAuthTrait;

    public function __construct(
        private ApiAccessGuard $apiAccessGuard,
        private SetAsideChecksQuery $query,
        private SetCheckAside $setAside,
        private ResumeSetAsideCheck $resume,
    ) {
    }

    #[Route('/api/v1/sessions/{sessionId}/slots/{slotIndex}/set-aside-checks', name: 'api_sessions_set_aside_checks_list', methods: ['GET'], requirements: ['slotIndex' => '\d+'])]
    public function list(Request $request, string $sessionId, int $slotIndex): JsonResponse
    {
        $user = $this->requireAuthenticatedUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        return new JsonResponse(['checks' => $this->query->forSlot($user->getId(), self::isAdmin($user), $sessionId, $slotIndex)]);
    }

    #[Route('/api/v1/sessions/{sessionId}/slots/{slotIndex}/set-aside-checks/{locationId}', name: 'api_sessions_set_aside_checks_put', methods: ['PUT'], requirements: ['slotIndex' => '\d+', 'locationId' => '\d+'])]
    public function setAside(Request $request, string $sessionId, int $slotIndex, int $locationId): JsonResponse
    {
        $user = $this->requireAuthenticatedUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $body = json_decode($request->getContent(), true);
        $name = \is_array($body) ? ($body['locationName'] ?? null) : null;
        if (!\is_string($name)) {
            return $this->apiAccessGuard->errorResponse('validation_error', 'Le nom du check est requis.', 422);
        }

        $this->setAside->setAside($user->getId(), self::isAdmin($user), $sessionId, $slotIndex, $locationId, $name);

        return new JsonResponse(null, 204);
    }

    #[Route('/api/v1/sessions/{sessionId}/slots/{slotIndex}/set-aside-checks/{locationId}', name: 'api_sessions_set_aside_checks_delete', methods: ['DELETE'], requirements: ['slotIndex' => '\d+', 'locationId' => '\d+'])]
    public function resume(Request $request, string $sessionId, int $slotIndex, int $locationId): JsonResponse
    {
        $user = $this->requireAuthenticatedUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $this->resume->resume($user->getId(), self::isAdmin($user), $sessionId, $slotIndex, $locationId);

        return new JsonResponse(null, 204);
    }

    #[Route('/api/v1/sessions/{sessionId}/set-aside-check-counts', name: 'api_sessions_set_aside_check_counts', methods: ['GET'])]
    public function counts(Request $request, string $sessionId): JsonResponse
    {
        $user = $this->requireAuthenticatedUser($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        // An empty map must stay a JSON object, not `[]`.
        return new JsonResponse(['counts' => (object) $this->query->countsForSession($user->getId(), self::isAdmin($user), $sessionId)]);
    }

    private static function isAdmin(User $user): bool
    {
        return \in_array('ROLE_ADMIN', $user->getRoles(), true);
    }
}
