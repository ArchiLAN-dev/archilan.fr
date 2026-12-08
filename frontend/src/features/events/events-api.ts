// Registration-funnel fetch functions (story 33.18). All results are discriminated unions
// ("errors-in-result", same pattern as personal-runs-api's fetchInvitePreview): the fetch
// functions never throw, so components can decide per-query whether an error kind becomes a
// thrown query error (keep-last-data semantics) or terminal data (not_found).
// Every endpoint goes through apiFetch so the 401 refresh-and-retry flow applies uniformly
// (the pre-TanStack eligibility gate used raw fetch and silently lost that behaviour).

import { parseNeedsReview } from "@/features/games/slot-needs-review";
import { apiFetch } from "@/lib/apiFetch";
import { asLocationNames, asOptionTypesMap, type OptionTypesMap, asOptionPresets, asSizeOptions, type OptionPreset } from "@/lib/archipelago-yaml";
import { asItemGroups, asItemNames } from "@/lib/item-catalog";
import { env } from "@/lib/env";
import { parsePatchFiles, type PatchFile } from "@/lib/patch-files";
import { hasBooleanProp, hasNumberProp, hasStringProp } from "@/lib/type-guards";

// ── Shared helpers ────────────────────────────────────────────────────────────

function dataOf(payload: unknown): unknown {
  if (typeof payload !== "object" || payload === null || !("data" in payload)) return null;
  return payload.data;
}

function optionalString(v: object, key: string): string | null {
  const value: unknown = Reflect.get(v, key);
  return typeof value === "string" ? value : null;
}

// ── Auth probe ────────────────────────────────────────────────────────────────

export type AuthProbeResult = "authenticated" | "unauthenticated";

/**
 * Session probe used by the registration-funnel gates before loading protected data.
 * Mirrors the pre-TanStack behaviour exactly: only an explicit 401/403 counts as
 * unauthenticated (any other response, even a 5xx, lets the data fetch proceed and fail on
 * its own terms); `null` means the API could not be reached at all.
 */
export async function fetchAuthProbe(): Promise<AuthProbeResult | null> {
  try {
    const res = await apiFetch(`${env.apiBaseUrl}/account/profile`);
    if (res.status === 401 || res.status === 403) return "unauthenticated";
    return "authenticated";
  } catch {
    return null;
  }
}

// ── Registration eligibility ──────────────────────────────────────────────────

export type EligibilityReason =
  | "private_event"
  | "event_completed"
  | "event_in_progress"
  | "registration_not_open_yet"
  | "registration_closed"
  | "capacity_full"
  | "email_not_verified";

export type EligibilityEvent = {
  id: string;
  title: string;
  startsAt: string;
  endsAt: string;
  venue: string;
  capacity: number;
  confirmedRegistrations: number;
  registrationOpensAt: string;
  registrationClosesAt: string;
  isPublic: boolean;
  /** Story 4.23: whether a code can open this private event; absent from an older API, read as false. */
  hasPrivateAccessPassword?: boolean;
  /** Story 57.1: whether the event has a games step; absent from an older API, read as true. */
  gameSelectionEnabled?: boolean;
};

export type EligibilityResult = {
  eligible: boolean;
  reason: EligibilityReason | null;
  opensAt: string | null;
  event: EligibilityEvent;
};

export type RegistrationEligibilityResult =
  | { kind: "success"; result: EligibilityResult }
  | { kind: "not_found" }
  | { kind: "error"; message: string };

// Same (deliberately loose) shape check as the pre-TanStack gate: presence of the two
// discriminant fields is enough, the API is the single producer of this payload.
function isEligibilityResult(v: unknown): v is EligibilityResult {
  return typeof v === "object" && v !== null && "eligible" in v && "event" in v;
}

