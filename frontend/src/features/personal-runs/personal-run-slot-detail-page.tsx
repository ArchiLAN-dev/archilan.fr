"use client";

import {
  AlertTriangle,
  ArrowLeft,
  Clock,
  Download,
  Eye,
  EyeOff,
  Gift,
  Info,
  Lightbulb,
  ListChecks,
  Loader2,
  Map as MapIcon,
  MapPin,
  Package,
  RefreshCw,
  Route,
  SendHorizontal,
  ShieldCheck,
  ShieldOff,
  Tag,
  WifiOff,
  Zap,
} from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { type ElementType, use, useCallback, useEffect, useLayoutEffect, useRef, useState } from "react";

import { apiFetch } from "@/lib/apiFetch";
import { env } from "@/lib/env";
import { hasStringProp } from "@/lib/type-guards";
import { useAuth } from "@/features/auth/auth-context";
import type { ConnectionSlot } from "@/components/slot-name-field";
import { slotTracker } from "@/features/tracker/slot-ref";
import { ownSlotTracker, SlotTrackerPanel, useSlotTrackerPacks } from "@/features/tracker/slot-tracker-tab";
import { runConnectionSlots } from "./run-connection-slots";
import { isPlayersState } from "@/features/overlay/overlay-api";
import { CheckListPanel, ItemListPanel } from "@/features/reachability/check-panels";
import { countItems, receivedItemsPercent } from "@/features/reachability/item-progress";
import { FanfarePicker } from "@/features/reachability/fanfare-picker";
import { GoalCelebration } from "@/features/reachability/goal-celebration";
import { HintsPanel } from "@/features/reachability/hints-panel";
import { fetchSlotOwners, type SlotOwners } from "@/features/reachability/reachability-api";
import { ItemToast } from "@/features/reachability/item-toast";
import { newlyReceived } from "@/features/reachability/received-items";
import { SphereLine } from "@/features/reachability/sphere-line";
import { useSetAsideChecks } from "@/features/reachability/use-set-aside-checks";
import type { HintEntry, HintsData, ItemLocation, ReachabilityData, ToastItem } from "@/features/reachability/types";
import { HINT_STATUS_NAMES, REACHABILITY_INVALID_MESSAGE, REACHABILITY_RETRY_MS, isHintsUpdate, isReachabilityData, reachableAnswerOf } from "@/features/reachability/types";
import { fetchSubscribeToken, reconnectWithFreshToken } from "@/features/realtime/realtime-api";
import { isReadOnlySlot, switcherSlots, type SwitcherSlot } from "@/features/personal-runs/slot-access";
import { ItemBountiesPanel } from "@/features/wallet/item-bounties";
import { PasseurPanel } from "@/features/passeur/passeur-panel";
import { PasseurNoticeCard } from "@/features/passeur/passeur-notice";
import { LeaveButton } from "@/features/departures/departures";
import { sessionSlotUrl, usePelleHintOffers } from "@/features/wallet/pelle-hints";
import type { PersonalRun } from "./types";
import { fetchSessionConnection } from "@/features/events/events-api";
import { ImportedSeedNote, ReachabilityComputingNote } from "@/features/reachability/reachability-notes";
import { adminCommand, rawAdminCommand } from "@/lib/archipelago-command";

// ─── Types ───────────────────────────────────────────────────────────────────

type PageState =
  | { kind: "idle" }
  | { kind: "loading" }
  | { kind: "data"; data: ReachabilityData }
  | { kind: "paused" }
  // Story 16.18: the seed was generated elsewhere, so there is no yaml to rebuild the world from
  // and no detailed progression to compute. Said out loud, because hiding it looks like a fault.
  | { kind: "imported" }
  | { kind: "error"; message: string };

// ─── Inline slot switcher ────────────────────────────────────────────────────

/**
 * Where the slot page reads its session from (story 41.9): a personal run, or an event registration - the event
 * player sees the same page, limited to the slots they play.
 */
export type SlotSource =
  | { kind: "run"; runId: string }
  | { kind: "event"; eventSlug: string; registrationId: string };

export function slotPageHref(source: SlotSource, slotIndex: string): string {
  return source.kind === "run"
    ? `/runs/${source.runId}/progression/${slotIndex}`
    : `/evenements/${source.eventSlug}/inscription/${source.registrationId}/session/slots/${slotIndex}`;
}

export function sourceHomeHref(source: SlotSource): string {
  return source.kind === "run" ? `/runs/${source.runId}` : `/evenements/${source.eventSlug}/inscription/${source.registrationId}/session`;
}

function RunSlotSwitcher({
  source,
  sessionId,
  currentSlot,
  ownSlotNames,
}: {
  source: SlotSource;
  sessionId: string;
  currentSlot: string;
  /** Story 53.9: an event player's own slots, offered first and marked; every other slot of the game follows. */
  ownSlotNames?: readonly string[];
}) {
  const router = useRouter();
  const [slots, setSlots] = useState<SwitcherSlot[]>([]);
  const [filter, setFilter] = useState("");

  useEffect(() => {
    apiFetch(`${env.apiBaseUrl}/sessions/${sessionId}/players`)
      .then((r) => r.json())
      .then((json: { data?: { slots?: Record<string, { slot_name: string }> } }) => {
        setSlots(switcherSlots(json.data?.slots ?? {}, ownSlotNames));
      })
      .catch(() => undefined);
  }, [sessionId, ownSlotNames]);

  const filtered = filter.trim()
    ? slots.filter((s) => s.name.toLowerCase().includes(filter.trim().toLowerCase()))
    : slots;

  if (slots.length < 2) return null;

  return (
    <div className="flex shrink-0 flex-col gap-1.5">
      <div className="flex items-center gap-2">
        {slots.length > 8 ? (
          <input
            className="h-8 w-40 rounded border border-border bg-surface px-2 text-xs text-foreground placeholder:text-muted-foreground focus:border-accent-text focus:outline-none"
            onChange={(e) => { setFilter(e.target.value); }}
            placeholder="Filtrer…"
            type="search"
            value={filter}
          />
        ) : null}
        <select
          className="h-8 rounded border border-border bg-surface px-2 pr-7 text-xs text-foreground focus:border-accent-text focus:outline-none"
          id="run-slot-switcher"
          onChange={(e) => {
            if (e.target.value && e.target.value !== currentSlot) {
              router.push(slotPageHref(source, e.target.value));
            }
          }}
          value={currentSlot}
        >
          {filtered.map((s) => (
            <option key={s.index} value={s.index}>
              #{s.index} - {s.name}
              {s.own ? " (toi)" : ""}
            </option>
          ))}
          {filtered.length === 0 ? (
            <option disabled value="">Aucun résultat</option>
          ) : null}
        </select>
      </div>
    </div>
  );
}

// ─── Main page ────────────────────────────────────────────────────────────────

export function PersonalRunSlotDetailPage({
  params,
}: {
  params: Promise<{ runId: string; slotIndex: string }>;
}) {
  const { runId, slotIndex } = use(params);
  return <SlotDetailPage slotIndex={slotIndex} source={{ kind: "run", runId }} />;
}

