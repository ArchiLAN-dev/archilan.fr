"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useCallback, useMemo, useRef } from "react";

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

/** The list with `check` set aside, once: the optimistic write of a set-aside, or the undo of a refused resume. */
export function withCheckAside(list: SetAsideCheck[], check: SetAsideCheck): SetAsideCheck[] {
  return list.some((c) => c.locationId === check.locationId) ? list : [...list, check];
}

/** The list without `locationId`: the optimistic write of a resume, or the undo of a refused set-aside. */
export function withoutCheck(list: SetAsideCheck[], locationId: number): SetAsideCheck[] {
  return list.filter((c) => c.locationId !== locationId);
}

/**
 * Story 9.62: the checks set aside on a slot, kept apart from the reachability result - that one is replaced
 * whole on every live push, and must never be filtered by this list (`reachable_now`, the BK badge).
 *
 * `toggle` flips a check at once and rolls back when the API refuses it. A refusal only undoes its own check (story
 * 9.62 review): restoring the whole list as it was would also undo a toggle of another check made meanwhile. A check
 * whose request is still on its way ignores a new click, so a fast double click cannot reach the server out of order.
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

  const inFlight = useRef(new Set<number>());

  const toggle = useCallback(
    async (check: CheckEntry): Promise<void> => {
      if (sessionId === null || inFlight.current.has(check.id)) return;
      inFlight.current.add(check.id);
      try {
        const listKey = setAsideChecksKey(sessionId, slotIndex);
        // A read on its way would land over the optimistic write.
        await queryClient.cancelQueries({ queryKey: listKey });
        const current = queryClient.getQueryData<SetAsideCheck[]>(listKey) ?? [];
        const original = current.find((c) => c.locationId === check.id);
        const entry: SetAsideCheck = original ?? { locationId: check.id, locationName: check.name, origin: "player" };
        queryClient.setQueryData<SetAsideCheck[]>(listKey, (list = []) =>
          original ? withoutCheck(list, check.id) : withCheckAside(list, entry),
        );

        const ok = original
          ? await resumeSetAsideCheck(sessionId, slotIndex, check.id)
          : await setCheckAside(sessionId, slotIndex, check);
        if (!ok) {
          queryClient.setQueryData<SetAsideCheck[]>(listKey, (list = []) =>
            original ? withCheckAside(list, entry) : withoutCheck(list, check.id),
          );
          throw new Error("set-aside toggle refused");
        }
        // The progress grid's counter follows on its next read.
        void queryClient.invalidateQueries({ queryKey: ["set-aside-counts", sessionId] });
      } finally {
        inFlight.current.delete(check.id);
      }
    },
    [queryClient, sessionId, slotIndex],
  );

  return { ids, excludedIds, toggle };
}