export async function fetchRegistrationEligibility(
  eventSlug: string,
): Promise<RegistrationEligibilityResult> {
  try {
    const res = await apiFetch(`${env.apiBaseUrl}/events/${eventSlug}/registration-eligibility`);
    if (res.status === 404) return { kind: "not_found" };
    if (!res.ok) return { kind: "error", message: "Impossible de vérifier l'éligibilité." };
    const payload: unknown = await res.json();
    const data = dataOf(payload);
    if (!isEligibilityResult(data)) return { kind: "error", message: "Réponse API invalide." };
    return { kind: "success", result: data };
  } catch {
    return { kind: "error", message: "Impossible de contacter l'API." };
  }
}

// ── Game selection (GET /registrations/{id}/game-selection) ──────────────────
// Three views (selection, recap, slot yaml) read the same endpoint but parse it into
// different shapes with their own error strings, so each gets its own fetch function.

export type AvailableGame = {
  id: string;
  name: string;
  slug: string;
  description: string;
  availability: string;
  // Temporary admin kill switch (story 11.4): still listed, but not addable.
  disabled?: boolean;
  disabledMessage?: string | null;
  isApworldReady: boolean;
  defaultYaml: string | null;
  coverImageUrl: string | null;
  coverImageAlt: string | null;
  // Story 28.16: what the picker filters on - platform families and the Steam app id that lets a
  // coupled library recognise the game. Absent from older payloads, hence the defensive defaults.
  platforms: string[];
  steamAppId: number | null;
};

export type SelectionSlot = {
  slotId: string;
  gameId: string;
  gameName: string;
};

export type SelectionData = {
  registrationId: string;
  eventId: string;
  eventTitle: string;
  registrationOpen: boolean;
  gameSelectionEnabled: boolean;
  maxGamesPerRegistrant: number | null;
  slots: SelectionSlot[];
  availableGames: AvailableGame[];
};

export type GameSelectionResult =
  | { kind: "success"; data: SelectionData }
  | { kind: "not_found" }
  | { kind: "error"; message: string };

type RawEnvelope =
  | { kind: "success"; payload: unknown }
  | { kind: "not_found" }
  | { kind: "error"; message: string };

async function fetchGameSelectionPayload(
  registrationId: string,
  loadErrorMessage: string,
  url?: string,
): Promise<RawEnvelope> {
  try {
    const res = await apiFetch(url ?? `${env.apiBaseUrl}/registrations/${registrationId}/game-selection`);
    if (res.status === 404) return { kind: "not_found" };
    if (!res.ok) return { kind: "error", message: loadErrorMessage };
    const payload: unknown = await res.json();
    return { kind: "success", payload };
  } catch {
    return { kind: "error", message: "Impossible de contacter l'API." };
  }
}

function parseSelectionSlot(v: unknown): SelectionSlot | null {
  if (typeof v !== "object" || v === null) return null;
  if (!hasStringProp(v, "slotId")) return null;
  if (!hasStringProp(v, "gameId")) return null;
  return {
    slotId: v.slotId,
    gameId: v.gameId,
    gameName: hasStringProp(v, "gameName") ? v.gameName : v.gameId,
  };
}

function toAvailableGame(v: unknown): AvailableGame | null {
  if (typeof v !== "object" || v === null) return null;
  if (!hasStringProp(v, "id")) return null;
  if (!hasStringProp(v, "name")) return null;
  if (!hasStringProp(v, "slug")) return null;
  if (!hasStringProp(v, "description")) return null;
  if (!hasStringProp(v, "availability")) return null;
  return {
    id: v.id,
    name: v.name,
    slug: v.slug,
    description: v.description,
    availability: v.availability,
    isApworldReady: Reflect.get(v, "isApworldReady") === true,
    defaultYaml: optionalString(v, "defaultYaml"),
    coverImageUrl: optionalString(v, "coverImageUrl"),
    coverImageAlt: optionalString(v, "coverImageAlt"),
    platforms: stringList(v, "platforms"),
    steamAppId: optionalNumber(v, "steamAppId"),
  };
}

