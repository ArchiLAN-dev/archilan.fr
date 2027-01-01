import { apiFetch } from "@/lib/apiFetch";
import { env } from "@/lib/env";

/**
 * Story 9.62: the checks a player sets aside on their slot - seen in game, they only hold filler. Site-only: the
 * reachability lists, `reachable_now` and the BK badge never take them into account.
 */
export type SetAsideCheck = {
  locationId: number;
  locationName: string;
  /** Story 9.63: `excluded` when the site set it aside because the generation excluded it. */
  origin: "player" | "excluded";
};

type SetAsideRow = { locationId: number; locationName: string; origin?: unknown };

function slotUrl(sessionId: string, slotIndex: number | string): string {
  return `${env.apiBaseUrl}/sessions/${sessionId}/slots/${String(slotIndex)}/set-aside-checks`;
}

function isSetAsideList(v: unknown): v is { checks: SetAsideRow[] } {
  if (typeof v !== "object" || v === null || !("checks" in v) || !Array.isArray(v.checks)) return false;
  return v.checks.every(
    (c: unknown) =>
      typeof c === "object" && c !== null &&
      "locationId" in c && typeof c.locationId === "number" &&
      "locationName" in c && typeof c.locationName === "string",
  );
}

/** The slot's checks set aside; an empty list on any failure, the page works without them. */
export async function fetchSetAsideChecks(sessionId: string, slotIndex: number | string): Promise<SetAsideCheck[]> {
  try {
    const res = await apiFetch(slotUrl(sessionId, slotIndex));
    if (!res.ok) return [];
    const payload: unknown = await res.json();
    if (!isSetAsideList(payload)) return [];
    // An API older than story 9.63 sends no origin: every row was a player's.
    return payload.checks.map((c) => ({
      locationId: c.locationId,
      locationName: c.locationName,
      origin: c.origin === "excluded" ? "excluded" : "player",
    }));
  } catch {
    return [];
  }
}

/** True when the API took it; false on a refusal or a network failure, so the caller can roll back. */
export async function setCheckAside(sessionId: string, slotIndex: number | string, check: { id: number; name: string }): Promise<boolean> {
  try {
    const res = await apiFetch(`${slotUrl(sessionId, slotIndex)}/${String(check.id)}`, {
      method: "PUT",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ locationName: check.name }),
    });
    return res.ok;
  } catch {
    return false;
  }
}

export async function resumeSetAsideCheck(sessionId: string, slotIndex: number | string, locationId: number): Promise<boolean> {
  try {
    const res = await apiFetch(`${slotUrl(sessionId, slotIndex)}/${String(locationId)}`, { method: "DELETE" });
    return res.ok;
  } catch {
    return false;
  }
}

/** Checks set aside per Archipelago slot number, the key of the players push; empty on any failure. */
export async function fetchSetAsideCounts(sessionId: string): Promise<Record<string, number>> {
  try {
    const res = await apiFetch(`${env.apiBaseUrl}/sessions/${sessionId}/set-aside-check-counts`);
    if (!res.ok) return {};
    const payload: unknown = await res.json();
    if (typeof payload !== "object" || payload === null || !("counts" in payload)) return {};
    const counts = payload.counts;
    if (typeof counts !== "object" || counts === null) return {};
    const result: Record<string, number> = {};
    for (const [slot, n] of Object.entries(counts)) {
      if (typeof n === "number" && n > 0) result[slot] = n;
    }
    return result;
  } catch {
    return {};
  }
}
