<?php

declare(strict_types=1);

namespace App\Community\Presentation\Controller;

use App\Community\Application\Command\ManageMemberGroups;
use App\Community\Application\Query\AdminMemberGroupQuery;
use App\Shared\Infrastructure\Http\ApiAccessGuard;
use App\Shared\Presentation\Support\RequiresAuthTrait;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Story 51.9: the admin groups of members ("Staff ArchiLAN 4", "Bêta-testeurs"), the audience of a community survey.
 * Admins only, on every route; a member never sees the groups. Typed failures from the Application layer are mapped
 * to HTTP by the epic-35 listener. Adding and removing a member are idempotent.
 */
final readonly class AdminMemberGroupController
{
    use RequiresAuthTrait;

    public function __construct(
        private ManageMemberGroups $manage,
        private AdminMemberGroupQuery $query,
        private ApiAccessGuard $apiAccessGuard,
    ) {
    }

    #[Route('/api/v1/admin/member-groups', name: 'api_admin_member_groups', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $admin = $this->requireAuthenticatedAdmin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        return new JsonResponse(['data' => $this->query->groups(), 'meta' => []]);
    }

    #[Route('/api/v1/admin/member-groups', name: 'api_admin_member_groups_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $admin = $this->requireAuthenticatedAdmin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }
        $fields = $this->fields($request);
        if (null === $fields) {
            return $this->invalidJson();
        }

        $id = $this->manage->create($fields['name'] ?? '', $fields['description'], $admin->getId());

        return new JsonResponse(['data' => ['id' => $id], 'meta' => []], 201);
    }

    #[Route('/api/v1/admin/member-groups/{groupId}', name: 'api_admin_member_group', methods: ['GET'])]
    public function show(Request $request, string $groupId): JsonResponse
    {
        $admin = $this->requireAuthenticatedAdmin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        return new JsonResponse(['data' => $this->query->group($groupId), 'meta' => []]);
    }

    #[Route('/api/v1/admin/member-groups/{groupId}', name: 'api_admin_member_group_revise', methods: ['PATCH'])]
    public function revise(Request $request, string $groupId): JsonResponse
    {
        $admin = $this->requireAuthenticatedAdmin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }
        $fields = $this->fields($request);
        if (null === $fields) {
            return $this->invalidJson();
        }

        $this->manage->revise($groupId, $fields['name'], $fields['description']);

        return new JsonResponse(null, 204);
    }

    #[Route('/api/v1/admin/member-groups/{groupId}', name: 'api_admin_member_group_delete', methods: ['DELETE'])]
    public function delete(Request $request, string $groupId): JsonResponse
    {
        $admin = $this->requireAuthenticatedAdmin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $this->manage->delete($groupId);

        return new JsonResponse(null, 204);
    }

    #[Route('/api/v1/admin/member-groups/{groupId}/members/{userId}', name: 'api_admin_member_group_add_member', methods: ['PUT'])]
    public function addMember(Request $request, string $groupId, string $userId): JsonResponse
    {
        $admin = $this->requireAuthenticatedAdmin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $this->manage->addMember($groupId, $userId);

        return new JsonResponse(null, 204);
    }

    #[Route('/api/v1/admin/member-groups/{groupId}/members/{userId}', name: 'api_admin_member_group_remove_member', methods: ['DELETE'])]
    public function removeMember(Request $request, string $groupId, string $userId): JsonResponse
    {
        $admin = $this->requireAuthenticatedAdmin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }

        $this->manage->removeMember($groupId, $userId);

        return new JsonResponse(null, 204);
    }

    /**
     * The name and the description of a body, each null when absent; null when one has the wrong type.
     *
     * @return array{name: string|null, description: string|null}|null
     */
    private function fields(Request $request): ?array
    {
        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            $payload = [];
        }
        $fields = ['name' => null, 'description' => null];
        foreach (array_keys($fields) as $field) {
            $value = $payload[$field] ?? null;
            if (null !== $value && !is_string($value)) {
                return null;
            }
            $fields[$field] = $value;
        }

        return $fields;
    }

    private function invalidJson(): JsonResponse
    {
        return $this->apiAccessGuard->errorResponse('invalid_json', 'Corps de requête invalide.', 400);
    }
}
