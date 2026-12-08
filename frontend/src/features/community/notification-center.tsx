"use client";

import { useEffect, useRef, useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Bell, Loader2 } from "lucide-react";

import { useAuth } from "@/features/auth/auth-context";
import { hasNumberProp, hasStringProp } from "@/lib/type-guards";
import {
  fetchNotificationStreamToken,
  fetchNotifications,
  markAllNotificationsRead,
  markNotificationRead,
  type NotificationItem,
} from "./notifications-api";
import { friendActivityTitle, sectionsOf, timeLabel, weeklyDuelResultTitle } from "./notification-content";
import { NotificationRow } from "./notification-row";

const QUERY_KEY = ["community-notifications"] as const;
const STALE_TIME = 20_000;
const POLL_INTERVAL = 60_000;

/** The bell + dropdown in the header for an authenticated user. Polls, and live-pushes via Mercure. */
export function NotificationCenter() {
  const { user } = useAuth();
  const userId = user?.id ?? null;
  const queryClient = useQueryClient();
  const [open, setOpen] = useState(false);
  // The clock the periods and times are read against: taken when the bell opens, never during a render.
  const [openedAt, setOpenedAt] = useState<Date | null>(null);
  const containerRef = useRef<HTMLDivElement>(null);

  const { data } = useQuery({
    queryKey: QUERY_KEY,
    queryFn: () => fetchNotifications(),
    enabled: userId !== null,
    staleTime: STALE_TIME,
    refetchInterval: POLL_INTERVAL,
  });

  // Live push: subscribe to the user's private Mercure topic; the 60 s poll is the fallback.
  useEffect(() => {
    if (userId === null) return;
    let cancelled = false;
    let es: EventSource | null = null;
    void (async () => {
      const stream = await fetchNotificationStreamToken();
      if (cancelled || stream === null || stream.hubUrl === "") return;
      const url = new URL(stream.hubUrl);
      url.searchParams.set("topic", stream.topic);
      url.searchParams.set("authorization", stream.token);
      es = new EventSource(url.toString());
      es.onmessage = () => {
        void queryClient.invalidateQueries({ queryKey: QUERY_KEY });
      };
      // Stop the browser's automatic reconnect loop on a rejected/dropped private subscription
      // (e.g. an expired token); the 60 s poll keeps the center fresh as the fallback.
      es.onerror = () => {
        es?.close();
        es = null;
      };
    })();
    return () => {
      cancelled = true;
      es?.close();
    };
  }, [userId, queryClient]);

  // Close the dropdown on an outside click.
  useEffect(() => {
    if (!open) return;
    function onClick(event: MouseEvent): void {
      if (containerRef.current && event.target instanceof Node && !containerRef.current.contains(event.target)) {
        setOpen(false);
      }
    }
    document.addEventListener("mousedown", onClick);
    return () => document.removeEventListener("mousedown", onClick);
  }, [open]);

  if (userId === null) return null;

  const items = data?.items ?? [];
  const unread = data?.unreadCount ?? 0;
  const now = openedAt ?? new Date(0);

  async function markRead(row: NotificationItem[]): Promise<void> {
    const unreadIds = row.filter((item) => !item.read).map((item) => item.id);
    if (unreadIds.length === 0) return;
    await Promise.all(unreadIds.map((id) => markNotificationRead(id)));
    await queryClient.invalidateQueries({ queryKey: QUERY_KEY });
  }

  async function handleMarkAll(): Promise<void> {
    await markAllNotificationsRead();
    await queryClient.invalidateQueries({ queryKey: QUERY_KEY });
  }

  return (
    <div className="relative" ref={containerRef}>
      <button
        aria-expanded={open}
        aria-label={unread > 0 ? `Notifications (${unread} non lues)` : "Notifications"}
        className="relative inline-flex size-11 items-center justify-center rounded-lg border border-border text-muted-foreground transition-colors hover:border-accent hover:text-foreground"
        onClick={() => {
          setOpenedAt(new Date());
          setOpen((v) => !v);
        }}
        type="button"
      >
        <Bell aria-hidden className="size-5" />
        {unread > 0 ? (
          <span className="absolute -right-1 -top-1 inline-flex min-w-5 items-center justify-center rounded-full bg-accent px-1 text-[11px] font-bold text-white">
            {unread > 9 ? "9+" : unread}
          </span>
        ) : null}
      </button>

      {open ? (
        <div className="absolute right-0 z-50 mt-2 w-[min(25rem,calc(100vw-2rem))] overflow-hidden rounded-xl border border-border bg-surface shadow-xl">
          <div className="flex items-center justify-between border-b border-border px-4 py-2.5">
            <span className="font-heading text-sm font-semibold text-foreground">Notifications</span>
            {unread > 0 ? (
              <button
                className="text-xs font-semibold text-accent-text hover:underline"
                onClick={() => void handleMarkAll()}
                type="button"
              >
                Tout marquer comme lu
              </button>
            ) : null}
          </div>

          {data === undefined ? (
            <p className="flex items-center gap-2 px-4 py-6 text-sm text-muted-foreground">
              <Loader2 aria-hidden className="size-4 animate-spin" /> Chargement…
            </p>
          ) : items.length === 0 ? (
            <p className="px-4 py-6 text-sm text-muted-foreground">Aucune notification.</p>
          ) : (
            <div className="max-h-[32rem] overflow-y-auto">
              {/* Story 30.48: by period, the kudos of a day on one row. */}
              {sectionsOf(items, now).map((section) => (
                <section aria-label={section.label} key={section.label}>
                  <h3 className="border-t border-border px-4 pb-1 pt-3 text-[11px] font-semibold uppercase tracking-wide text-muted-foreground first:border-t-0">
                    {section.label}
                  </h3>
                  <ul role="list">
                    {section.rows.map((row) => {
                      const first = row.items[0];
                      if (first === undefined) return null;
                      return (
                        <li key={row.key}>
                          <NotificationRow
                            fallback={messageFor(first)}
                            href={hrefFor(first)}
                            items={row.items}
                            onRead={() => void markRead(row.items)}
                            onSelect={() => {
                              setOpen(false);
                              void markRead(row.items);
                            }}
                            timeLabel={timeLabel(first.createdAt, now)}
                          />
                        </li>
                      );
                    })}
                  </ul>
                </section>
              ))}
            </div>
          )}
        </div>
      ) : null}
    </div>
  );
}