/** A list of strings from an unvalidated payload - anything else reads as an empty list. */
function stringList(v: object, key: string): string[] {
  const raw: unknown = Reflect.get(v, key);
  if (!Array.isArray(raw)) return [];

  return raw.filter((item): item is string => typeof item === "string");
}

function optionalNumber(v: object, key: string): number | null {
  const raw: unknown = Reflect.get(v, key);

  return typeof raw === "number" ? raw : null;
}

function parseSelectionData(payload: unknown): SelectionData | null {
  const d = dataOf(payload);
  if (typeof d !== "object" || d === null) return null;
  if (!hasStringProp(d, "registrationId")) return null;
  if (!hasStringProp(d, "eventId")) return null;
  if (!hasStringProp(d, "eventTitle")) return null;
  if (!hasBooleanProp(d, "gameSelectionEnabled")) return null;
  const rawSlots: unknown = Reflect.get(d, "slots");
  const rawGames: unknown = Reflect.get(d, "availableGames");
  if (!Array.isArray(rawSlots)) return null;
  if (!Array.isArray(rawGames)) return null;
  return {
    registrationId: d.registrationId,
    eventId: d.eventId,
    eventTitle: d.eventTitle,
    registrationOpen: hasBooleanProp(d, "registrationOpen") ? d.registrationOpen : true,
    gameSelectionEnabled: d.gameSelectionEnabled,
    maxGamesPerRegistrant: hasNumberProp(d, "maxGamesPerRegistrant") ? d.maxGamesPerRegistrant : null,
    slots: rawSlots.flatMap((s: unknown) => {
      const slot = parseSelectionSlot(s);
      return slot ? [slot] : [];
    }),
    availableGames: rawGames.flatMap((g: unknown) => {
      const game = toAvailableGame(g);
      return game ? [game] : [];
    }),
  };
}

/** `url` (story 5.9): the admin route, which serves the same payload for an admin editing the registration. */
export async function fetchGameSelection(registrationId: string, url?: string): Promise<GameSelectionResult> {
  const raw = await fetchGameSelectionPayload(
    registrationId,
    "Impossible de charger la sélection de jeux.",
    url,
  );
  if (raw.kind !== "success") return raw;
  const data = parseSelectionData(raw.payload);
  if (!data) return { kind: "error", message: "Réponse API invalide." };
  return { kind: "success", data };
}

// ── Registration recap ────────────────────────────────────────────────────────

export type RecapSlot = {
  slotId: string;
  slotOrder: number;
  gameId: string;
  gameName: string;
  playerYaml: string | null;
  apworldHash: string | null;
  // Story 38.7: why the slot is to review after its game switched apworld (empty when it holds).
  needsReview: string[];
};

export type RecapGame = {
  id: string;
  isApworldReady: boolean;
  defaultYaml: string | null;
};

export type RecapData = {
  registrationId: string;
  eventTitle: string;
  gameSelectionEnabled: boolean;
  registrationOpen: boolean;
  /** Story 4.22: when the member confirmed, null while the registration is only reserved. */
  submittedAt: string | null;
  slots: RecapSlot[];
  gameMap: Map<string, RecapGame>;
};

export type RegistrationRecapResult =
  | { kind: "success"; data: RecapData }
  | { kind: "not_found" }
  | { kind: "error"; message: string };

function parseRecapSlot(v: unknown): RecapSlot | null {
  if (typeof v !== "object" || v === null) return null;
  if (!hasStringProp(v, "slotId")) return null;
  if (!hasNumberProp(v, "slotOrder")) return null;
  if (!hasStringProp(v, "gameId")) return null;
  if (!hasStringProp(v, "gameName")) return null;
  return {
    slotId: v.slotId,
    slotOrder: v.slotOrder,
    gameId: v.gameId,
    gameName: v.gameName,
    playerYaml: optionalString(v, "playerYaml"),
    apworldHash: optionalString(v, "apworldHash"),
    needsReview: parseNeedsReview(v),
  };
}

