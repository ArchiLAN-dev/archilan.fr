"use client";

import { use, useState } from "react";
import type { FormEvent } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowDown, ArrowUp, Plus, Vote, X } from "lucide-react";

import { fetchAdminEvents, type AdminEvent } from "@/features/admin/admin-events-api";
import { fromLocalInput, toLocalInput } from "@/features/surveys/admin-surveys-api";
import { DEFAULT_STALE_TIME } from "@/lib/query-client";
import {
  adminGameProposalsQueryKey,
  closeGameVote,
  configureGameVote,
  fetchGameProposals,
  gameProposalsQueryKey,
  movePick,
  retainedIds,
  selectEventGames,
  type GameProposals,
} from "./game-proposals-api";
import { AdminGameProposalsPanel } from "./admin-game-proposals";

/**
 * Story 57.3: the admin opens the vote on the games of an event (an evening on any game, with or without an
 * Archipelago selection) and sets when it ends; by default the day before the event. Story 57.6: the detailed
 * proposals and their moderation show below.
 */
export function AdminGameVotePage({ params }: { params: Promise<{ eventId: string }> }) {
  const { eventId } = use(params);
  const { data } = useQuery({ queryKey: ["admin-events"], queryFn: fetchAdminEvents, staleTime: DEFAULT_STALE_TIME, retry: false });

  if (data === undefined) return <p className="text-sm text-muted-foreground">Chargement…</p>;
  if (data.kind !== "ready") return <p className="text-sm text-danger">{data.message}</p>;
  const event = data.events.find((candidate) => candidate.id === eventId);
  if (event === undefined) return <p className="text-sm text-danger">Événement introuvable.</p>;

  return (
    <div className="grid gap-6">
      {/* Keyed on the saved settings, so the form starts again from them after a save. */}
      <AdminGameVoteForm event={event} key={`${String(event.gameVoteEnabled)}-${event.gameVoteClosesAt ?? ""}`} />
      {event.gameVoteEnabled === true ? <AdminGamePicks eventId={event.id} /> : null}
      {event.gameVoteEnabled === true ? <AdminGameProposalsPanel eventId={event.id} /> : null}
    </div>
  );
}

type SaveState = { kind: "idle" } | { kind: "saving" } | { kind: "saved" } | { kind: "error"; message: string };

export function AdminGameVoteForm({ event }: { event: AdminEvent }) {
  const queryClient = useQueryClient();
  const [enabled, setEnabled] = useState(event.gameVoteEnabled === true);
  const [closesAt, setClosesAt] = useState(event.gameVoteClosesAt ? toLocalInput(event.gameVoteClosesAt) : "");
  const [save, setSave] = useState<SaveState>({ kind: "idle" });

  async function submit(formEvent: FormEvent<HTMLFormElement>) {
    formEvent.preventDefault();
    setSave({ kind: "saving" });
    const error = await configureGameVote(event.id, enabled, enabled ? (fromLocalInput(closesAt) ?? null) : null);
    if (error !== null) {
      setSave({ kind: "error", message: error });
      return;
    }
    setSave({ kind: "saved" });
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: ["admin-events"] }),
      queryClient.invalidateQueries({ queryKey: gameProposalsQueryKey(event.id) }),
      queryClient.invalidateQueries({ queryKey: adminGameProposalsQueryKey(event.id) }),
    ]);
  }

  return (
    <form className="grid gap-4 rounded-lg border border-border bg-surface p-4" onSubmit={(formEvent) => void submit(formEvent)}>
      <div className="flex items-center gap-3">
        <Vote aria-hidden="true" className="size-5 text-accent-text" />
        <h1 className="font-heading text-lg font-semibold text-foreground">Vote sur les jeux</h1>
      </div>
      <p className="text-sm text-muted-foreground">
        Les inscrits proposent n&apos;importe quel jeu (recherche IGDB) et votent pour ceux des autres. Le vote est indicatif : vous
        choisissez ensuite le ou les jeux de la soirée. Indépendant de la sélection Archipelago.
      </p>
      <label className="flex items-center gap-2 text-sm font-semibold text-foreground">
        <input checked={enabled} className="size-4" onChange={(change) => setEnabled(change.target.checked)} type="checkbox" />
        Ouvrir le vote aux inscrits
      </label>
      {enabled ? (
        <label className="grid gap-1 text-sm text-foreground">
          Fin des propositions et des votes
          <input
            className="min-h-9 w-full max-w-xs rounded-lg border border-border bg-background px-3 text-sm text-foreground"
            onChange={(change) => setClosesAt(change.target.value)}
            type="datetime-local"
            value={closesAt}
          />
          <span className="text-xs text-muted-foreground">Vide : la veille du début de l&apos;événement. Jamais après son début.</span>
        </label>
      ) : null}
      <div className="flex flex-wrap items-center gap-3">
        <button
          className="inline-flex min-h-9 cursor-pointer items-center rounded-md border border-accent px-4 text-sm font-semibold text-accent-text transition-colors hover:bg-accent/10 disabled:cursor-not-allowed disabled:opacity-50"
          disabled={save.kind === "saving"}
          type="submit"
        >
          {save.kind === "saving" ? "Enregistrement…" : "Enregistrer"}
        </button>
        {save.kind === "saved" ? <p className="text-sm text-success">Enregistré.</p> : null}
        {save.kind === "error" ? <p className="text-sm text-danger">{save.message}</p> : null}
      </div>
    </form>
  );
}

