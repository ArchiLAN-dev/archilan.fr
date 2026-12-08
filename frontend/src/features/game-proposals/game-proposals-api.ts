import { apiErrorMessage } from "@/lib/api-error";
import { apiFetch } from "@/lib/apiFetch";
import { env } from "@/lib/env";
import { hasBooleanProp, hasNullableNumberProp, hasNullableStringProp, hasNumberProp, hasStringProp } from "@/lib/type-guards";

/** Story 57.2: a game as IGDB knows it; the player counts are null when IGDB lists no multiplayer mode. */
export type IgdbGameCard = {
  igdbId: number;
  name: string;
  slug: string;
  coverUrl: string | null;
  platforms: string[];
  maxPlayersOnline: number | null;
  maxPlayersOffline: number | null;
};

export type IgdbSearchResult =
  | { kind: "found"; games: IgdbGameCard[] }
  | { kind: "too_short" }
  | { kind: "limited"; message: string }
  | { kind: "error"; message: string };

/** The API refuses a query shorter than this, once trimmed. */
export const IGDB_MIN_QUERY_LENGTH = 2;

export function isIgdbGameCard(v: unknown): v is IgdbGameCard {
  if (typeof v !== "object" || v === null) return false;
  return (
    hasNumberProp(v, "igdbId") &&
    hasStringProp(v, "name") &&
    hasStringProp(v, "slug") &&
    hasNullableStringProp(v, "coverUrl") &&
    "platforms" in v &&
    Array.isArray(v.platforms) &&
    v.platforms.every((platform) => typeof platform === "string") &&
    hasNullableNumberProp(v, "maxPlayersOnline") &&
    hasNullableNumberProp(v, "maxPlayersOffline")
  );
}

function isIgdbSearchPayload(v: unknown): v is { data: IgdbGameCard[] } {
  return typeof v === "object" && v !== null && "data" in v && Array.isArray(v.data) && v.data.every(isIgdbGameCard);
}

export async function fetchIgdbSearch(query: string): Promise<IgdbSearchResult> {
  if (query.trim().length < IGDB_MIN_QUERY_LENGTH) return { kind: "too_short" };
  try {
    const res = await apiFetch(`${env.apiBaseUrl}/igdb/search?q=${encodeURIComponent(query.trim())}`);
    const payload: unknown = await res.json().catch(() => null);
    if (res.status === 422) return { kind: "too_short" };
    if (res.status === 429) return { kind: "limited", message: apiErrorMessage(payload) ?? "Trop de recherches d'un coup : attends une minute." };
    if (!res.ok) return { kind: "error", message: apiErrorMessage(payload) ?? "La recherche de jeux ne répond pas pour le moment." };
    if (!isIgdbSearchPayload(payload)) return { kind: "error", message: "Réponse API invalide." };
    return { kind: "found", games: payload.data };
  } catch {
    return { kind: "error", message: "Impossible de contacter l'API." };
  }
}

/** How many can play, in words: the larger known count, online first; "unknown" rather than a guess. */
export function playersLabel(game: Pick<IgdbGameCard, "maxPlayersOnline" | "maxPlayersOffline">): string {
  const { maxPlayersOnline: online, maxPlayersOffline: offline } = game;
  if (online === null && offline === null) return "Nombre de joueurs inconnu";
  if (Math.max(online ?? 0, offline ?? 0) === 1) return "Un seul joueur";
  if (online !== null && (offline === null || online >= offline)) return `Jusqu'à ${online} joueurs en ligne`;
  return `Jusqu'à ${offline ?? 0} joueurs en local`;
}

/** Story 57.3: a game proposed for an evening; `mine` when the viewer proposed it. */
export type GameProposal = IgdbGameCard & {
  id: string;
  proposedAt: string;
  authorName: string;
  mine: boolean;
};