function parseRecapGame(v: unknown): RecapGame | null {
  if (typeof v !== "object" || v === null) return null;
  if (!hasStringProp(v, "id")) return null;
  return {
    id: v.id,
    isApworldReady: Reflect.get(v, "isApworldReady") === true,
    defaultYaml: optionalString(v, "defaultYaml"),
  };
}

function parseRecapData(payload: unknown): RecapData | null {
  const d = dataOf(payload);
  if (typeof d !== "object" || d === null) return null;
  if (!hasStringProp(d, "registrationId")) return null;
  if (!hasStringProp(d, "eventTitle")) return null;
  if (!hasBooleanProp(d, "gameSelectionEnabled")) return null;
  const rawSlots: unknown = Reflect.get(d, "slots");
  if (!Array.isArray(rawSlots)) return null;

  const slots = rawSlots.flatMap((s: unknown) => {
    const parsed = parseRecapSlot(s);
    return parsed ? [parsed] : [];
  });

  const gameMap = new Map<string, RecapGame>();
  const rawGames: unknown = Reflect.get(d, "availableGames");
  if (Array.isArray(rawGames)) {
    const games = rawGames.flatMap((g: unknown) => {
      const game = parseRecapGame(g);
      return game ? [game] : [];
    });
    for (const game of games) gameMap.set(game.id, game);
  }

  return {
    registrationId: d.registrationId,
    eventTitle: d.eventTitle,
    gameSelectionEnabled: d.gameSelectionEnabled,
    registrationOpen: hasBooleanProp(d, "registrationOpen") ? d.registrationOpen : true,
    submittedAt: hasStringProp(d, "submittedAt") ? d.submittedAt : null,
    slots,
    gameMap,
  };
}

export async function fetchRegistrationRecap(
  registrationId: string,
): Promise<RegistrationRecapResult> {
  const raw = await fetchGameSelectionPayload(
    registrationId,
    "Impossible de charger le récapitulatif.",
  );
  if (raw.kind !== "success") return raw;
  const data = parseRecapData(raw.payload);
  if (!data) return { kind: "error", message: "Réponse API invalide." };
  return { kind: "success", data };
}

/**
 * The recap query, shared by the recap and the questions step (story 57.1: the questions step reads whether the
 * event has a games step). Errors are thrown so a failed background refetch keeps the last good data.
 */
export function registrationRecapQuery(registrationId: string) {
  return {
    queryKey: ["registration-recap", registrationId] as const,
    queryFn: async (): Promise<Exclude<RegistrationRecapResult, { kind: "error" }>> => {
      const result = await fetchRegistrationRecap(registrationId);
      if (result.kind === "error") throw new Error(result.message);
      return result;
    },
  };
}

// ── Slot YAML options ─────────────────────────────────────────────────────────

export type SlotYamlSlot = {
  slotId: string;
  slotOrder: number;
  gameId: string;
  gameName: string;
  playerYaml: string | null;
};

export type SlotYamlGame = {
  id: string;
  isApworldReady: boolean;
  defaultYaml: string | null;
  optionTypes: OptionTypesMap | null;
  locationNames: string[] | null;
  /** Story 9.58: the game's item names and groups, for the slot's YAML editor. */
  itemNames: string[] | null;
  itemGroups: Record<string, string[]> | null;
  /** Story 56.5: the admin's formats for this game, applied in one click. */
  optionPresets: OptionPreset[];
  /** Story 56.7: the options a size search may change. */
  sizeOptions: string[];
};

export type SlotYamlData = {
  /** Story 56.5: the YAML test reads the event's target. */
  eventId: string | null;
  eventTitle: string;
  registrationOpen: boolean;
  slot: SlotYamlSlot;
  game: SlotYamlGame;
  slotLabel: string;
};