/** Story 41.9: an event player's own slot, the same page as a personal run's. */
export function EventSlotDetailPage({
  params,
}: {
  params: Promise<{ eventSlug: string; registrationId: string; slotIndex: string }>;
}) {
  const { eventSlug, registrationId, slotIndex } = use(params);
  return <SlotDetailPage slotIndex={slotIndex} source={{ kind: "event", eventSlug, registrationId }} />;
}

function SlotDetailPage({ source, slotIndex }: { source: SlotSource; slotIndex: string }) {
  const sourceKey = source.kind === "run" ? source.runId : source.registrationId;
  const { user } = useAuth();
  const isAdminUser = user?.roles.includes("ROLE_ADMIN") ?? false;
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();

  // The session behind the page: the personal run's, or the event registration's (story 41.9).
  const [sessionId, setSessionId] = useState<string | null>(null);
  const [isOwner, setIsOwner] = useState(false);
  const [ownSlotNames, setOwnSlotNames] = useState<string[] | undefined>(undefined);
  // Story 54.10: the slots the viewer may connect (the ones the connection screens give them), for the Tracker tab.
  const [ownSlots, setOwnSlots] = useState<ConnectionSlot[] | undefined>(undefined);
  const [sessionFetchError, setSessionFetchError] = useState<string | null>(null);

  useEffect(() => {
    if (source.kind === "event") {
      fetchSessionConnection(source.registrationId)
        .then((result) => {
          if (result.kind !== "success" || result.data.session === null) {
            setSessionFetchError("Session non disponible pour cette inscription.");
            return;
          }
          setOwnSlotNames(result.data.slots.map((slot) => slot.slotName));
          setOwnSlots(
            result.data.slots.map((slot) => ({
              name: slot.slotName,
              game: slot.gameName,
              tracker: slotTracker(slot.gameId, slot.gameSlug, { kind: "event", registrationId: source.registrationId, slotName: slot.slotName }),
            })),
          );
          setSessionId(result.data.session.id);
        })
        .catch(() => { setSessionFetchError("Impossible de charger la session."); });
      return;
    }
    apiFetch(`${env.apiBaseUrl}/runs/${source.runId}`)
      .then((r) => {
        if (!r.ok) throw new Error(`${r.status}`);
        return r.json();
      })
      .then((json: { data: PersonalRun }) => {
        if (!json.data.sessionId) {
          setSessionFetchError("Session non disponible pour cette partie.");
          return;
        }
        setIsOwner(json.data.isOwner);
        setOwnSlots(runConnectionSlots(json.data));
        setSessionId(json.data.sessionId);
      })
      .catch(() => { setSessionFetchError("Impossible de charger la partie."); });
    // The source is identified by its key; the object itself is rebuilt on every render.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [source.kind, sourceKey]);

  // ─── Tabs ──────────────────────────────────────────────────────────────────

  const canToggleSpoilers = isAdminUser || isOwner;
  const [spoilersVisible, setSpoilersVisible] = useState(false);
  const hideSpoilers = canToggleSpoilers ? !spoilersVisible : true;
  // Story 27.12: the run's setting, as the API answered it (always on for an admin or the run's owner).
  const [spheresVisible, setSpheresVisible] = useState(false);

  // Story 54.10: the slot's name, kept once known so a refresh of the progression does not unmount the tracker.
  const [slotName, setSlotName] = useState<string | null>(null);
  const tracker = ownSlotTracker(ownSlots, slotName);
  // Story 53.9: on an event, any slot of the game opens; another player's opens read-only (no purchase, priority,
  // bounty, Passeur or departure). Until the slot is known to be the viewer's, nothing that writes is shown.
  const readOnly = isReadOnlySlot(source.kind, isAdminUser, ownSlotNames, slotName);
  const trackerPacks = useSlotTrackerPacks(tracker);
  const hasTracker = tracker !== undefined && trackerPacks.length > 0;
  const [trackerOpened, setTrackerOpened] = useState(false);

  type TabId = "checks" | "spheres" | "indices" | "items" | "tracker" | "action";
  const ALL_TABS: { id: TabId; label: string; icon: ElementType }[] = [
    { id: "checks",  label: "Checks",  icon: ListChecks },
    { id: "items",   label: "Items",   icon: Package },
    { id: "spheres", label: "Sphères", icon: Route },
    { id: "indices", label: "Indices", icon: Lightbulb },
    { id: "tracker", label: "Tracker", icon: MapIcon },
    { id: "action",  label: "Actions", icon: Zap },
  ];
  const TABS = ALL_TABS.filter((t) => {
    if (t.id === "action" && !isAdminUser) return false;
    if (t.id === "spheres" && !spheresVisible) return false;
    if (t.id === "tracker" && !hasTracker) return false;
    return true;
  });
  const VALID_TABS = new Set<string>(TABS.map((t) => t.id));
  const rawTab = searchParams.get("tab");
  const activeTab: TabId = VALID_TABS.has(rawTab ?? "") ? (rawTab as TabId) : "checks";

  function switchTab(tab: TabId) {
    // Story 54.10: once opened, the tracker stays mounted (pack loaded, connection kept) behind the other tabs.
    if (tab === "tracker" || activeTab === "tracker") setTrackerOpened(true);
    const p = new URLSearchParams(searchParams.toString());
    if (tab === "checks") {
      p.delete("tab");
    } else {
      p.set("tab", tab);
    }
    const qs = p.toString();
    router.replace(`${pathname}${qs ? `?${qs}` : ""}`, { scroll: false });
  }

  // ─── State ─────────────────────────────────────────────────────────────────

  const [state, setState] = useState<PageState>({ kind: "idle" });
  const [refreshing, setRefreshing] = useState(false);
  // Story 17.28: how many « computing » answers in a row (0: none) - each one schedules another ask.
  const [computingTick, setComputingTick] = useState(0);
  const [liveConnected, setLiveConnected] = useState(false);
  const [showDisconnected, setShowDisconnected] = useState(false);
  const [toastQueue, setToastQueue] = useState<ToastItem[]>([]);
  const [hints, setHints] = useState<HintsData | null>(null);
  const [hintFree, setHintFree] = useState(false);
  // Story 41.3: hints bought with pelles, when the party sells them.
  // Story 9.62: the checks the slot's players set aside, read by whoever reads the slot, written by its players.
  const setAside = useSetAsideChecks(sessionId, slotIndex);
  const pelleHints = usePelleHintOffers(sessionId === null || readOnly ? null : sessionSlotUrl(sessionId, slotIndex));
  const [itemSearch, setItemSearch] = useState("");
  const [itemSuggestOpen, setItemSuggestOpen] = useState(false);
  const [itemQty, setItemQty] = useState(1);
  const [locationSearch, setLocationSearch] = useState("");
  const [locationSuggestOpen, setLocationSuggestOpen] = useState(false);
  const [aliasInput, setAliasInput] = useState("");
  const [actionLoading, setActionLoading] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);
  const [goalInfo, setGoalInfo] = useState<{ slotName: string; playerAlias?: string; gameName: string; checksPercent: number; itemsPercent: number } | null>(null);
  const [goalReached, setGoalReached] = useState(false);
  const goalShownRef = useRef(false);
  const stateRef = useRef(state);
  // eslint-disable-next-line react-hooks/refs -- mirror the latest state into a ref so long-lived SSE callbacks read fresh values without re-subscribing; the render-time write is idempotent
  stateRef.current = state;

  const refreshingRef = useRef(false);
  const [itemLocations, setItemLocations] = useState<Record<number, ItemLocation[]>>({});

  const esRef = useRef<EventSource | null>(null);
  const hintsEsRef = useRef<EventSource | null>(null);
  const prevItemsRef = useRef<Map<number, number>>(new Map());
  const fetchReachabilityRef = useRef<(silent?: boolean) => Promise<void>>(() => Promise.resolve());
  // Slot name -> pseudo of the member it belongs to. A ref so the long-lived SSE callback reads the
  // latest map without re-subscribing, mirroring stateRef above.
  const slotOwnersRef = useRef<SlotOwners>({});
  // Story 53.9: who the slot belongs to, for the read-only banner.
  const [slotOwnerLabels, setSlotOwnerLabels] = useState<SlotOwners>({});

  // ─── Reachability fetch ────────────────────────────────────────────────────

  const fetchReachability = useCallback(async (silent = false) => {
    if (!sessionId) return;
    if (silent) {
      if (refreshingRef.current) return;
      refreshingRef.current = true;
      setRefreshing(true);
    } else {
      setState({ kind: "loading" });
    }
    try {
      const res = await apiFetch(
        `${env.apiBaseUrl}/sessions/${sessionId}/slots/${slotIndex}/reachable`,
      );
      if (!res.ok) {
        const body = (await res.json().catch(() => ({}))) as { error?: { message?: string; code?: string } };
        if (res.status === 409) {
          // Two different 409s: the party is asleep, or it hosts an imported seed and there is
          // nothing to compute at all. They say very different things to the player.
          const kind = body.error?.code === "detailed_progression_unavailable" ? "imported" : "paused";
          if (!silent) setState({ kind });
          return;
        }
        const msg = body.error?.message ?? `Erreur ${res.status}`;
        if (!silent) setState({ kind: "error", message: msg });
        return;
      }
      // Story 17.28: « computing » while the game server's tracking starts - the result comes through the live
      // push; an answer that is not a computation says so, instead of crashing into « Impossible de contacter l'API ».
      const answer = reachableAnswerOf(res.status, await res.json());
      if (answer.kind === "invalid") {
        if (!silent) setState({ kind: "error", message: REACHABILITY_INVALID_MESSAGE });
        return;
      }
      if (answer.kind === "computing") {
        setComputingTick((tick) => tick + 1);
        if (!silent) setState({ kind: "loading" });
        return;
      }
      const data = answer.data;
      setSpheresVisible(answer.spheresVisible);
      setComputingTick((tick) => (answer.computing ? tick + 1 : 0));
      setState({ kind: "data", data });
      setSlotName(data.player);
      if (prevItemsRef.current.size === 0) {
        prevItemsRef.current = new Map(data.items_received.map((i) => [i.id, i.count]));
      }
    } catch {
      if (!silent) setState({ kind: "error", message: "Impossible de contacter l'API." });
    } finally {
      refreshingRef.current = false;
      setRefreshing(false);
    }
    // The setters are stable; named because the compiler infers them once `slotName` decides the read-only mode.
  }, [sessionId, slotIndex, setSlotName, setSpheresVisible]);

  useLayoutEffect(() => {
    fetchReachabilityRef.current = fetchReachability;
  });

  // Story 17.28: the live push normally brings the result; asking again covers a push that never comes.
  useEffect(() => {
    if (computingTick === 0) return;
    const timer = setTimeout(() => { void fetchReachabilityRef.current(true); }, REACHABILITY_RETRY_MS);
    return () => clearTimeout(timer);
  }, [computingTick]);

  useEffect(() => {
    if (sessionId) void fetchReachabilityRef.current();
  }, [sessionId, slotIndex]);

  // ─── Slot owners (who each slot belongs to) ────────────────────────────────

  useEffect(() => {
    if (!sessionId) return;
    let cancelled = false;
    void fetchSlotOwners(sessionId).then((owners) => {
      if (cancelled) return;
      slotOwnersRef.current = owners;
      setSlotOwnerLabels(owners);
    });
    return () => { cancelled = true; };
  }, [sessionId]);

  useEffect(() => {
    if (!sessionId) return;
    async function fetchHints(): Promise<void> {
      try {
        const res = await apiFetch(
          `${env.apiBaseUrl}/sessions/${sessionId}/slots/${slotIndex}/hints`,
        );
        if (!res.ok) return;
        const json = (await res.json()) as { data: HintsData };
        setHints(json.data);
      } catch { /* non-critical */ }
    }
    void fetchHints();
  }, [sessionId, slotIndex]);

  // ─── Fetch item locations ─────────────────────────────────────────────────

  useEffect(() => {
    if (!sessionId) return;
    const currentSlotNum = Number(slotIndex);
    async function fetchItemLocations(): Promise<void> {
      try {
        const res = await apiFetch(
          `${env.apiBaseUrl}/sessions/${sessionId}/slots/${slotIndex}/item-locations`,
        );
        if (!res.ok) return;
        const json = (await res.json()) as { data: { locations: Array<{ itemId: number; locationName: string; findingPlayer: number; findingPlayerName: string; checkStatus: string }> } };
        const map: Record<number, ItemLocation[]> = {};
        for (const loc of json.data.locations) {
          const locs = map[loc.itemId] ?? [];
          locs.push({
            locationName: loc.locationName,
            gameName: loc.findingPlayer === currentSlotNum ? null : loc.findingPlayerName,
            checkStatus: (loc.checkStatus as ItemLocation["checkStatus"]) ?? null,
          });
          map[loc.itemId] = locs;
        }
        setItemLocations(map);
      } catch { /* non-critical */ }
    }
    void fetchItemLocations();
  }, [sessionId, slotIndex]);

  // ─── SSE: reachability ────────────────────────────────────────────────────

  useEffect(() => {
    if (!sessionId) return;
    let cancelled = false;
    let reconnectTimer: ReturnType<typeof setTimeout> | null = null;

    function connect(token: string, hubUrl: string, topic: string): void {
      if (cancelled) return;
      const url = new URL(hubUrl);
      url.searchParams.set("topic", topic);
      url.searchParams.set("authorization", token);
      const es = new EventSource(url.toString());
      esRef.current = es;

      es.onopen = () => { if (!cancelled) setLiveConnected(true); };

      es.onmessage = (event) => {
        const frame: unknown = event.data;
        if (typeof frame !== "string") return;
        try {
          const data: unknown = JSON.parse(frame);
          if (!isReachabilityData(data)) return;

          if (prevItemsRef.current.size === 0) {
            prevItemsRef.current = new Map(data.items_received.map((i) => [i.id, i.count]));
          } else {
            const newItems = newlyReceived(prevItemsRef.current, data);
            prevItemsRef.current = new Map(data.items_received.map((i) => [i.id, i.count]));
            if (newItems.length > 0) {
              const base = Date.now();
              setToastQueue((prev) => [
                ...prev,
                ...newItems.map((item, i) => ({ id: base + i, name: item.name, flags: item.flags })),
              ]);
            }
          }

          setState({ kind: "data", data });
          setComputingTick(0);
        } catch { /* ignore malformed SSE frames */ }
      };

      es.onerror = () => {
        es.close();
        esRef.current = null;
        if (!cancelled) {
          setLiveConnected(false);
          reconnectTimer = setTimeout(() => {
            reconnectWithFreshToken(`/sessions/${sessionId}/slots/${slotIndex}/reachable-token`, { token, hubUrl, topic }, connect, () => cancelled);
          }, 5_000);
        }
      };
    }

    async function init(): Promise<void> {
      const sub = await fetchSubscribeToken(`/sessions/${sessionId}/slots/${slotIndex}/reachable-token`);
      if (!sub || !sub.hubUrl || cancelled) return;
      connect(sub.token, sub.hubUrl, sub.topic);
    }

    void init().catch(() => undefined);

    return () => {
      cancelled = true;
      esRef.current?.close();
      esRef.current = null;
      if (reconnectTimer) clearTimeout(reconnectTimer);
    };
  }, [sessionId, slotIndex]);

  // ─── SSE: hints ──────────────────────────────────────────────────────────

  useEffect(() => {
    if (!sessionId) return;
    let cancelled = false;
    let reconnectTimer: ReturnType<typeof setTimeout> | null = null;

    function connectHints(token: string, hubUrl: string, topic: string): void {
      if (cancelled) return;
      const url = new URL(hubUrl);
      url.searchParams.set("topic", topic);
      url.searchParams.set("authorization", token);
      const es = new EventSource(url.toString());
      hintsEsRef.current = es;

      es.onmessage = (event) => {
        const frame: unknown = event.data;
        if (typeof frame !== "string") return;
        try {
          const data: unknown = JSON.parse(frame);
          if (!isHintsUpdate(data)) return;
          setHints((prev) => ({
            slot: 0,
            hintsUsed: 0,
            hintPointsAvailable: 0,
            hintCost: 0,
            ...prev,
            ...data,
          }));
        } catch { /* ignore */ }
      };

      es.onerror = () => {
        es.close();
        hintsEsRef.current = null;
        if (!cancelled) {
          reconnectTimer = setTimeout(() => {
            reconnectWithFreshToken(`/sessions/${sessionId}/slots/${slotIndex}/hints-token`, { token, hubUrl, topic }, connectHints, () => cancelled);
          }, 5_000);
        }
      };
    }

    async function initHints(): Promise<void> {
      const sub = await fetchSubscribeToken(`/sessions/${sessionId}/slots/${slotIndex}/hints-token`);
      if (!sub || !sub.hubUrl || cancelled) return;
      connectHints(sub.token, sub.hubUrl, sub.topic);
    }

    void initHints().catch(() => undefined);

    return () => {
      cancelled = true;
      hintsEsRef.current?.close();
      hintsEsRef.current = null;
      if (reconnectTimer) clearTimeout(reconnectTimer);
    };
  }, [sessionId, slotIndex]);

  // ─── SSE: players state (goal detection) ─────────────────────────────────

  useEffect(() => {
    if (!sessionId) return;
    let cancelled = false;
    let reconnectTimer: ReturnType<typeof setTimeout> | null = null;
    const slotKey = String(slotIndex);

    function connectPlayers(token: string, hubUrl: string, topic: string): void {
      if (cancelled) return;
      const url = new URL(hubUrl);
      url.searchParams.set("topic", topic);
      url.searchParams.set("authorization", token);
      const es = new EventSource(url.toString());

      es.onmessage = (event) => {
        const frame: unknown = event.data;
        if (typeof frame !== "string") return;
        try {
          const data: unknown = JSON.parse(frame);
          if (!isPlayersState(data)) return;
          const slot = data.slots?.[slotKey];
          if (slot?.client_status === 30 && slot.goal_reached_at) {
            setGoalReached(true);
          }
          if (slot?.client_status === 30 && slot.goal_reached_at && !goalShownRef.current) {
            goalShownRef.current = true;
            const cur = stateRef.current;
            const d = cur.kind === "data" ? cur.data : null;
            const checksPercent = d ? Math.round((d.counts.checked / Math.max(1, d.counts.total)) * 100) : 0;
            const itemsPercent = d ? receivedItemsPercent(d.items_received, d.items_not_received) : 0;
            setGoalInfo({
              slotName: d?.player ?? `Slot ${slotIndex}`,
              playerAlias: slotOwnersRef.current[d?.player ?? ""] ?? undefined,
              gameName: d?.game ?? "",
              checksPercent,
              itemsPercent,
            });
          }
        } catch { /* ignore */ }
      };

      es.onerror = () => {
        es.close();
        if (!cancelled) {
          reconnectTimer = setTimeout(() => {
            reconnectWithFreshToken(`/sessions/${sessionId}/players-token`, { token, hubUrl, topic }, connectPlayers, () => cancelled);
          }, 5_000);
        }
      };
    }

    async function initPlayers(): Promise<void> {
      const stateRes = await apiFetch(`${env.apiBaseUrl}/sessions/${sessionId}/players`).catch(() => null);
      if (stateRes?.ok && !cancelled) {
        const statePayload: unknown = await stateRes.json();
        const stateData: unknown =
          typeof statePayload === "object" && statePayload !== null && "data" in statePayload
            ? statePayload.data
            : null;
        const slot = isPlayersState(stateData) ? stateData.slots?.[slotKey] : undefined;
        if (slot?.client_status === 30 && slot.goal_reached_at) {
          setGoalReached(true);
        }
      }

      const sub = await fetchSubscribeToken(`/sessions/${sessionId}/players-token`);
      if (!sub || !sub.hubUrl || cancelled) return;
      connectPlayers(sub.token, sub.hubUrl, sub.topic);
    }

    void initPlayers().catch(() => undefined);

    return () => {
      cancelled = true;
      if (reconnectTimer) clearTimeout(reconnectTimer);
    };
  }, [sessionId, slotIndex]);

  // ─── Disconnected indicator debounce ─────────────────────────────────────

  useEffect(() => {
    const id = setTimeout(() => { setShowDisconnected(!liveConnected); }, liveConnected ? 0 : 3_000);
    return () => { clearTimeout(id); };
  }, [liveConnected]);

  // ─── Action handlers (admin only) ────────────────────────────────────────

  async function handleHintLocation(locationId: number): Promise<void> {
    if (!sessionId) return;
    const res = await apiFetch(
      `${env.apiBaseUrl}/sessions/${sessionId}/slots/${slotIndex}/hints/request`,
      {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ location_id: locationId, free: hintFree }),
      },
    );
    if (!res.ok) throw new Error(`hint location failed: ${res.status}`);
  }

  // Set the AP hint priority/status (priority/avoid/no_priority/unspecified) for a pending hint.
  // Optimistic update; the bridge push (SSE) reconciles the authoritative state.
  async function handleSetHintStatus(hint: HintEntry, status: number): Promise<void> {
    // A location id is unique within one game only: the hint is the one at this location in this world.
    const { locationId, findingPlayer } = hint;
    if (!sessionId) return;
    setHints((prev) =>
      prev
        ? {
            ...prev,
            hints: prev.hints.map((h) =>
              h.locationId === locationId && h.findingPlayer === findingPlayer
                ? { ...h, status, statusName: HINT_STATUS_NAMES[status] ?? h.statusName }
                : h,
            ),
          }
        : prev,
    );
    await apiFetch(`${env.apiBaseUrl}/sessions/${sessionId}/slots/${slotIndex}/hints/${locationId}`, {
      method: "PATCH",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ status, findingPlayer }),
    });
  }

  async function handleHintItem(itemName: string): Promise<void> {
    if (!sessionId || state.kind !== "data") return;
    // Gratuit (admin): `!admin /hint <player> <item>` hints the item for its owner without
    // being connected as that slot (no point cost) - relayed as a raw admin command.
    if (hintFree) {
      const res = await apiFetch(
        `${env.apiBaseUrl}/admin/sessions/${sessionId}/commands`,
        {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ command: adminCommand("hint", state.data.player, itemName) }),
        },
      );
      if (!res.ok) throw new Error(`hint item failed: ${res.status}`);
      return;
    }
    // Payant: the bridge connects AS this slot and sends `!hint <item>`, charging the slot's
    // points (story 9.30) - not a self-hint resolved against the bridge's own slot.
    const res = await apiFetch(
      `${env.apiBaseUrl}/sessions/${sessionId}/slots/${slotIndex}/hints/request-item`,
      {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ itemName, free: false }),
      },
    );
    if (!res.ok) throw new Error(`hint item failed: ${res.status}`);
  }

  async function sendBridgeCommand(command: string, actionId: string): Promise<void> {
    if (!sessionId) return;
    setActionLoading(actionId);
    setActionError(null);
    try {
      const res = await apiFetch(
        `${env.apiBaseUrl}/admin/sessions/${sessionId}/commands`,
        { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ command }) },
      );
      if (!res.ok) {
        const body: unknown = await res.json().catch(() => ({}));
        const detail =
          typeof body === "object" && body !== null
            ? hasStringProp(body, "error")
              ? body.error
              : hasStringProp(body, "message")
                ? body.message
                : null
            : null;
        throw new Error(detail ?? `Erreur ${res.status}`);
      }
    } catch (err) {
      setActionError(err instanceof Error ? err.message : "Erreur inconnue");
    } finally {
      setActionLoading(null);
    }
  }

  // ─── Render ───────────────────────────────────────────────────────────────

  if (sessionFetchError) {
    return (
      <div className="mx-auto max-w-sm py-20 text-center">
        <div className="mb-6 flex justify-center">
          <div className="flex size-16 items-center justify-center rounded-full border border-[color:var(--color-danger)]/30 bg-[color:var(--color-danger)]/5">
            <AlertTriangle aria-hidden className="size-7 text-[color:var(--color-danger)]" />
          </div>
        </div>
        <h1 className="font-heading text-xl font-bold text-foreground">Partie inaccessible</h1>
        <p className="mt-2 text-sm text-muted-foreground">{sessionFetchError}</p>
        <div className="mt-8">
          <Link
            className="inline-flex items-center gap-2 rounded bg-accent px-5 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-accent-hover"
            href={sourceHomeHref(source)}
          >
            <ArrowLeft aria-hidden className="size-4" />
            {source.kind === "run" ? "Retour à la partie" : "Retour à la session"}
          </Link>
        </div>
      </div>
    );
  }

  if (!sessionId) {
    return (
      <div className="mx-auto max-w-sm py-20 text-center">
        <Loader2 aria-hidden className="mx-auto size-8 animate-spin text-muted-foreground/40" />
        <p className="mt-4 text-sm text-muted-foreground">Chargement…</p>
      </div>
    );
  }

  const backHref = sourceHomeHref(source);

  return (
    <>
      {goalInfo ? (
        <GoalCelebration
          checksPercent={goalInfo.checksPercent}
          gameName={goalInfo.gameName}
          itemsPercent={goalInfo.itemsPercent}
          onDismiss={() => { setGoalInfo(null); }}
          playerAlias={goalInfo.playerAlias}
          slotName={goalInfo.slotName}
        />
      ) : null}

      {toastQueue.length > 0 ? (
        <ItemToast
          flags={toastQueue[0].flags}
          itemName={toastQueue[0].name}
          key={toastQueue[0].id}
          onDone={() => setToastQueue((prev) => prev.slice(1))}
        />
      ) : null}

      <section className="grid w-full gap-8 px-4 py-10">
        <header className="grid gap-3">
          <p className="text-sm font-semibold uppercase tracking-[0.18em] text-accent-warm">
            {readOnly ? "Partie" : "Ma partie"} · Slot {slotIndex}
          </p>
          <div className="flex flex-wrap items-start justify-between gap-4">
            <div>
              <div className="flex items-center gap-3">
                <h1 className="font-heading text-3xl font-bold leading-tight text-foreground sm:text-4xl">
                  {state.kind === "data" ? state.data.player : `Slot ${slotIndex}`}
                </h1>
                {showDisconnected ? (
                  <span className="inline-flex items-center gap-1.5 text-xs text-accent-warm">
                    <WifiOff aria-hidden="true" className="size-3.5" />
                    Reconnexion…
                  </span>
                ) : liveConnected ? (
                  <span className="inline-flex items-center gap-1.5 text-xs text-success">
                    <span aria-hidden="true" className="size-2 animate-pulse rounded-full bg-success" />
                    Live
                  </span>
                ) : null}
              </div>
              {state.kind === "data" ? (
                <p className="mt-1 font-mono text-sm text-muted-foreground">{state.data.game}</p>
              ) : null}
            </div>
            <RunSlotSwitcher currentSlot={slotIndex} ownSlotNames={ownSlotNames} sessionId={sessionId} source={source} />
          </div>
          <nav className="flex items-center justify-between gap-2 text-sm text-muted-foreground">
            <Link className="inline-flex items-center gap-1 hover:text-foreground" href={backHref}>
              <ArrowLeft aria-hidden="true" className="size-3.5" />
              {source.kind === "run" ? "Retour à la partie" : "Retour à la session"}
            </Link>
            {canToggleSpoilers && (
              <button
                className={`inline-flex items-center gap-1.5 rounded border px-2.5 py-1 text-xs font-semibold transition-colors ${
                  spoilersVisible
                    ? "border-accent-warm/40 bg-accent-warm/10 text-accent-warm hover:bg-accent-warm/20"
                    : "border-border bg-surface text-muted-foreground hover:border-accent hover:text-foreground"
                }`}
                onClick={() => { setSpoilersVisible((v) => !v); }}
                type="button"
              >
                {spoilersVisible
                  ? <EyeOff aria-hidden="true" className="size-3.5" />
                  : <Eye aria-hidden="true" className="size-3.5" />
                }
                {spoilersVisible ? "Masquer les spoils" : "Afficher les spoils"}
              </button>
            )}
          </nav>
        </header>

        {state.kind === "loading" ? (
          <div className="grid gap-6">
            <div className="flex items-center gap-3 rounded border border-border bg-surface p-6 text-sm text-muted-foreground">
              <Loader2 aria-hidden="true" className="size-5 animate-spin text-accent-text" />
              <ReachabilityComputingNote />
            </div>
            <div className="grid gap-4 sm:grid-cols-3">
              {[0, 1, 2].map((i) => (
                <div key={i} className="rounded border border-border bg-surface p-4">
                  <div className="mb-3 h-4 w-28 animate-pulse rounded bg-surface-2" />
                  <div className="grid gap-2">
                    {[0, 1, 2].map((j) => (
                      <div key={j} className="h-3 animate-pulse rounded bg-surface-2" style={{ width: `${60 + j * 15}%` }} />
                    ))}
                  </div>
                </div>
              ))}
            </div>
          </div>
        ) : null}

        {state.kind === "imported" ? (
          <div className="flex items-start gap-3 rounded border border-border bg-surface p-4 text-sm text-muted-foreground">
            <Info aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-accent-text" />
            <div className="grid gap-0.5">
              <p className="font-medium text-foreground">Progression détaillée indisponible</p>
              <ImportedSeedNote />
            </div>
          </div>
        ) : null}

        {state.kind === "paused" ? (
          <div className="flex items-start gap-3 rounded border border-border bg-surface p-4 text-sm text-muted-foreground">
            <WifiOff aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-accent-warm" />
            <div>
              <p className="font-medium text-foreground">Partie en pause</p>
              <p className="mt-0.5">La session n&apos;est pas active. Redémarre la partie depuis la page principale pour accéder à ta progression en direct.</p>
            </div>
          </div>
        ) : null}

        {state.kind === "error" ? (
          <div className="grid gap-4">
            <div className="flex items-start gap-3 rounded border border-danger/40 bg-danger/5 p-4 text-sm text-danger">
              <AlertTriangle aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
              {state.message}
            </div>
            <button
              className="inline-flex w-fit items-center gap-2 rounded border border-border bg-surface px-4 py-2 text-sm font-semibold text-foreground hover:border-accent"
              onClick={() => { void fetchReachability(); }}
              type="button"
            >
              <RefreshCw aria-hidden="true" className="size-4" />
              Réessayer
            </button>
          </div>
        ) : null}

        {/* Story 53.9: another player's slot, read-only. */}
        {readOnly && slotName !== null ? (
          <p className="flex items-center gap-2 rounded border border-border bg-surface px-4 py-2.5 text-sm text-muted-foreground" data-read-only="">
            <Eye aria-hidden="true" className="size-4 shrink-0 text-accent-text" />
            Slot de {slotOwnerLabels[slotName] ?? slotName} - lecture seule
          </p>
        ) : null}

        {/* Story 52.4: the Passeur, only while this slot is in BK and another world holds what it waits for. */}
        {/* Story 52.5: what the Passeur opened in this player's world while they were away. */}
        {sessionId && !readOnly ? <PasseurNoticeCard sessionId={sessionId} /> : null}
        {sessionId && !readOnly ? <PasseurPanel sessionId={sessionId} slotIndex={slotIndex} /> : null}
        {/* Story 52.6: « Je pars » - the staff (the owner) is told and may release the world. */}
        {sessionId && !readOnly ? <LeaveButton sessionId={sessionId} slotIndex={slotIndex} /> : null}

        {/* Tab bar */}
        <div className={`-mx-4 flex items-stretch gap-0 overflow-x-auto border-b border-border bg-surface px-4 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden${state.kind === "paused" || state.kind === "imported" ? " hidden" : ""}`}>
          {TABS.map((tab) => {
            const data = state.kind === "data" ? state.data : null;
            const sub =
              tab.id === "checks" && data
                ? { main: `${data.counts.checked} / ${data.counts.total}`, highlight: data.counts.reachable_now > 0 ? `${data.counts.reachable_now} faisables` : null }
                : tab.id === "items" && data
                  ? { main: String(countItems(data.items_received)), highlight: null }
                  : tab.id === "spheres" && data?.spheres && data.spheres.length > 0
                    ? { main: `${data.spheres.filter((s) => s.status === "past").length} / ${data.spheres.length}`, highlight: null }
                  : tab.id === "indices" && hints != null && hints.hints.length > 0
                    ? { main: String(hints.hints.length), highlight: null }
                    : null;
            return (
              <button
                className={`inline-flex shrink-0 flex-col items-start justify-center px-4 py-2.5 text-sm font-medium transition-colors ${
                  activeTab === tab.id
                    ? "border-b-2 border-accent-text text-foreground"
                    : "text-muted-foreground hover:text-foreground"
                }`}
                key={tab.id}
                onClick={() => { switchTab(tab.id); }}
                type="button"
              >
                <span className="flex items-center gap-1.5">
                  <tab.icon aria-hidden="true" className="size-3.5 shrink-0" />
                  {tab.label}
                </span>
                {sub ? (
                  <span className="flex items-center gap-1.5 text-xs font-normal">
                    <span className={activeTab === tab.id ? "text-muted-foreground" : "text-muted-foreground/60"}>
                      {sub.main}
                    </span>
                    {sub.highlight ? (
                      <span className="text-success">{sub.highlight}</span>
                    ) : null}
                  </span>
                ) : null}
              </button>
            );
          })}
        </div>

        {state.kind === "data" ? (
          <div className="grid gap-6">
            {/* Checks tab */}
            {activeTab === "checks" ? (
              <div className="grid gap-6">
                <div className="flex flex-wrap items-center gap-2">
                  {state.data.cached ? (
                    <span className="inline-flex items-center gap-1 rounded border border-border px-2 py-0.5 text-xs text-muted-foreground">
                      <Clock aria-hidden="true" className="size-3" />
                      Résultat mis en cache
                    </span>
                  ) : null}
                  {refreshing || computingTick > 0 ? (
                    <span className="inline-flex items-center gap-1.5 text-xs text-muted-foreground">
                      <Loader2 aria-hidden="true" className="size-3.5 animate-spin" />
                      Actualisation…
                    </span>
                  ) : null}
                  <div className="ml-auto flex items-center gap-2">
                    <FanfarePicker />
                    <button
                      className="inline-flex items-center gap-1.5 rounded border border-border bg-surface px-3 py-1.5 text-xs font-semibold text-foreground hover:border-accent disabled:opacity-50"
                      disabled={refreshing}
                      onClick={() => { void fetchReachability(); }}
                      type="button"
                    >
                      <RefreshCw aria-hidden="true" className={`size-3.5 ${refreshing ? "animate-spin" : ""}`} />
                      Recalculer
                    </button>
                  </div>
                  {goalReached && (
                    <button
                      className="inline-flex items-center gap-1.5 rounded border border-amber-500/40 bg-amber-500/10 px-3 py-1.5 text-xs font-semibold text-amber-400 hover:bg-amber-500/20"
                      onClick={() => {
                        const checksPercent = Math.round((state.data.counts.checked / Math.max(1, state.data.counts.total)) * 100);
                        const itemsPercent = receivedItemsPercent(state.data.items_received, state.data.items_not_received);
                        setGoalInfo({
                          slotName: state.data.player,
                          playerAlias: slotOwnersRef.current[state.data.player] ?? undefined,
                          gameName: state.data.game,
                          checksPercent,
                          itemsPercent,
                        });
                      }}
                      type="button"
                    >
                      🏆 Célébration
                    </button>
                  )}
                </div>
                <div className="grid gap-6 lg:grid-cols-2">
                  <CheckListPanel
                    checks={state.data.reachable_unchecked}
                    currentSlot={Number(slotIndex)}
                    emptyMessage="Aucun check faisable avec les items actuels."
                    hideSpoilers={hideSpoilers}
                    hintCost={hints?.hintCost ?? 0}
                    hintFree={isAdminUser ? hintFree : false}
                    onHintRequest={readOnly ? undefined : handleHintLocation}
                    onToggleSetAside={readOnly ? undefined : setAside.toggle}
                    pelleHint={readOnly ? undefined : pelleHints.location}
                    excludedIds={setAside.excludedIds}
                    setAsideIds={setAside.ids}
                    title="Checks faisables maintenant"
                    variant="reachable"
                  />
                  <CheckListPanel
                    checks={state.data.unreachable_unchecked}
                    currentSlot={Number(slotIndex)}
                    emptyMessage="Tous les checks sont faisables !"
                    hideSpoilers={hideSpoilers}
                    hintCost={hints?.hintCost ?? 0}
                    hintFree={isAdminUser ? hintFree : false}
                    onHintRequest={readOnly ? undefined : handleHintLocation}
                    onToggleSetAside={readOnly ? undefined : setAside.toggle}
                    pelleHint={readOnly ? undefined : pelleHints.location}
                    excludedIds={setAside.excludedIds}
                    setAsideIds={setAside.ids}
                    title="Checks non faisables"
                    variant="unreachable"
                  />
                </div>
              </div>
            ) : null}

            {/* Sphères tab */}
            {activeTab === "spheres" ? (
              state.data.spheres && state.data.spheres.length > 0 ? (
                <SphereLine currentSlot={Number(slotIndex)} hideItems={hideSpoilers} spheres={state.data.spheres} />
              ) : (
                <p className="text-sm text-muted-foreground">Aucune donnée de sphères disponible.</p>
              )
            ) : null}

            {/* Indices tab */}
            {activeTab === "indices" ? (
              hints ? (
                <HintsPanel
                  data={hints}
                  hintFree={isAdminUser ? hintFree : undefined}
                  onSetStatus={readOnly ? undefined : (hint, st) => { void handleSetHintStatus(hint, st); }}
                  onToggleFree={isAdminUser ? () => { setHintFree((f) => !f); } : undefined}
                />
              ) : (
                <p className="text-sm text-muted-foreground">Chargement des indices…</p>
              )
            ) : null}

            {/* Actions tab - admin only */}
            {activeTab === "action" && isAdminUser ? (
              <div className="grid gap-6">
                {actionError ? (
                  <p className="rounded border border-danger/40 bg-danger/10 px-4 py-2.5 text-sm text-danger">{actionError}</p>
                ) : null}

                {/* Actions immédiates */}
                <section className="grid gap-3">
                  <h3 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Actions immédiates</h3>
                  <div className="grid gap-3 sm:grid-cols-2">
                    {([
                      { id: "collect",        label: "Collect",           icon: Download,       description: "Collecte tous les items en attente pour ce slot." },
                      { id: "release",        label: "Release",           icon: SendHorizontal, description: "Envoie tous les items restants de ce slot vers leurs destinations." },
                      { id: "allow_release",  label: "Autoriser Release", icon: ShieldCheck,    description: "Autorise le joueur à utiliser la commande !release." },
                      { id: "forbid_release", label: "Interdire Release", icon: ShieldOff,      description: "Retire l'autorisation d'utiliser la commande !release." },
                    ] as const).map((action) => {
                      const isLoading = actionLoading === action.id;
                      return (
                        <div className="flex flex-col gap-3 rounded border border-border bg-surface p-4" key={action.id}>
                          <div className="flex items-start gap-3">
                            <div className="flex size-8 shrink-0 items-center justify-center rounded border border-border bg-surface-2">
                              <action.icon aria-hidden="true" className="size-4 text-muted-foreground" />
                            </div>
                            <div className="grid gap-0.5">
                              <p className="text-sm font-semibold text-foreground">{action.label}</p>
                              <p className="text-xs text-muted-foreground">{action.description}</p>
                            </div>
                          </div>
                          <button
                            className="inline-flex w-full items-center justify-center gap-2 rounded border border-border bg-surface-2 px-4 py-2 text-sm font-medium text-foreground transition-colors hover:border-accent hover:bg-surface-2 disabled:cursor-not-allowed disabled:opacity-50"
                            disabled={actionLoading !== null}
                            onClick={() => {
                              // Raw server commands: the slot name is the rest of the line, never quoted.
                              const cmd = rawAdminCommand(action.id, state.data.player);
                              void sendBridgeCommand(cmd, action.id);
                            }}
                            type="button"
                          >
                            {isLoading
                              ? <Loader2 aria-hidden="true" className="size-3.5 animate-spin" />
                              : <action.icon aria-hidden="true" className="size-3.5" />}
                            {action.label}
                          </button>
                        </div>
                      );
                    })}
                  </div>
                </section>

                {/* Envoyer un item */}
                <section className="rounded border border-border bg-surface p-5">
                  <div className="mb-4 flex items-center gap-2">
                    <Gift aria-hidden="true" className="size-4 text-muted-foreground" />
                    <h3 className="text-sm font-semibold text-foreground">Envoyer un item</h3>
                  </div>
                  {(() => {
                    const q = itemSearch.trim().toLowerCase();
                    const suggestions = q.length === 0 ? [] : Array.from(
                      new Map(
                        [...state.data.items_received, ...state.data.items_not_received]
                          .map((i) => [i.id, i])
                      ).values()
                    ).filter((i) => i.name.toLowerCase().includes(q)).slice(0, 8);
                    const isLoading = actionLoading === "send_item";
                    const canSubmit = itemSearch.trim().length > 0 && itemQty >= 1;
                    return (
                      <div className="flex flex-wrap gap-2">
                        <div className="relative min-w-0 flex-1">
                          {itemSuggestOpen && suggestions.length > 0 ? (
                            <ul className="absolute bottom-full left-0 right-0 z-10 mb-1 max-h-52 overflow-y-auto rounded border border-border bg-surface shadow-lg">
                              {suggestions.map((item) => (
                                <li key={item.id}>
                                  <button
                                    className="w-full px-3 py-2 text-left text-sm text-foreground hover:bg-surface-2"
                                    onMouseDown={(e) => {
                                      e.preventDefault();
                                      setItemSearch(item.name);
                                      setItemSuggestOpen(false);
                                    }}
                                    type="button"
                                  >
                                    {item.name}
                                  </button>
                                </li>
                              ))}
                            </ul>
                          ) : null}
                          <input
                            className="h-8 w-full rounded border border-border bg-surface-2 px-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-accent focus:outline-none"
                            onBlur={() => { setItemSuggestOpen(false); }}
                            onChange={(e) => { setItemSearch(e.target.value); setItemSuggestOpen(true); }}
                            onFocus={() => { setItemSuggestOpen(true); }}
                            placeholder="Nom de l'item…"
                            type="text"
                            value={itemSearch}
                          />
                        </div>
                        <input
                          className="h-8 w-20 rounded border border-border bg-surface-2 px-3 text-sm text-foreground focus:border-accent focus:outline-none"
                          min={1}
                          onChange={(e) => { setItemQty(Math.max(1, parseInt(e.target.value, 10) || 1)); }}
                          title="Quantité"
                          type="number"
                          value={itemQty}
                        />
                        <button
                          className="inline-flex items-center gap-2 rounded border border-border bg-surface-2 px-4 py-1.5 text-sm font-medium text-foreground transition-colors hover:border-accent hover:bg-surface-2 disabled:cursor-not-allowed disabled:opacity-50"
                          disabled={!canSubmit || actionLoading !== null}
                          onClick={() => {
                            const cmd = itemQty > 1
                              ? adminCommand("send_multiple", itemQty, state.data.player, itemSearch.trim())
                              : adminCommand("send", state.data.player, itemSearch.trim());
                            void sendBridgeCommand(cmd, "send_item");
                          }}
                          type="button"
                        >
                          {isLoading
                            ? <Loader2 aria-hidden="true" className="size-3.5 animate-spin" />
                            : <SendHorizontal aria-hidden="true" className="size-3.5" />}
                          Envoyer
                        </button>
                      </div>
                    );
                  })()}
                </section>

                {/* Déclencher une localisation */}
                <section className="rounded border border-border bg-surface p-5">
                  <div className="mb-4 flex items-center gap-2">
                    <MapPin aria-hidden="true" className="size-4 text-muted-foreground" />
                    <h3 className="text-sm font-semibold text-foreground">Déclencher une localisation</h3>
                  </div>
                  {(() => {
                    const q = locationSearch.trim().toLowerCase();
                    const suggestions = q.length === 0 ? [] : [
                      ...state.data.reachable_unchecked,
                      ...state.data.unreachable_unchecked,
                    ].filter((c) => c.name.toLowerCase().includes(q)).slice(0, 8);
                    const isLoading = actionLoading === "send_location";
                    const canSubmit = locationSearch.trim().length > 0;
                    return (
                      <div className="flex gap-2">
                        <div className="relative min-w-0 flex-1">
                          {locationSuggestOpen && suggestions.length > 0 ? (
                            <ul className="absolute bottom-full left-0 right-0 z-10 mb-1 max-h-52 overflow-y-auto rounded border border-border bg-surface shadow-lg">
                              {suggestions.map((check) => (
                                <li key={check.id}>
                                  <button
                                    className="w-full px-3 py-2 text-left text-sm text-foreground hover:bg-surface-2"
                                    onMouseDown={(e) => {
                                      e.preventDefault();
                                      setLocationSearch(check.name);
                                      setLocationSuggestOpen(false);
                                    }}
                                    type="button"
                                  >
                                    {check.name}
                                  </button>
                                </li>
                              ))}
                            </ul>
                          ) : null}
                          <input
                            className="h-8 w-full rounded border border-border bg-surface-2 px-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-accent focus:outline-none"
                            onBlur={() => { setLocationSuggestOpen(false); }}
                            onChange={(e) => { setLocationSearch(e.target.value); setLocationSuggestOpen(true); }}
                            onFocus={() => { setLocationSuggestOpen(true); }}
                            placeholder="Nom de la localisation…"
                            type="text"
                            value={locationSearch}
                          />
                        </div>
                        <button
                          className="inline-flex items-center gap-2 rounded border border-border bg-surface-2 px-4 py-1.5 text-sm font-medium text-foreground transition-colors hover:border-accent hover:bg-surface-2 disabled:cursor-not-allowed disabled:opacity-50"
                          disabled={!canSubmit || actionLoading !== null}
                          onClick={() => { void sendBridgeCommand(adminCommand("send_location", state.data.player, locationSearch.trim()), "send_location"); }}
                          type="button"
                        >
                          {isLoading
                            ? <Loader2 aria-hidden="true" className="size-3.5 animate-spin" />
                            : <MapPin aria-hidden="true" className="size-3.5" />}
                          Déclencher
                        </button>
                      </div>
                    );
                  })()}
                </section>

                {/* Alias du joueur */}
                <section className="rounded border border-border bg-surface p-5">
                  <div className="mb-4 flex flex-wrap items-center gap-2">
                    <Tag aria-hidden="true" className="size-4 text-muted-foreground" />
                    <h3 className="text-sm font-semibold text-foreground">Alias du joueur</h3>
                    <span className="ml-1 font-mono text-xs text-muted-foreground">
                      Actuellement : {state.data.player}
                    </span>
                  </div>
                  <div className="flex gap-2">
                    <input
                      className="h-8 min-w-0 flex-1 rounded border border-border bg-surface-2 px-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-accent focus:outline-none"
                      onChange={(e) => { setAliasInput(e.target.value); }}
                      placeholder="Nouvel alias…"
                      type="text"
                      value={aliasInput}
                    />
                    <button
                      className="inline-flex items-center gap-2 rounded border border-border bg-surface-2 px-4 py-1.5 text-sm font-medium text-foreground transition-colors hover:border-accent hover:bg-surface-2 disabled:cursor-not-allowed disabled:opacity-50"
                      disabled={aliasInput.trim().length === 0 || actionLoading !== null}
                      onClick={() => { void sendBridgeCommand(rawAdminCommand("alias", `${state.data.player} ${aliasInput.trim()}`), "alias"); }}
                      type="button"
                    >
                      {actionLoading === "alias"
                        ? <Loader2 aria-hidden="true" className="size-3.5 animate-spin" />
                        : <Tag aria-hidden="true" className="size-3.5" />}
                      Définir
                    </button>
                  </div>
                </section>
              </div>
            ) : null}

            {/* Items tab */}
            {activeTab === "items" ? (
              <div className="grid gap-6 lg:grid-cols-2">
                {/* Story 41.4: bounties in pelles on the items still missing, when the party has them. */}
                {sessionId && !readOnly ? (
                  <div className="lg:col-span-2">
                    <ItemBountiesPanel
                      missingItems={(state.data.items_not_received ?? []).map((item) => item.name)}
                      sessionId={sessionId}
                      slotIndex={slotIndex}
                    />
                  </div>
                ) : null}
                <ItemListPanel
                  emptyMessage="Aucun item reçu."
                  hideSpoilers={hideSpoilers}
                  itemLocations={itemLocations}
                  items={state.data.items_received}
                  title="Items reçus"
                  variant="received"
                />
                <ItemListPanel
                  emptyMessage="Tous les items ont été reçus !"
                  hideSpoilers={hideSpoilers}
                  hintCost={hints?.hintCost ?? 0}
                  hintFree={isAdminUser ? hintFree : false}
                  itemLocations={itemLocations}
                  items={state.data.items_not_received ?? []}
                  onHintRequest={readOnly ? undefined : handleHintItem}
                  pelleHint={readOnly ? undefined : pelleHints.item}
                  title="Items non reçus"
                  variant="not-received"
                />
              </div>
            ) : null}
          </div>
        ) : null}

        {/* Story 54.10: the slot's tracker, connected by itself; mounted on first opening, then kept. */}
        {hasTracker && tracker !== undefined && (trackerOpened || activeTab === "tracker") ? (
          <SlotTrackerPanel
            gameName={ownSlots?.find((slot) => slot.name === slotName)?.game ?? ""}
            packs={trackerPacks}
            tracker={tracker}
            visible={activeTab === "tracker"}
          />
        ) : null}
      </section>
    </>
  );
}
