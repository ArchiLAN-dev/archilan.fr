"use client";

import { useState } from "react";
import type { FormEvent } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { AlertTriangle, Ban, Star } from "lucide-react";

import { DEFAULT_STALE_TIME } from "@/lib/query-client";
import { cn } from "@/lib/utils";
import {
  adminGameProposalsQueryKey,
  closeGameProposals,
  fetchAdminGameProposals,
  gameProposalsQueryKey,
  playersLabel,
  removeGameProposal,
  type AdminGameProposal,
  type AdminGameProposals,
} from "./game-proposals-api";

const REASON_MAX_LENGTH = 200;

/**
 * Story 57.6: the admin's detailed view of the vote: every proposal with its author, who votes for it and who owns
 * it (the names stay with the admins), the size warning, and the moderation (close the proposals, take a game out).
 */
export function AdminGameProposalsPanel({ eventId }: { eventId: string }) {
  const { data } = useQuery({
    queryKey: adminGameProposalsQueryKey(eventId),
    queryFn: () => fetchAdminGameProposals(eventId),
    staleTime: DEFAULT_STALE_TIME,
    retry: false,
  });

  if (data === undefined) return <p className="text-sm text-muted-foreground">Chargement…</p>;
  if (data.kind === "none") return null;
  if (data.kind === "error") return <p className="text-sm text-danger">{data.message}</p>;

  return <AdminGameProposalsView data={data.data} eventId={eventId} />;
}

export function AdminGameProposalsView({ data, eventId }: { data: AdminGameProposals; eventId: string }) {
  const queryClient = useQueryClient();
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);
  const active = data.proposals.filter((proposal) => !proposal.removed);
  const removed = data.proposals.filter((proposal) => proposal.removed);

  async function run(action: () => Promise<string | null>): Promise<boolean> {
    setPending(true);
    setError(null);
    const failure = await action();
    setPending(false);
    if (failure !== null) {
      setError(failure);
      return false;
    }
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: adminGameProposalsQueryKey(eventId) }),
      queryClient.invalidateQueries({ queryKey: gameProposalsQueryKey(eventId) }),
    ]);
    return true;
  }

  return (
    <section className="grid gap-4 rounded-lg border border-border bg-surface p-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="font-heading text-lg font-semibold text-foreground">Propositions ({active.length})</h2>
        {data.vote.open ? (
          <button
            className="inline-flex min-h-9 cursor-pointer items-center rounded-md border border-border px-3 text-sm font-semibold text-foreground transition-colors hover:border-accent disabled:cursor-not-allowed disabled:opacity-50"
            disabled={pending}
            onClick={() => void run(() => closeGameProposals(eventId, !data.vote.proposalsClosedByAdmin))}
            type="button"
          >
            {data.vote.proposalsClosedByAdmin ? "Rouvrir les propositions" : "Fermer les propositions"}
          </button>
        ) : null}
      </div>
      <p className="text-sm text-muted-foreground">
        {data.vote.open
          ? data.vote.proposalsOpen
            ? `${data.registrants} inscrits. Les inscrits proposent et votent. Fermer les propositions laisse le vote ouvert sur la liste actuelle.`
            : `${data.registrants} inscrits. Propositions fermées : les inscrits votent encore sur la liste.`
          : `${data.registrants} inscrits. Vote clos.`}{" "}
        Les noms des votants ne sont visibles que des admins.
      </p>
      {error !== null ? <p className="text-sm text-danger">{error}</p> : null}

      {active.length === 0 ? (
        <p className="text-sm text-muted-foreground">Aucune proposition.</p>
      ) : (
        <ol className="grid gap-2" role="list">
          {active.map((proposal) => (
            <AdminProposalRow
              key={proposal.id}
              onRemove={(reason) => run(() => removeGameProposal(eventId, proposal.id, reason))}
              pending={pending}
              proposal={proposal}
              registrants={data.registrants}
            />
          ))}
        </ol>
      )}

      {removed.length > 0 ? (
        <div className="grid gap-2 border-t border-border pt-4">
          <h3 className="text-sm font-semibold text-foreground">Retirées</h3>
          <ul className="grid gap-1" role="list">
            {removed.map((proposal) => (
              <li className="text-sm text-muted-foreground" key={proposal.id}>
                <span className="font-semibold text-foreground line-through">{proposal.name}</span> ({proposal.authorName}) : {proposal.removalReason}
              </li>
            ))}
          </ul>
        </div>
      ) : null}
    </section>
  );
}