export type SlotYamlResult =
  | { kind: "success"; data: SlotYamlData }
  | { kind: "not_found" }
  | { kind: "error"; message: string };

function parseSlotYamlSlot(v: unknown): SlotYamlSlot | null {
  if (typeof v !== "object" || v === null) return null;
  if (!hasStringProp(v, "slotId")) return null;
  if (!hasNumberProp(v, "slotOrder")) return null;
  if (!hasStringProp(v, "gameId")) return null;
  if (!hasStringProp(v, "gameName")) return null;
  return {
    slotId: v.slotId,
    slotOrder: v.slotOrder,
    gameId: v.gameId,
    gameName: v.gameName,
    playerYaml: optionalString(v, "playerYaml"),
  };
}

function parseSlotYamlData(payload: unknown, targetSlotId: string): SlotYamlData | null {
  const d = dataOf(payload);
  if (typeof d !== "object" || d === null) return null;
  if (!hasStringProp(d, "eventTitle")) return null;
  const rawSlots: unknown = Reflect.get(d, "slots");
  const rawGames: unknown = Reflect.get(d, "availableGames");
  if (!Array.isArray(rawSlots)) return null;
  if (!Array.isArray(rawGames)) return null;

  const slots = rawSlots.flatMap((s: unknown) => {
    const parsed = parseSlotYamlSlot(s);
    return parsed ? [parsed] : [];
  });

  const slot = slots.find((s) => s.slotId === targetSlotId) ?? null;
  if (!slot) return null;

  const rawGame: unknown = rawGames.find((g: unknown) => {
    if (typeof g !== "object" || g === null) return false;
    return hasStringProp(g, "id") && g.id === slot.gameId;
  });
  if (typeof rawGame !== "object" || rawGame === null) return null;
  if (!hasStringProp(rawGame, "id")) return null;

  const game: SlotYamlGame = {
    id: rawGame.id,
    isApworldReady: Reflect.get(rawGame, "isApworldReady") === true,
    defaultYaml: optionalString(rawGame, "defaultYaml"),
    optionTypes: asOptionTypesMap(Reflect.get(rawGame, "optionTypes")),
    locationNames: asLocationNames(Reflect.get(rawGame, "locationNames")),
    itemNames: asItemNames(Reflect.get(rawGame, "itemNames")),
    itemGroups: asItemGroups(Reflect.get(rawGame, "itemGroups")),
    optionPresets: asOptionPresets(Reflect.get(rawGame, "optionPresets")),
    sizeOptions: asSizeOptions(Reflect.get(rawGame, "sizeOptions")),
  };

  // Compute slot label - need sibling count for same game
  const sameGameCount = slots.filter((s) => s.gameId === slot.gameId).length;
  const slotLabel = sameGameCount > 1 ? `${slot.gameName} (monde ${slot.slotOrder})` : slot.gameName;

  return {
    eventId: hasStringProp(d, "eventId") ? d.eventId : null,
    eventTitle: d.eventTitle,
    registrationOpen: hasBooleanProp(d, "registrationOpen") ? d.registrationOpen : true,
    slot,
    game,
    slotLabel,
  };
}

export async function fetchSlotYamlData(
  registrationId: string,
  slotId: string,
  url?: string,
): Promise<SlotYamlResult> {
  const raw = await fetchGameSelectionPayload(
    registrationId,
    "Impossible de charger les options de ce slot.",
    url,
  );
  if (raw.kind !== "success") return raw;
  // A payload that parses but does not contain this slot (or its game) is "not_found",
  // exactly like the pre-TanStack gate.
  const data = parseSlotYamlData(raw.payload, slotId);
  if (!data) return { kind: "not_found" };
  return { kind: "success", data };
}

// ── Session connection ────────────────────────────────────────────────────────

