<?php

declare(strict_types=1);

namespace App\Sessions\Application\Support;

/**
 * The locations a reachability result marks done, the only place the API learns them (story 9.62).
 */
final class DoneLocationIds
{
    /**
     * @param array<mixed> $reachability the raw result pushed by the bridge
     *
     * @return array<int, true>
     */
    public static function from(array $reachability): array
    {
        $done = [];
        foreach (['reachable_checked', 'checked_unreachable'] as $list) {
            $entries = $reachability[$list] ?? null;
            if (!\is_array($entries)) {
                continue;
            }
            foreach ($entries as $entry) {
                $id = \is_array($entry) ? ($entry['id'] ?? null) : null;
                if (\is_int($id)) {
                    $done[$id] = true;
                }
            }
        }

        return $done;
    }
}