export type GameProposals = {
  vote: { closesAt: string; open: boolean };
  /** How many active proposals a member may have. */
  limit: number;
  registered: boolean;
  canPropose: boolean;
  proposals: GameProposal[];
};

export type GameProposalsResult = { kind: "ready"; data: GameProposals } | { kind: "none" } | { kind: "error"; message: string };

export function isGameProposal(v: unknown): v is GameProposal {
  if (!isIgdbGameCard(v)) return false;
  return hasStringProp(v, "id") && hasStringProp(v, "proposedAt") && hasStringProp(v, "authorName") && hasBooleanProp(v, "mine");
}

export function isGameProposals(v: unknown): v is GameProposals {
  if (typeof v !== "object" || v === null) return false;
  if (!("vote" in v) || typeof v.vote !== "object" || v.vote === null) return false;
  if (!hasStringProp(v.vote, "closesAt") || !hasBooleanProp(v.vote, "open")) return false;
  return (
    hasNumberProp(v, "limit") &&
    hasBooleanProp(v, "registered") &&
    hasBooleanProp(v, "canPropose") &&
    "proposals" in v &&
    Array.isArray(v.proposals) &&
    v.proposals.every(isGameProposal)
  );
}

export function gameProposalsQueryKey(eventId: string): readonly ["game-proposals", string] {
  return ["game-proposals", eventId];
}

/** Story 57.3: the games proposed for an event; "none" when the event has no vote. */
export async function fetchGameProposals(eventId: string): Promise<GameProposalsResult> {
  try {
    const res = await apiFetch(`${env.apiBaseUrl}/events/${encodeURIComponent(eventId)}/game-proposals`);
    const payload: unknown = await res.json().catch(() => null);
    if (res.status === 404) return { kind: "none" };
    if (!res.ok) return { kind: "error", message: apiErrorMessage(payload) ?? "Les jeux proposés n'ont pas pu être chargés." };
    if (typeof payload !== "object" || payload === null || !("data" in payload) || !isGameProposals(payload.data)) {
      return { kind: "error", message: "Réponse API invalide." };
    }
    return { kind: "ready", data: payload.data };
  } catch {
    return { kind: "error", message: "Impossible de contacter l'API." };
  }
}

/** Null on success, else the message to show. */
export type ActionResult = string | null;

async function send(url: string, init: RequestInit, fallback: string): Promise<ActionResult> {
  try {
    const res = await apiFetch(url, { ...init, headers: { "Content-Type": "application/json" } });
    if (res.ok) return null;
    const payload: unknown = await res.json().catch(() => null);
    return apiErrorMessage(payload) ?? fallback;
  } catch {
    return "Impossible de contacter l'API.";
  }
}

/** Story 57.3: proposes a game; a game already proposed is not an error (it stays one proposal). */
export function proposeGame(eventId: string, igdbId: number): Promise<ActionResult> {
  return send(
    `${env.apiBaseUrl}/events/${encodeURIComponent(eventId)}/game-proposals`,
    { body: JSON.stringify({ igdbId }), method: "POST" },
    "Le jeu n'a pas pu être proposé.",
  );
}

export function withdrawGameProposal(eventId: string, proposalId: string): Promise<ActionResult> {
  return send(
    `${env.apiBaseUrl}/events/${encodeURIComponent(eventId)}/game-proposals/${encodeURIComponent(proposalId)}`,
    { method: "DELETE" },
    "La proposition n'a pas pu être retirée.",
  );
}

/** Story 57.3: the admin opens or closes the vote; `closesAt` null keeps the default (the day before). */
export function configureGameVote(eventId: string, enabled: boolean, closesAt: string | null): Promise<ActionResult> {
  return send(
    `${env.apiBaseUrl}/admin/events/${encodeURIComponent(eventId)}/game-vote`,
    { body: JSON.stringify({ enabled, closesAt }), method: "PUT" },
    "Le vote n'a pas pu être enregistré.",
  );
}