export type SessionPayload = {
  id: string;
  status: string;
  host: string | null;
  port: number | null;
  /** Adresse chiffrée dérivée par l'API (story 37.4). Absente d'une trame antérieure. */
  connectionUri: string | null;
  password: string | null;
};

export type SessionSlotInfo = {
  slotName: string;
  slotOrder: number;
  gameId: string;
  gameName: string;
  /** Story 54.7: the game's page, for its tracker. Null on older payloads. */
  gameSlug: string | null;
  /** Story 11.10: the game slot id (its co-players), null on older payloads. */
  slotId: string | null;
  /** Story 11.10: played on someone else's registration, as a co-player. */
  coPlayed: boolean;
};

export type ConnectionData = {
  /** Story 11.10: null on older payloads. */
  eventId: string | null;
  session: SessionPayload | null;
  slots: SessionSlotInfo[];
};

export type SessionConnectionResult =
  | { kind: "success"; data: ConnectionData }
  | { kind: "not_found" }
  | { kind: "error"; message: string };

/**
 * Exported because the session gate also applies Mercure `/sessions/{id}` frames through it
 * (the SSE frame carries the same session shape as the REST payload).
 */
export function parseSession(x: unknown): SessionPayload | null {
  if (!x || typeof x !== "object") return null;
  if (!("id" in x) || typeof x.id !== "string") return null;
  if (!("status" in x) || typeof x.status !== "string") return null;
  return {
    id: x.id,
    status: x.status,
    host: "host" in x && typeof x.host === "string" ? x.host : null,
    port: "port" in x && typeof x.port === "number" ? x.port : null,
    connectionUri:
      "connectionUri" in x && typeof x.connectionUri === "string" ? x.connectionUri : null,
    password: "password" in x && typeof x.password === "string" ? x.password : null,
  };
}

function parseSessionSlot(v: unknown): SessionSlotInfo | null {
  if (typeof v !== "object" || v === null) return null;
  if (!hasStringProp(v, "slotName")) return null;
  if (!hasNumberProp(v, "slotOrder")) return null;
  if (!hasStringProp(v, "gameId")) return null;
  if (!hasStringProp(v, "gameName")) return null;
  return {
    slotName: v.slotName,
    slotOrder: v.slotOrder,
    gameId: v.gameId,
    gameName: v.gameName,
    gameSlug: hasStringProp(v, "gameSlug") ? v.gameSlug : null,
    slotId: hasStringProp(v, "slotId") ? v.slotId : null,
    coPlayed: hasBooleanProp(v, "coPlayed") ? v.coPlayed : false,
  };
}

function parseConnectionData(payload: unknown): ConnectionData | null {
  const d = dataOf(payload);
  if (typeof d !== "object" || d === null) return null;

  const rawSession: unknown = Reflect.get(d, "session");
  const session = rawSession != null ? parseSession(rawSession) : null;

  const rawSlots: unknown = Reflect.get(d, "slots");
  if (!Array.isArray(rawSlots)) return null;

  const slots = rawSlots.flatMap((s: unknown) => {
    const parsed = parseSessionSlot(s);
    return parsed ? [parsed] : [];
  });

  const eventId: unknown = Reflect.get(d, "eventId");

  return { eventId: typeof eventId === "string" ? eventId : null, session, slots };
}

export async function fetchSessionConnection(
  registrationId: string,
): Promise<SessionConnectionResult> {
  try {
    const res = await apiFetch(
      `${env.apiBaseUrl}/registrations/${registrationId}/session-connection`,
    );
    if (res.status === 404) return { kind: "not_found" };
    if (!res.ok) {
      return { kind: "error", message: "Impossible de charger les informations de connexion." };
    }
    const payload: unknown = await res.json();
    const data = parseConnectionData(payload);
    if (!data) return { kind: "error", message: "Réponse API invalide." };
    return { kind: "success", data };
  } catch {
    return { kind: "error", message: "Impossible de contacter l'API." };
  }
}