type RowProps = {
  proposal: AdminGameProposal;
  registrants: number;
  pending: boolean;
  onRemove: (reason: string) => Promise<boolean>;
};

function AdminProposalRow({ proposal, registrants, pending, onRemove }: RowProps) {
  const [removing, setRemoving] = useState(false);
  const [reason, setReason] = useState("");

  async function submit(formEvent: FormEvent<HTMLFormElement>) {
    formEvent.preventDefault();
    if (await onRemove(reason)) {
      setRemoving(false);
      setReason("");
    }
  }

  return (
    <li className={cn("grid gap-2 rounded-md border px-3 py-2", proposal.selectedRank !== null ? "border-accent" : "border-border")}>
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <p className="flex items-center gap-1 text-sm font-semibold text-foreground">
            {proposal.selectedRank !== null ? <Star aria-label="Au programme" className="size-3.5 fill-current text-accent-text" /> : null}
            {proposal.name}
          </p>
          <p className="text-xs text-muted-foreground">
            {`Proposé par ${proposal.authorName} · ${playersLabel(proposal)}`}
            {proposal.platforms.length > 0 ? ` · ${proposal.platforms.join(" · ")}` : ""}
          </p>
        </div>
        {proposal.selectedRank !== null ? (
          // The programme changes through the game picks, which tell the registrants.
          <p className="text-xs text-muted-foreground">Au programme : retirez-le des jeux retenus pour le modérer.</p>
        ) : !removing ? (
          <button
            className="inline-flex min-h-8 cursor-pointer items-center gap-1 rounded border border-border px-2 text-xs font-semibold text-muted-foreground transition-colors hover:border-danger hover:text-danger"
            onClick={() => setRemoving(true)}
            type="button"
          >
            <Ban aria-hidden="true" className="size-3.5" />
            Retirer
          </button>
        ) : null}
      </div>
      {proposal.tooSmall ? (
        <p className="flex items-center gap-1 text-xs text-warning">
          <AlertTriangle aria-hidden="true" className="size-3.5" />
          {`Jusqu'à ${Math.max(proposal.maxPlayersOnline ?? 0, proposal.maxPlayersOffline ?? 0)} joueurs, ${registrants} inscrits`}
        </p>
      ) : null}
      <p className="text-xs text-muted-foreground">
        <span className="font-semibold text-foreground">{`${proposal.voters.length} ${proposal.voters.length > 1 ? "votes" : "vote"}`}</span>
        {proposal.voters.length > 0 ? ` : ${proposal.voters.join(", ")}` : ""}
      </p>
      <p className="text-xs text-muted-foreground">
        <span className="font-semibold text-foreground">{`${proposal.owners.length} l'${proposal.owners.length > 1 ? "ont" : "a"} déjà`}</span>
        {proposal.owners.length > 0 ? ` : ${proposal.owners.join(", ")}` : ""}
      </p>
      {removing ? (
        <form className="flex flex-wrap items-end gap-2" onSubmit={(formEvent) => void submit(formEvent)}>
          <label className="grid min-w-0 flex-1 gap-1 text-xs text-foreground">
            Motif (visible de l&apos;auteur)
            <input
              className="min-h-8 w-full rounded border border-border bg-background px-2 text-sm text-foreground"
              maxLength={REASON_MAX_LENGTH}
              onChange={(change) => setReason(change.target.value)}
              required
              value={reason}
            />
          </label>
          <button
            className="inline-flex min-h-8 cursor-pointer items-center rounded border border-danger px-2 text-xs font-semibold text-danger disabled:cursor-not-allowed disabled:opacity-50"
            disabled={pending || reason.trim() === ""}
            type="submit"
          >
            Retirer la proposition
          </button>
          <button className="inline-flex min-h-8 cursor-pointer items-center px-2 text-xs text-muted-foreground" onClick={() => setRemoving(false)} type="button">
            Annuler
          </button>
        </form>
      ) : null}
    </li>
  );
}