function actorName(item: NotificationItem): string {
  return item.actor?.displayName ?? item.actor?.slug ?? "Quelqu'un";
}

/** Story 43.28: the moments of a personal run, as one plain sentence. */
function runMomentMessage(item: NotificationItem): string {
  const run = hasStringProp(item.data, "runTitle") && item.data.runTitle !== "" ? `« ${item.data.runTitle} »` : null;
  switch (item.type) {
    case "run_games_chosen":
      return `${actorName(item)} a choisi ses jeux${run !== null ? ` dans ${run}` : ""}`;
    case "run_started":
      return `${run ?? "Ta partie"} est lancée : à toi de jouer`;
    case "run_all_ready":
      // Story 16.23: every player of the member's draft run is ready.
      return `Tout le monde est prêt dans ${run ?? "ta partie"} : tu peux lancer`;
    default:
      return `Le récap de ${run ?? "ta partie"} est prêt`;
  }
}

export function messageFor(item: NotificationItem): string {
  switch (item.type) {
    case "friend_request_received":
      return `${actorName(item)} t'a envoyé une demande d'ami`;
    case "friend_request_accepted":
      return `${actorName(item)} a accepté ta demande d'ami`;
    case "run_invitation":
      // Story 43.1: answered on « Mes parties ».
      return hasStringProp(item.data, "runTitle") && item.data.runTitle !== ""
        ? `${actorName(item)} t'invite dans « ${item.data.runTitle} »`
        : `${actorName(item)} t'invite dans sa partie`;
    case "run_joined":
      // Story 43.14, 43.28: a member joined the member's run, by any road.
      return hasStringProp(item.data, "runTitle") && item.data.runTitle !== ""
        ? `${actorName(item)} a rejoint « ${item.data.runTitle} »`
        : `${actorName(item)} a rejoint ta partie`;
    case "run_games_chosen":
    case "run_started":
    case "run_all_ready":
    case "run_recap_ready":
      return runMomentMessage(item);
    case "weekly_duel":
      // Story 43.15: answered on the weekly run's page or on « Mon compte ».
      return hasStringProp(item.data, "gameName") && item.data.gameName !== ""
        ? `${actorName(item)} te défie sur l'hebdo ${item.data.gameName}`
        : `${actorName(item)} te défie sur l'hebdo`;
    case "run_listing_expired":
      // Story 43.17: the run went back to invitations only.
      return hasStringProp(item.data, "runTitle") && item.data.runTitle !== ""
        ? `Ton annonce pour « ${item.data.runTitle} » a expiré`
        : "Ton annonce a expiré";
    case "weekly_duel_result":
      return weeklyDuelResultTitle(item.data).map((segment) => segment.text).join("");
    case "run_nudge":
      // Story 43.12: a co-player waits for the member's next session.
      return hasStringProp(item.data, "runTitle") && item.data.runTitle !== ""
        ? `${actorName(item)} attend ta prochaine session dans « ${item.data.runTitle} »`
        : `${actorName(item)} attend ta prochaine session`;
    case "friend_activity":
      // Story 43.11b: a starred friend registered, launched a session or reached a goal.
      return friendActivityTitle(item.data, actorName(item))
        // The name comes first; any other name in bold is a title, quoted.
        .map((segment, index) => (index > 0 && segment.strong === true ? `« ${segment.text} »` : segment.text))
        .join("");
    case "comment_received":
      return `${actorName(item)} a commenté ton profil`;
    case "kudos_received":
      return hasStringProp(item.data, "targetType") && item.data.targetType === "achievement"
        ? `${actorName(item)} a aimé un de tes succès`
        : `${actorName(item)} a aimé une de tes runs`;
    case "achievement_unlocked":
      return "Nouveau succès débloqué \u{1F3C6}";
    case "account_flagged":
      return hasStringProp(item.data, "displayName") && item.data.displayName !== ""
        ? `Compte à examiner : ${item.data.displayName}`
        : "Un compte a atteint le seuil de modération";
    case "moderation_reply":
      return "La modération t'a répondu";
    case "pelles_adjusted": {
      // Story 41.1: an admin credited or debited the member's pelles; the reason is theirs to read.
      const amount = hasNumberProp(item.data, "amount") ? item.data.amount : 0;
      // Story 41.2: event pelles name their event.
      const event = hasStringProp(item.data, "eventTitle") && item.data.eventTitle !== "" ? ` pour « ${item.data.eventTitle} »` : "";
      // Story 41.38: a private run's bounties move its bronze. Story 41.71: an event's pelles are its silver.
      const bronze = hasStringProp(item.data, "kind") && item.data.kind === "bronze" ? " de bronze" : "";
      const tier = event !== "" ? " d'argent" : bronze;
      const what = `${Math.abs(amount)} ${Math.abs(amount) > 1 ? "pelles" : "pelle"}${tier}${event}`;
      const reason = hasStringProp(item.data, "reason") && item.data.reason !== "" ? ` : ${item.data.reason}` : "";
      return amount < 0 ? `L'équipe t'a retiré ${what}${reason}` : `Tu as reçu ${what}${reason}`;
    }
    case "cosmetic_unlocked": {
      // Story 41.28: a cosmetic won through an achievement or a quest.
      const label = hasStringProp(item.data, "label") ? item.data.label : "Un cosmétique";
      const source = hasStringProp(item.data, "source") ? item.data.source : "";
      const kind = source === "quest" ? "quête" : source === "collection" ? "collection" : "succès";
      const from = hasStringProp(item.data, "sourceLabel") ? ` (${kind} « ${item.data.sourceLabel} »)` : "";
      return `Débloqué : ${label}${from}`;
    }
    case "collection_completed": {
      // Story 30.52: a collection of achievements completed.
      const name = hasStringProp(item.data, "name") && item.data.name !== "" ? ` : ${item.data.name}` : "";
      return `Collection complète${name} \u{1F3C6}`;
    }
    case "quests_renewed": {
      // Story 41.17: the quests of the new week are out.
      const count = hasNumberProp(item.data, "count") ? item.data.count : 0;
      const max = hasNumberProp(item.data, "maxPelles") ? item.data.maxPelles : 0;
      const quests = count > 0 ? ` : ${count} ${count > 1 ? "quêtes" : "quête"}` : "";
      const pelles = max > 0 ? `, jusqu'à ${max} pelles` : "";
      // Story 41.69: the collective quest, apart.
      const collective = hasStringProp(item.data, "collective") && item.data.collective !== "" ? `, et une quête collective : ${item.data.collective}` : "";
      return `Nouvelles quêtes de la semaine${quests}${pelles}${collective}`;
    }
    case "moderation_warning":
      return hasStringProp(item.data, "reason") && item.data.reason !== ""
        ? `Avertissement de la modération : ${item.data.reason}`
        : "La modération t'a envoyé un avertissement";
    case "slot_unblocked": {
      // Story 40.1: a slot of a private run left a real BK.
      const runTitle = hasStringProp(item.data, "runTitle") && item.data.runTitle !== "" ? item.data.runTitle : null;
      if (runTitle === null) {
        return "Tu n'es plus bloqué dans ta partie";
      }
      const slot = hasStringProp(item.data, "slotName") && item.data.slotName !== "" ? ` (${item.data.slotName})` : "";
      const count = hasNumberProp(item.data, "reachableNow") ? item.data.reachableNow : null;
      const checks = count === null ? "" : ` : ${count} ${count > 1 ? "checks accessibles" : "check accessible"}`;
      return `Tu n'es plus bloqué dans « ${runTitle} »${slot}${checks}`;
    }
    case "generation_failed": {
      const runTitle =
        hasStringProp(item.data, "runTitle") && item.data.runTitle !== "" ? ` « ${item.data.runTitle} »` : "";
      if (
        hasStringProp(item.data, "role") &&
        item.data.role === "player" &&
        hasStringProp(item.data, "slotName") &&
        item.data.slotName !== ""
      ) {
        return `Ta config (slot « ${item.data.slotName} ») a fait échouer la génération de la partie${runTitle}`;
      }
      return `La génération de la partie${runTitle} a échoué`;
    }
    case "apworld_incident_opened": {
      // Stories 38.4 and 38.6: say which problem it is - an update that could not go through is not a
      // broken apworld, and a real generation failing is not the import test.
      const incidentType = hasStringProp(item.data, "incidentType") ? item.data.incidentType : "";
      const problem =
        incidentType === "update_rejected"
          ? "Mise à jour rejetée"
          : incidentType === "update_ambiguous"
            ? "Mise à jour à arbitrer"
            : incidentType === "default_yaml_failure"
              ? "Échec avec le YAML par défaut"
              : incidentType === "image_regression"
                ? "Régression d'image"
                : incidentType === "required_file"
                  ? "Fichier requis à la génération"
                  : "Apworld en échec";
      return hasStringProp(item.data, "gameName") && item.data.gameName !== ""
        ? `${problem} : ${item.data.gameName}`
        : "Un apworld est en échec";
    }
    case "departure_requested": {
      // Story 52.6: a player left; the staff (the owner of a private run) may release their world.
      const player = hasStringProp(item.data, "playerName") && item.data.playerName !== "" ? item.data.playerName : "Un joueur";
      return `${player} a quitté la partie : libérer son monde ?`;
    }
    case "passeur_opened": {
      // Story 52.4: a blocked player paid the Passeur to open a chest of the member's world.
      const buyer = hasStringProp(item.data, "buyerName") && item.data.buyerName !== "" ? item.data.buyerName : "un joueur";
      return `Le Passeur a ouvert un coffre de ton monde pour ${buyer}`;
    }
    case "event_games_selected":
    case "event_games_updated": {
      // Story 57.5: the games of an evening the member is registered to.
      const event = hasStringProp(item.data, "eventTitle") && item.data.eventTitle !== "" ? `« ${item.data.eventTitle} »` : "ta soirée";
      return item.type === "event_games_updated" ? `Le programme de ${event} change` : `Au programme de ${event}`;
    }
    case "survey_opened":
    case "survey_reminder": {
      // Story 51.3: a survey of one of the member's events opened, or still waits for their answer.
      const survey = hasStringProp(item.data, "surveyTitle") && item.data.surveyTitle !== "" ? `« ${item.data.surveyTitle} »` : "un sondage";
      return item.type === "survey_reminder" ? `Tu n'as pas encore répondu à ${survey}` : `Nouveau sondage : ${survey}`;
    }
    case "game_apworld_updated": {
      // Story 38.22: a followed game got a new apworld on the site, or its first one.
      const game = hasStringProp(item.data, "gameName") && item.data.gameName !== "" ? item.data.gameName : "Un jeu suivi";
      if (item.data.first === true) return `${game} est jouable sur le site`;
      const version = hasStringProp(item.data, "version") && item.data.version !== "" ? ` (${item.data.version})` : "";
      return `Nouvel apworld pour ${game}${version}`;
    }
    case "slot_yaml_needs_review": {
      // Story 38.7: the game switched apworld and the player's own YAML no longer holds.
      const game = hasStringProp(item.data, "gameName") && item.data.gameName !== "" ? item.data.gameName : "Un jeu";
      const where =
        hasStringProp(item.data, "runTitle") && item.data.runTitle !== ""
          ? ` (« ${item.data.runTitle} »)`
          : hasStringProp(item.data, "eventTitle") && item.data.eventTitle !== ""
            ? ` (« ${item.data.eventTitle} »)`
            : "";
      return `${game} a changé de version : ton YAML est à revoir${where}`;
    }
    default:
      return "Nouvelle notification";
  }
}