// ── Patch files ───────────────────────────────────────────────────────────────

/** Any failure (HTTP or network) yields an empty list, like the pre-TanStack effect. */
export async function fetchRegistrationPatches(registrationId: string): Promise<PatchFile[]> {
  try {
    const res = await apiFetch(`${env.apiBaseUrl}/registrations/${registrationId}/patches`);
    if (!res.ok) return [];
    return parsePatchFiles(await res.json());
  } catch {
    return [];
  }
}

// ── My-registration CTA ───────────────────────────────────────────────────────

export type MyRegistrationCta =
  | { kind: "guest" }
  | { kind: "registered"; registrationId: string; confirmed: boolean }
  | { kind: "not_registered" };

/**
 * Guest-graceful probe for the event-page CTA: an explicit 401/403 on the profile is a
 * guest (never a redirect), any other failure - including network errors - degrades to the
 * "not_registered" CTA, exactly like the pre-TanStack effect.
 */
export async function fetchMyRegistrationCta(eventId: string): Promise<MyRegistrationCta> {
  try {
    const profileRes = await apiFetch(`${env.apiBaseUrl}/account/profile`);
    if (profileRes.status === 401 || profileRes.status === 403) return { kind: "guest" };

    const regRes = await apiFetch(`${env.apiBaseUrl}/events/${eventId}/my-registration`);
    if (!regRes.ok) return { kind: "not_registered" };

    const payload: unknown = await regRes.json();
    const data = dataOf(payload);
    // Story 4.22: a cancelled registration is no registration; the member may sign up again.
    if (typeof data === "object" && data !== null && hasStringProp(data, "registrationId") && !("status" in data && data.status === "cancelled")) {
      return { kind: "registered", registrationId: data.registrationId, confirmed: hasBooleanProp(data, "confirmed") && data.confirmed };
    }
    return { kind: "not_registered" };
  } catch {
    return { kind: "not_registered" };
  }
}

// ── Seat counter fallback poll ────────────────────────────────────────────────

export async function fetchEventConfirmedRegistrations(eventId: string): Promise<number | null> {
  try {
    const res = await apiFetch(`${env.apiBaseUrl}/events/${eventId}`);
    if (!res.ok) return null;
    const payload: unknown = await res.json();
    const data = dataOf(payload);
    if (typeof data !== "object" || data === null) return null;
    if (!hasNumberProp(data, "confirmedRegistrations")) return null;
    return data.confirmedRegistrations;
  } catch {
    return null;
  }
}

/** Story 57.7: confirming a reserved registration; "questions" when the organisers' required questions wait. */
export type SubmitRegistrationResult =
  | { kind: "confirmed"; eventTitle: string | null }
  | { kind: "questions"; message: string }
  | { kind: "error"; message: string };

export async function submitRegistration(registrationId: string): Promise<SubmitRegistrationResult> {
  try {
    const res = await apiFetch(`${env.apiBaseUrl}/registrations/${encodeURIComponent(registrationId)}/submit`, { method: "POST" });
    const payload: unknown = await res.json().catch(() => null);
    if (res.ok) {
      const data: unknown = typeof payload === "object" && payload !== null && "data" in payload ? payload.data : null;
      return { kind: "confirmed", eventTitle: typeof data === "object" && data !== null && hasStringProp(data, "eventTitle") ? data.eventTitle : null };
    }
    const error: unknown = typeof payload === "object" && payload !== null && "error" in payload ? payload.error : null;
    const failure = typeof error === "object" && error !== null ? error : {};
    const message = hasStringProp(failure, "message") && failure.message !== "" ? failure.message : "Impossible de confirmer l'inscription.";
    if (hasStringProp(failure, "code") && failure.code === "registration_survey_incomplete") return { kind: "questions", message };
    return { kind: "error", message };
  } catch {
    return { kind: "error", message: "Impossible de contacter l'API." };
  }
}
