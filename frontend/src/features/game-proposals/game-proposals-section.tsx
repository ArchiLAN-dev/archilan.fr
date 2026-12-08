"use client";

import { use, useState } from "react";
import type { ReactNode } from "react";
import Link from "next/link";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Gamepad2, Users, X } from "lucide-react";

import { dayAndHour } from "@/features/events/event-schedule";
import { DEFAULT_STALE_TIME } from "@/lib/query-client";
import {
  fetchGameProposals,
  gameProposalsQueryKey,
  playersLabel,
  proposeGame,
  withdrawGameProposal,
  type GameProposal,
  type GameProposals,
  type IgdbGameCard,
} from "./game-proposals-api";
import { IgdbGameSearch } from "./igdb-game-search";

type Props = {
  eventId: string;
  /** Where a member who is not registered goes to register; omitted where they already are. */
  registerHref?: string;
};

/**
 * Story 57.3: the games proposed for an evening. Anyone who sees the event reads the list; a registrant proposes any
 * game IGDB knows (up to the limit) and withdraws their own while the vote is open. The vote itself is story 57.4.
 */
export function GameProposalsSection({ eventId, registerHref }: Props) {
  const queryClient = useQueryClient();
  const [pending, setPending] = useState<{ igdbId: number | null; proposalId: string | null }>({ igdbId: null, proposalId: null });
  const [message, setMessage] = useState<string | null>(null);
  const { data } = useQuery({
    queryKey: gameProposalsQueryKey(eventId),
    queryFn: () => fetchGameProposals(eventId),
    staleTime: DEFAULT_STALE_TIME,
    retry: false,
  });

  if (data === undefined || data.kind === "none") return null;
  if (data.kind === "error") {
    return (
      <GameProposalsFrame>
        <p className="text-sm text-danger">{data.message}</p>
      </GameProposalsFrame>
    );
  }

  const refresh = () => queryClient.invalidateQueries({ queryKey: gameProposalsQueryKey(eventId) });
  const onPropose = async (game: IgdbGameCard) => {
    setPending({ igdbId: game.igdbId, proposalId: null });
    setMessage(null);
    const error = await proposeGame(eventId, game.igdbId);
    setPending({ igdbId: null, proposalId: null });
    setMessage(error);
    await refresh();
  };
  const onWithdraw = async (proposal: GameProposal) => {
    setPending({ igdbId: null, proposalId: proposal.id });
    setMessage(null);
    const error = await withdrawGameProposal(eventId, proposal.id);
    setPending({ igdbId: null, proposalId: null });
    setMessage(error);
    await refresh();
  };

  return (
    <GameProposalsView
      data={data.data}
      message={message}
      onPropose={(game) => void onPropose(game)}
      onWithdraw={(proposal) => void onWithdraw(proposal)}
      pendingIgdbId={pending.igdbId}
      pendingProposalId={pending.proposalId}
      registerHref={registerHref}
    />
  );
}

type ViewProps = {
  data: GameProposals;
  message: string | null;
  onPropose: (game: IgdbGameCard) => void;
  onWithdraw: (proposal: GameProposal) => void;
  pendingIgdbId: number | null;
  pendingProposalId: string | null;
  registerHref?: string;
};