/**
 * Story 57.5: the admin closes the vote by hand and retains the games of the evening, in the order they like (the
 * vote is indicative). Saving tells the registrants: by e-mail the first time, by a notification afterwards.
 */
export function AdminGamePicks({ eventId }: { eventId: string }) {
  const { data } = useQuery({
    queryKey: gameProposalsQueryKey(eventId),
    queryFn: () => fetchGameProposals(eventId),
    staleTime: DEFAULT_STALE_TIME,
    retry: false,
  });

  if (data === undefined) return <p className="text-sm text-muted-foreground">Chargement…</p>;
  if (data.kind === "none") return null;
  if (data.kind === "error") return <p className="text-sm text-danger">{data.message}</p>;

  // Keyed on the saved programme, so the editor starts again from it after a save.
  return <AdminGamePicksEditor data={data.data} eventId={eventId} key={retainedIds(data.data.proposals).join(",")} />;
}

export function AdminGamePicksEditor({ data, eventId }: { data: GameProposals; eventId: string }) {
  const queryClient = useQueryClient();
  const [picks, setPicks] = useState<string[]>(() => retainedIds(data.proposals));
  const [save, setSave] = useState<SaveState>({ kind: "idle" });
  const byId = new Map(data.proposals.map((proposal) => [proposal.id, proposal]));
  const candidates = data.proposals.filter((proposal) => !picks.includes(proposal.id));
  const changed = picks.join(",") !== retainedIds(data.proposals).join(",");
  const nameOf = (id: string) => byId.get(id)?.name ?? id;

  async function run(action: () => Promise<string | null>) {
    setSave({ kind: "saving" });
    const error = await action();
    if (error !== null) {
      setSave({ kind: "error", message: error });
      return;
    }
    setSave({ kind: "saved" });
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: gameProposalsQueryKey(eventId) }),
      queryClient.invalidateQueries({ queryKey: adminGameProposalsQueryKey(eventId) }),
      queryClient.invalidateQueries({ queryKey: ["admin-events"] }),
    ]);
  }

  return (
    <section className="grid gap-4 rounded-lg border border-border bg-surface p-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="font-heading text-lg font-semibold text-foreground">Jeux retenus</h2>
        {data.vote.open ? (
          <button
            className="inline-flex min-h-9 cursor-pointer items-center rounded-md border border-border px-3 text-sm font-semibold text-foreground transition-colors hover:border-danger hover:text-danger disabled:cursor-not-allowed disabled:opacity-50"
            disabled={save.kind === "saving"}
            onClick={() => void run(() => closeGameVote(eventId))}
            type="button"
          >
            Clore le vote maintenant
          </button>
        ) : (
          <p className="text-sm text-muted-foreground">Vote clos</p>
        )}
      </div>
      <p className="text-sm text-muted-foreground">
        Le vote est indicatif : retenez les jeux de la soirée dans l&apos;ordre voulu. Enregistrer clôt le vote et prévient les inscrits (par mail la
        première fois, par notification ensuite).
      </p>

      {picks.length === 0 ? (
        <p className="text-sm text-muted-foreground">Aucun jeu retenu.</p>
      ) : (
        <ol className="grid gap-2" role="list">
          {picks.map((id, index) => (
            <li className="flex items-center gap-2 rounded-md border border-accent px-3 py-2" key={id}>
              <span className="w-5 text-sm font-semibold text-accent-text">{index + 1}</span>
              <span className="min-w-0 flex-1 truncate text-sm font-semibold text-foreground">{nameOf(id)}</span>
              <button aria-label={`Monter ${nameOf(id)}`} className={ICON_BUTTON} disabled={index === 0} onClick={() => setPicks(movePick(picks, index, -1))} type="button">
                <ArrowUp aria-hidden="true" className="size-4" />
              </button>
              <button
                aria-label={`Descendre ${nameOf(id)}`}
                className={ICON_BUTTON}
                disabled={index === picks.length - 1}
                onClick={() => setPicks(movePick(picks, index, 1))}
                type="button"
              >
                <ArrowDown aria-hidden="true" className="size-4" />
              </button>
              <button aria-label={`Retirer du programme ${nameOf(id)}`} className={ICON_BUTTON} onClick={() => setPicks(picks.filter((pick) => pick !== id))} type="button">
                <X aria-hidden="true" className="size-4" />
              </button>
            </li>
          ))}
        </ol>
      )}

      {candidates.length > 0 ? (
        <ul className="grid gap-2" role="list">
          {candidates.map((proposal) => (
            <li className="flex items-center gap-2 rounded-md border border-border px-3 py-2" key={proposal.id}>
              <span className="min-w-0 flex-1 truncate text-sm text-foreground">{proposal.name}</span>
              <span className="text-xs text-muted-foreground">
                {`${proposal.votes} ${proposal.votes > 1 ? "votes" : "vote"} · ${proposal.owners} ${proposal.owners > 1 ? "l'ont" : "l'a"}`}
              </span>
              <button
                aria-label={`Retenir ${proposal.name}`}
                className="inline-flex min-h-8 cursor-pointer items-center gap-1 rounded border border-accent px-2 text-xs font-semibold text-accent-text hover:bg-accent/10"
                onClick={() => setPicks([...picks, proposal.id])}
                type="button"
              >
                <Plus aria-hidden="true" className="size-3.5" />
                Retenir
              </button>
            </li>
          ))}
        </ul>
      ) : null}

      <div className="flex flex-wrap items-center gap-3">
        <button
          className="inline-flex min-h-9 cursor-pointer items-center rounded-md border border-accent px-4 text-sm font-semibold text-accent-text transition-colors hover:bg-accent/10 disabled:cursor-not-allowed disabled:opacity-50"
          disabled={!changed || save.kind === "saving"}
          onClick={() => void run(() => selectEventGames(eventId, picks))}
          type="button"
        >
          {save.kind === "saving" ? "Enregistrement…" : "Enregistrer et prévenir les inscrits"}
        </button>
        {save.kind === "saved" ? <p className="text-sm text-success">Enregistré.</p> : null}
        {save.kind === "error" ? <p className="text-sm text-danger">{save.message}</p> : null}
      </div>
    </section>
  );
}

const ICON_BUTTON =
  "inline-flex size-8 cursor-pointer items-center justify-center rounded border border-border text-muted-foreground transition-colors hover:border-accent hover:text-foreground disabled:cursor-not-allowed disabled:opacity-40";
