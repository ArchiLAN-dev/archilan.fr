"use client";

import { use, useState } from "react";
import type { FormEvent } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Vote } from "lucide-react";

import { fetchAdminEvents, type AdminEvent } from "@/features/admin/admin-events-api";
import { fromLocalInput, toLocalInput } from "@/features/surveys/admin-surveys-api";
import { DEFAULT_STALE_TIME } from "@/lib/query-client";
import { configureGameVote, gameProposalsQueryKey } from "./game-proposals-api";
import { GameProposalsSection } from "./game-proposals-section";

/**
 * Story 57.3: the admin opens the vote on the games of an event (an evening on any game, with or without an
 * Archipelago selection) and sets when it ends; by default the day before the event. The proposals show below.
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
      {event.gameVoteEnabled === true ? <GameProposalsSection eventId={event.id} /> : null}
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