export function GameProposalsView({ data, message, onPropose, onWithdraw, pendingIgdbId, pendingProposalId, registerHref }: ViewProps) {
  const { vote } = data;
  const mine = data.proposals.filter((proposal) => proposal.mine).length;

  return (
    <GameProposalsFrame>
      <p className="text-sm text-muted-foreground">
        {vote.open
          ? `Les inscrits proposent les jeux de la soirée jusqu'au ${dayAndHour(vote.closesAt)}. Les organisateurs choisissent ensuite.`
          : "Les propositions sont closes : les organisateurs choisissent les jeux de la soirée."}
      </p>

      {data.proposals.length === 0 ? (
        <p className="text-sm text-muted-foreground">Aucun jeu proposé pour l&apos;instant.</p>
      ) : (
        <ul className="grid gap-2 sm:grid-cols-2" role="list">
          {data.proposals.map((proposal) => (
            <ProposalCard
              canWithdraw={vote.open && proposal.mine}
              key={proposal.id}
              onWithdraw={onWithdraw}
              pending={pendingProposalId === proposal.id}
              proposal={proposal}
            />
          ))}
        </ul>
      )}

      {message !== null ? <p className="text-sm text-danger">{message}</p> : null}

      {vote.open && data.canPropose ? (
        <div className="grid gap-2 border-t border-border pt-4">
          <p className="text-sm text-muted-foreground">
            Propose un jeu, n&apos;importe lequel (facultatif) : {mine}/{data.limit} propositions.
          </p>
          <IgdbGameSearch actionLabel="Proposer" onPick={onPropose} pendingIgdbId={pendingIgdbId} />
        </div>
      ) : null}
      {vote.open && data.registered && !data.canPropose ? (
        <p className="text-sm text-muted-foreground">
          Tu as proposé {data.limit} jeux : retires-en un pour en proposer un autre.
        </p>
      ) : null}
      {vote.open && !data.registered && registerHref !== undefined ? (
        <p className="text-sm text-muted-foreground">
          <Link className="font-semibold text-accent-text underline-offset-4 hover:underline" href={registerHref}>
            Inscris-toi
          </Link>{" "}
          pour proposer un jeu.
        </p>
      ) : null}
    </GameProposalsFrame>
  );
}

function GameProposalsFrame({ children }: { children: ReactNode }) {
  return (
    <section aria-labelledby="game-proposals-heading" className="grid gap-4 rounded-lg border border-border p-6" id="jeux-proposes">
      <div className="flex items-center gap-3">
        <Gamepad2 aria-hidden="true" className="size-5 text-accent-text" />
        <h2 className="font-heading text-2xl font-semibold text-foreground" id="game-proposals-heading">
          Jeux proposés
        </h2>
      </div>
      {children}
    </section>
  );
}

type CardProps = {
  canWithdraw: boolean;
  onWithdraw: (proposal: GameProposal) => void;
  pending: boolean;
  proposal: GameProposal;
};

function ProposalCard({ canWithdraw, onWithdraw, pending, proposal }: CardProps) {
  return (
    <li className="flex items-center gap-3 rounded-lg border border-border bg-surface p-2">
      {proposal.coverUrl !== null ? (
        // eslint-disable-next-line @next/next/no-img-element -- IGDB covers come from their CDN, outside next/image's allow-list
        <img alt="" className="h-16 w-12 shrink-0 rounded object-cover" loading="lazy" src={proposal.coverUrl} />
      ) : (
        <span aria-hidden="true" className="flex h-16 w-12 shrink-0 items-center justify-center rounded bg-surface-2">
          <Gamepad2 className="size-5 text-muted-foreground" />
        </span>
      )}
      <div className="min-w-0 flex-1">
        <p className="truncate text-sm font-semibold text-foreground">{proposal.name}</p>
        <p className="flex items-center gap-1 text-xs text-muted-foreground">
          <Users aria-hidden="true" className="size-3 shrink-0" />
          {playersLabel(proposal)}
        </p>
        <p className="truncate text-xs text-muted-foreground">{proposal.mine ? "Proposé par toi" : `Proposé par ${proposal.authorName}`}</p>
      </div>
      {canWithdraw ? (
        <button
          aria-label={`Retirer ma proposition : ${proposal.name}`}
          className="inline-flex size-9 shrink-0 cursor-pointer items-center justify-center rounded border border-border text-muted-foreground transition-colors hover:border-danger hover:text-danger disabled:cursor-not-allowed disabled:opacity-50"
          disabled={pending}
          onClick={() => onWithdraw(proposal)}
          type="button"
        >
          <X aria-hidden="true" className="size-4" />
        </button>
      ) : null}
    </li>
  );
}

/**
 * Story 57.3: the optional "propose a game" step of the registration, on its recap (the event's slug is its id).
 * Nothing shows when the event has no vote.
 */
export function RegistrationGameProposals({ params }: { params: Promise<{ eventSlug: string }> }) {
  const { eventSlug } = use(params);
  return (
    <div className="mt-8">
      <GameProposalsSection eventId={eventSlug} />
    </div>
  );
}
