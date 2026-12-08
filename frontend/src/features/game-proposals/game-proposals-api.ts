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

/**
 * Story 57.3: a game proposed for an evening; `mine` when the viewer proposed it. Story 57.4: the votes and owners
 * among the registrants, the viewer's own choices, and whether the game cannot take every registrant.
 */
export type GameProposal = IgdbGameCard & {
  id: string;
  proposedAt: string;
  authorName: string;
  mine: boolean;
  votes: number;
  owners: number;
  myVote: boolean;
  myOwned: boolean;
  tooSmall: boolean;
  /** Story 57.5: the game's place in the evening's programme, null when it is not retained. */
  selectedRank: number | null;
  /** Story 57.5: the game's Steam page, known once it is retained. */
  steamAppId: number | null;
};

export type GameProposals = {
  /** Story 57.6: proposalsOpen is false once the admin closed the proposals; the vote may go on. */
  vote: { closesAt: string; open: boolean; proposalsOpen: boolean };
  /** How many active proposals a member may have. */
  limit: number;
  registered: boolean;
  canPropose: boolean;
  /** Story 57.4: the members registered (cancelled ones aside), for the size warning. */
  registrants: number;
  proposals: GameProposal[];
  /** Story 57.6: the viewer's proposals the organisers took out, with their reason. */
  myRemoved: RemovedProposal[];
};

export type RemovedProposal = { name: string; reason: string };

function isRemovedProposal(v: unknown): v is RemovedProposal {
  return typeof v === "object" && v !== null && hasStringProp(v, "name") && hasStringProp(v, "reason");
}

export type GameProposalsResult = { kind: "ready"; data: GameProposals } | { kind: "none" } | { kind: "error"; message: string };

export function isGameProposal(v: unknown): v is GameProposal {
  if (!isIgdbGameCard(v)) return false;
  return (
    hasStringProp(v, "id") &&
    hasStringProp(v, "proposedAt") &&
    hasStringProp(v, "authorName") &&
    hasBooleanProp(v, "mine") &&
    hasNumberProp(v, "votes") &&
    hasNumberProp(v, "owners") &&
    hasBooleanProp(v, "myVote") &&
    hasBooleanProp(v, "myOwned") &&
    hasBooleanProp(v, "tooSmall") &&
    hasNullableNumberProp(v, "selectedRank") &&
    hasNullableNumberProp(v, "steamAppId")
  );
}