export function hrefFor(item: NotificationItem): string {
  if (item.type === "account_flagged") {
    return "/admin/moderation/signalements";
  }
  if (item.type === "quests_renewed") {
    // Story 41.73: the quests have their own page.
    return "/compte/quetes";
  }
  if (item.type === "pelles_adjusted") {
    return "/compte/pelles";
  }
  if (item.type === "cosmetic_unlocked") {
    // Story 41.28: where the member puts it on.
    return "/compte/profil";
  }
  if (item.type === "apworld_incident_opened") {
    // The apworld health page (story 38.3): the incident, who holds it, and the actions.
    return "/admin/sante-apworlds";
  }
  if (item.type === "generation_failed") {
    return hasStringProp(item.data, "runId") && item.data.runId !== "" ? `/runs/${item.data.runId}` : "/compte";
  }
  if (item.type === "weekly_duel") {
    // Story 43.19: « Mon compte » lists the open duels, with the answer buttons.
    return "/compte";
  }
  if (item.type === "weekly_duel_result") {
    return "/runs-hebdo";
  }
  if (item.type === "run_invitation") {
    return "/compte/parties";
  }
  if (
    item.type === "run_nudge"
    || item.type === "run_joined"
    || item.type === "run_listing_expired"
    || item.type === "run_games_chosen"
    || item.type === "run_all_ready"
    || item.type === "run_started"
    || item.type === "run_recap_ready"
  ) {
    return hasStringProp(item.data, "runId") && item.data.runId !== "" ? `/runs/${item.data.runId}` : "/compte/parties";
  }
  if (item.type === "passeur_opened" || item.type === "departure_requested") {
    return hasStringProp(item.data, "url") && item.data.url.startsWith("/") ? item.data.url : "/compte";
  }
  if (item.type === "event_games_selected" || item.type === "event_games_updated") {
    return hasStringProp(item.data, "eventId") && item.data.eventId !== "" ? `/evenements/${item.data.eventId}#jeux-proposes` : "/evenements";
  }
  if (item.type === "survey_opened" || item.type === "survey_reminder") {
    if (!hasStringProp(item.data, "surveyId") || item.data.surveyId === "") return "/compte";
    // Story 51.7: a community survey has no event and opens on its own page.
    return hasStringProp(item.data, "eventId") && item.data.eventId !== ""
      ? `/evenements/${item.data.eventId}/sondages/${item.data.surveyId}`
      : `/sondages/${item.data.surveyId}`;
  }
  if (item.type === "game_apworld_updated") {
    return hasStringProp(item.data, "gameSlug") && item.data.gameSlug !== "" ? `/jeux/${item.data.gameSlug}` : "/jeux";
  }
  if (item.type === "friend_activity") {
    // Story 43.11b: the event or the run when the member may open it, else the friend's profile.
    if (hasStringProp(item.data, "eventId") && item.data.eventId !== "") return `/evenements/${item.data.eventId}`;
    if (hasStringProp(item.data, "runId") && item.data.runId !== "") return `/runs/${item.data.runId}`;
    return item.actor !== null && item.actor !== undefined ? `/joueurs/${item.actor.slug}` : "/compte/amis";
  }
  if (item.type === "slot_unblocked") {
    if (!hasStringProp(item.data, "runId") || item.data.runId === "") {
      return "/compte/parties";
    }
    // Story 40.5: the progression of the unblocked slot; a notice from before it only knows the run.
    return hasStringProp(item.data, "slotIndex") && item.data.slotIndex !== ""
      ? `/runs/${item.data.runId}/progression/${item.data.slotIndex}`
      : `/runs/${item.data.runId}`;
  }
  if (item.type === "slot_yaml_needs_review") {
    // Where the slot is marked "à revoir" (story 38.7): the run game selection, or the registration
    // recap that lists the event slots with their YAML.
    if (hasStringProp(item.data, "runId") && item.data.runId !== "") {
      return `/runs/${item.data.runId}/jeux`;
    }
    if (
      hasStringProp(item.data, "eventId") &&
      item.data.eventId !== "" &&
      hasStringProp(item.data, "registrationId") &&
      item.data.registrationId !== ""
    ) {
      return `/evenements/${item.data.eventId}/inscription/${item.data.registrationId}/recap`;
    }
    return "/compte";
  }
  if (item.actor !== null && item.type !== "achievement_unlocked") {
    return `/joueurs/${item.actor.slug}`;
  }
  return "/compte";
}
