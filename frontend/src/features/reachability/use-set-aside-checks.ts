"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useCallback, useMemo } from "react";

import {
  fetchSetAsideChecks,
  resumeSetAsideCheck,
  setCheckAside,
  type SetAsideCheck,
} from "./set-aside-api";
import type { CheckEntry } from "./types";

export function setAsideChecksKey(sessionId: string, slotIndex: number | string) {
  return ["set-aside-checks", sessionId, String(slotIndex)] as const;
}

/**
 * Story 9.62: the checks set aside on a slot, kept apart from the reachability result - that one is replaced
 * whole on every live push, and must never be filtered by this list (`reachable_now`, the BK badge).
 *
 * `toggle` flips a check at once and rolls back when the API refuses it.
 */
export function useSetAsideChecks(sessionId: string | null, slotIndex: number | string) {
  const queryClient = useQueryClient();
  const key = setAsideChecksKey(sessionId ?? "", slotIndex);

  const { data: checks = [] } = useQuery({
    queryKey: key,
    queryFn: () => fetchSetAsideChecks(sessionId ?? "", slotIndex),
    enabled: sessionId !== null,
    staleTime: 60_000,
  });

  const ids = useMemo(() => new Set(checks.map((c) => c.locationId)), [checks]);
  // Story 9.63: the ones the site set aside because the generation excluded them.
  const excludedIds = useMemo(
    () => new Set(checks.filter((c) => c.origin === "excluded").map((c) => c.locationId)),
    [checks],
  );

  const toggle = useCallback(
    async (check: CheckEntry): Promise<void> => {
      if (sessionId === null) return;
      const listKey = setAsideChecksKey(sessionId, slotIndex);
      const before = queryClient.getQueryData<SetAsideCheck[]>(listKey) ?? [];
      const wasAside = before.some((c) => c.locationId === check.id);
      queryClient.setQueryData<SetAsideCheck[]>(
        listKey,
        wasAside
          ? before.filter((c) => c.locationId !== check.id)
          : [...before, { locationId: check.id, locationName: check.name, origin: "player" }],
      );

      const ok = wasAside
        ? await resumeSetAsideCheck(sessionId, slotIndex, check.id)
        : await setCheckAside(sessionId, slotIndex, check);
      if (!ok) {
        queryClient.setQueryData<SetAsideCheck[]>(listKey, before);
        throw new Error("set-aside toggle refused");
      }
      // The progress grid's counter follows on its next read.
      void queryClient.invalidateQueries({ queryKey: ["set-aside-counts", sessionId] });
    },
    [queryClient, sessionId, slotIndex],
  );

  return { ids, excludedIds, toggle };
}