export function isGameProposals(v: unknown): v is GameProposals {
  if (typeof v !== "object" || v === null) return false;
  if (!("vote" in v) || typeof v.vote !== "object" || v.vote === null) return false;
  if (!hasStringProp(v.vote, "closesAt") || !hasBooleanProp(v.vote, "open") || !hasBooleanProp(v.vote, "proposalsOpen")) return false;
  return (
    hasNumberProp(v, "limit") &&
    hasBooleanProp(v, "registered") &&
    hasBooleanProp(v, "canPropose") &&
    hasNumberProp(v, "registrants") &&
    "proposals" in v &&
    Array.isArray(v.proposals) &&
    v.proposals.every(isGameProposal) &&
    "myRemoved" in v &&
    Array.isArray(v.myRemoved) &&
    v.myRemoved.every(isRemovedProposal)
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

export type ProposeResult = { ok: true; message: string | null } | { ok: false; message: string };

/**
 * Story 57.3: proposes a game. Story 57.4: a game already proposed is not an error, the member's vote goes to it and
 * the API says so (its `meta.message`).
 */
export async function proposeGame(eventId: string, igdbId: number): Promise<ProposeResult> {
  try {
    const res = await apiFetch(`${env.apiBaseUrl}/events/${encodeURIComponent(eventId)}/game-proposals`, {
      body: JSON.stringify({ igdbId }),
      headers: { "Content-Type": "application/json" },
      method: "POST",
    });
    const payload: unknown = await res.json().catch(() => null);
    if (!res.ok) return { ok: false, message: apiErrorMessage(payload) ?? "Le jeu n'a pas pu être proposé." };
    return { ok: true, message: metaMessage(payload) };
  } catch {
    return { ok: false, message: "Impossible de contacter l'API." };
  }
}

function metaMessage(payload: unknown): string | null {
  if (typeof payload !== "object" || payload === null || !("meta" in payload)) return null;
  const meta: unknown = payload.meta;
  return typeof meta === "object" && meta !== null && "message" in meta && typeof meta.message === "string" ? meta.message : null;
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

/** Story 57.4: votes for a proposed game, or withdraws the vote (as many games as the member likes). */
export function voteForGame(eventId: string, proposalId: string, voted: boolean): Promise<ActionResult> {
  return send(
    `${env.apiBaseUrl}/events/${encodeURIComponent(eventId)}/game-proposals/${encodeURIComponent(proposalId)}/vote`,
    { body: JSON.stringify({ voted }), method: "PUT" },
    "Le vote n'a pas pu être enregistré.",
  );
}

/** Story 57.4: "I already own it", apart from the vote. */
export function markGameOwned(eventId: string, proposalId: string, owned: boolean): Promise<ActionResult> {
  return send(
    `${env.apiBaseUrl}/events/${encodeURIComponent(eventId)}/game-proposals/${encodeURIComponent(proposalId)}/owned`,
    { body: JSON.stringify({ owned }), method: "PUT" },
    "Le choix n'a pas pu être enregistré.",
  );
}

/** Story 57.4: the list as it will be once the member's choice is saved, shown before the API answers. */
export function withReaction(data: GameProposals, proposalId: string, change: { voted: boolean } | { owned: boolean }): GameProposals {
  return {
    ...data,
    proposals: data.proposals.map((proposal) => {
      if (proposal.id !== proposalId) return proposal;
      if ("voted" in change) {
        if (change.voted === proposal.myVote) return proposal;
        return { ...proposal, myVote: change.voted, votes: proposal.votes + (change.voted ? 1 : -1) };
      }
      if (change.owned === proposal.myOwned) return proposal;
      return { ...proposal, myOwned: change.owned, owners: proposal.owners + (change.owned ? 1 : -1) };
    }),
  };
}

/** Story 57.5: the admin closes the vote before its date. */
export function closeGameVote(eventId: string): Promise<ActionResult> {
  return send(`${env.apiBaseUrl}/admin/events/${encodeURIComponent(eventId)}/game-vote/close`, { method: "POST" }, "Le vote n'a pas pu être clos.");
}

/** Story 57.5: the retained games, first of the programme first; the registrants are told. */
export function selectEventGames(eventId: string, proposalIds: string[]): Promise<ActionResult> {
  return send(
    `${env.apiBaseUrl}/admin/events/${encodeURIComponent(eventId)}/game-picks`,
    { body: JSON.stringify({ proposalIds }), method: "PUT" },
    "Les jeux retenus n'ont pas pu être enregistrés.",
  );
}

/** Story 57.5: the retained proposals' ids, in the programme's order. */
export function retainedIds(proposals: GameProposal[]): string[] {
  return proposals
    .filter((proposal) => proposal.selectedRank !== null)
    .sort((a, b) => (a.selectedRank ?? 0) - (b.selectedRank ?? 0))
    .map((proposal) => proposal.id);
}

/** Moves the id at `from` by `delta` (-1 up, +1 down); unchanged at the ends. */
export function movePick(ids: readonly string[], from: number, delta: -1 | 1): string[] {
  const to = from + delta;
  if (from < 0 || from >= ids.length || to < 0 || to >= ids.length) return [...ids];
  const next = [...ids];
  [next[from], next[to]] = [next[to], next[from]];
  return next;
}

/** Story 57.6: a proposal as the admins see it, with the names of its voters and owners. */
export type AdminGameProposal = {
  id: string;
  igdbId: number;
  name: string;
  platforms: string[];
  maxPlayersOnline: number | null;
  maxPlayersOffline: number | null;
  proposedAt: string;
  authorName: string;
  selectedRank: number | null;
  removed: boolean;
  removalReason: string | null;
  voters: string[];
  owners: string[];
  tooSmall: boolean;
};

export type AdminGameProposals = {
  vote: { closesAt: string; open: boolean; proposalsOpen: boolean; proposalsClosedByAdmin: boolean };
  registrants: number;
  /** Active ones in the public order, then the ones taken out. */
  proposals: AdminGameProposal[];
};

export type AdminGameProposalsResult = { kind: "ready"; data: AdminGameProposals } | { kind: "none" } | { kind: "error"; message: string };

const isStringList = (v: unknown): v is string[] => Array.isArray(v) && v.every((item) => typeof item === "string");

export function isAdminGameProposal(v: unknown): v is AdminGameProposal {
  if (typeof v !== "object" || v === null) return false;
  return (
    hasStringProp(v, "id") &&
    hasNumberProp(v, "igdbId") &&
    hasStringProp(v, "name") &&
    "platforms" in v &&
    isStringList(v.platforms) &&
    hasNullableNumberProp(v, "maxPlayersOnline") &&
    hasNullableNumberProp(v, "maxPlayersOffline") &&
    hasStringProp(v, "proposedAt") &&
    hasStringProp(v, "authorName") &&
    hasNullableNumberProp(v, "selectedRank") &&
    hasBooleanProp(v, "removed") &&
    "removalReason" in v &&
    (v.removalReason === null || typeof v.removalReason === "string") &&
    "voters" in v &&
    isStringList(v.voters) &&
    "owners" in v &&
    isStringList(v.owners) &&
    hasBooleanProp(v, "tooSmall")
  );
}

export function isAdminGameProposals(v: unknown): v is AdminGameProposals {
  if (typeof v !== "object" || v === null) return false;
  if (!("vote" in v) || typeof v.vote !== "object" || v.vote === null) return false;
  const vote = v.vote;
  if (!hasStringProp(vote, "closesAt") || !hasBooleanProp(vote, "open") || !hasBooleanProp(vote, "proposalsOpen") || !hasBooleanProp(vote, "proposalsClosedByAdmin")) {
    return false;
  }
  return hasNumberProp(v, "registrants") && "proposals" in v && Array.isArray(v.proposals) && v.proposals.every(isAdminGameProposal);
}

export function adminGameProposalsQueryKey(eventId: string): readonly ["admin-game-proposals", string] {
  return ["admin-game-proposals", eventId];
}

/** Story 57.6: the admin's detailed view of the vote; "none" when the event has no vote. */
export async function fetchAdminGameProposals(eventId: string): Promise<AdminGameProposalsResult> {
  try {
    const res = await apiFetch(`${env.apiBaseUrl}/admin/events/${encodeURIComponent(eventId)}/game-proposals`);
    const payload: unknown = await res.json().catch(() => null);
    if (res.status === 404) return { kind: "none" };
    if (!res.ok) return { kind: "error", message: apiErrorMessage(payload) ?? "Les propositions n'ont pas pu être chargées." };
    if (typeof payload !== "object" || payload === null || !("data" in payload) || !isAdminGameProposals(payload.data)) {
      return { kind: "error", message: "Réponse API invalide." };
    }
    return { kind: "ready", data: payload.data };
  } catch {
    return { kind: "error", message: "Impossible de contacter l'API." };
  }
}

/** Story 57.6: takes an off-topic proposal out; its author sees the reason. */
export function removeGameProposal(eventId: string, proposalId: string, reason: string): Promise<ActionResult> {
  return send(
    `${env.apiBaseUrl}/admin/events/${encodeURIComponent(eventId)}/game-proposals/${encodeURIComponent(proposalId)}`,
    { body: JSON.stringify({ reason }), method: "DELETE" },
    "La proposition n'a pas pu être retirée.",
  );
}

/** Story 57.6: closes (or reopens) the proposals; the registrants still vote. */
export function closeGameProposals(eventId: string, closed: boolean): Promise<ActionResult> {
  return send(
    `${env.apiBaseUrl}/admin/events/${encodeURIComponent(eventId)}/game-proposals-closed`,
    { body: JSON.stringify({ closed }), method: "PUT" },
    "Les propositions n'ont pas pu être modifiées.",
  );
}
