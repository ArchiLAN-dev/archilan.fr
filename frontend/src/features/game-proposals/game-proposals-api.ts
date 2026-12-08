import { apiErrorMessage } from "@/lib/api-error";
import { apiFetch } from "@/lib/apiFetch";
import { env } from "@/lib/env";
import { hasNullableNumberProp, hasNullableStringProp, hasNumberProp, hasStringProp } from "@/lib/type-guards";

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
