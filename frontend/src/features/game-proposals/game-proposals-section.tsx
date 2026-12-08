"use client";

import { use, useState } from "react";
import type { ReactNode } from "react";
import Link from "next/link";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { AlertTriangle, Check, ExternalLink, Gamepad2, Heart, Package, Star, Users, X } from "lucide-react";

import { dayAndHour } from "@/features/events/event-schedule";
import { DEFAULT_STALE_TIME } from "@/lib/query-client";
import { cn } from "@/lib/utils";
import {
  fetchGameProposals,
  gameProposalsQueryKey,
  markGameOwned,
  playersLabel,
  proposeGame,
  voteForGame,
  withdrawGameProposal,
  withReaction,
  type GameProposal,
  type GameProposals,
  type GameProposalsResult,
  type IgdbGameCard,
} from "./game-proposals-api";
import { IgdbGameSearch } from "./igdb-game-search";

/** Story 57.4: the totals follow the others' votes while the vote is open. */
const LIVE_REFRESH_MS = 30_000;

type Props = {
  eventId: string;
  /** Where a member who is not registered goes to register; omitted where they already are. */
  registerHref?: string;
};

type Notice = { tone: "info" | "error"; text: string };

/**
 * Story 57.3: the games proposed for an evening. Anyone who sees the event reads the list; a registrant proposes any
 * game IGDB knows (up to the limit) and withdraws their own while the vote is open. Story 57.4: registrants vote for
 * as many games as they like and say which ones they already own; the list is ranked by votes.
 */
export function GameProposalsSection({ eventId, registerHref }: Props) {
  const queryClient = useQueryClient();
  const queryKey = gameProposalsQueryKey(eventId);
  const [pending, setPending] = useState<{ igdbId: number | null; proposalId: string | null }>({ igdbId: null, proposalId: null });
  const [notice, setNotice] = useState<Notice | null>(null);
  const { data } = useQuery({
    queryKey,
    queryFn: () => fetchGameProposals(eventId),
    staleTime: DEFAULT_STALE_TIME,
    refetchInterval: (query) => (query.state.data?.kind === "ready" && query.state.data.data.vote.open ? LIVE_REFRESH_MS : false),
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

  const refresh = () => queryClient.invalidateQueries({ queryKey });
  const onPropose = async (game: IgdbGameCard) => {
    setPending({ igdbId: game.igdbId, proposalId: null });
    setNotice(null);
    const result = await proposeGame(eventId, game.igdbId);
    setPending({ igdbId: null, proposalId: null });
    setNotice(result.message === null ? null : { tone: result.ok ? "info" : "error", text: result.message });
    await refresh();
  };
  const onWithdraw = async (proposal: GameProposal) => {
    setPending({ igdbId: null, proposalId: proposal.id });
    setNotice(null);
    const error = await withdrawGameProposal(eventId, proposal.id);
    setPending({ igdbId: null, proposalId: null });
    setNotice(error === null ? null : { tone: "error", text: error });
    await refresh();
  };
  // Shown at once, then the API's answer (or a refusal) puts the list right.
  const onReact = async (proposal: GameProposal, change: { voted: boolean } | { owned: boolean }) => {
    setNotice(null);
    await queryClient.cancelQueries({ queryKey });
    queryClient.setQueryData<GameProposalsResult>(queryKey, (current) =>
      current?.kind === "ready" ? { kind: "ready", data: withReaction(current.data, proposal.id, change) } : current,
    );
    const error = "voted" in change ? await voteForGame(eventId, proposal.id, change.voted) : await markGameOwned(eventId, proposal.id, change.owned);
    if (error !== null) setNotice({ tone: "error", text: error });
    await refresh();
  };

  return (
    <GameProposalsView
      data={data.data}
      notice={notice}
      onPropose={(game) => void onPropose(game)}
      onReact={(proposal, change) => void onReact(proposal, change)}
      onWithdraw={(proposal) => void onWithdraw(proposal)}
      pendingIgdbId={pending.igdbId}
      pendingProposalId={pending.proposalId}
      registerHref={registerHref}
    />
  );
}

type ViewProps = {
  data: GameProposals;
  notice: Notice | null;
  onPropose: (game: IgdbGameCard) => void;
  onReact: (proposal: GameProposal, change: { voted: boolean } | { owned: boolean }) => void;
  onWithdraw: (proposal: GameProposal) => void;
  pendingIgdbId: number | null;
  pendingProposalId: string | null;
  registerHref?: string;
};

export function GameProposalsView({ data, notice, onPropose, onReact, onWithdraw, pendingIgdbId, pendingProposalId, registerHref }: ViewProps) {
  const { vote } = data;
  const mine = data.proposals.filter((proposal) => proposal.mine).length;
  const canReact = vote.open && data.registered;
  // Story 57.5: the server lists the retained games first, in the programme's order.
  const retained = data.proposals.filter((proposal) => proposal.selectedRank !== null).length;

  return (
    <GameProposalsFrame>
      <p className="text-sm text-muted-foreground">
        {vote.open && !vote.proposalsOpen
          ? `Les propositions sont fermées : vote pour les jeux de la liste jusqu'au ${dayAndHour(vote.closesAt)}. Le vote est indicatif : les organisateurs choisissent ensuite.`
          : vote.open
          ? `Les inscrits proposent les jeux de la soirée et votent pour tous ceux qui les tentent, jusqu'au ${dayAndHour(vote.closesAt)}. Le vote est indicatif : les organisateurs choisissent ensuite.`
          : retained > 0
            ? `Le vote est clos. Au programme : ${retained > 1 ? "les jeux marqués, dans l'ordre" : "le jeu marqué"}. Pense à l'installer avant le jour J ; le classement du vote suit.`
            : "Le vote est clos : les organisateurs choisissent les jeux de la soirée."}
      </p>

      {data.proposals.length === 0 ? (
        <p className="text-sm text-muted-foreground">Aucun jeu proposé pour l&apos;instant.</p>
      ) : (
        <ol className="grid gap-2" role="list">
          {data.proposals.map((proposal) => (
            <ProposalCard
              canReact={canReact}
              // The author withdraws only a game nobody else votes for.
              canWithdraw={vote.open && proposal.mine && proposal.votes - (proposal.myVote ? 1 : 0) === 0}
              key={proposal.id}
              onReact={onReact}
              onWithdraw={onWithdraw}
              pending={pendingProposalId === proposal.id}
              proposal={proposal}
              registrants={data.registrants}
            />
          ))}
        </ol>
      )}

      {data.myRemoved.length > 0 ? (
        // Story 57.6: only the author sees why the organisers took their proposal out.
        <ul className="grid gap-1 rounded-lg border border-border p-3 text-sm text-muted-foreground" role="list">
          {data.myRemoved.map((removed) => (
            <li key={removed.name}>
              L&apos;orga a retiré <strong className="text-foreground">{removed.name}</strong> de la liste : {removed.reason}
            </li>
          ))}
        </ul>
      ) : null}

      {notice !== null ? <p className={cn("text-sm", notice.tone === "error" ? "text-danger" : "text-success")}>{notice.text}</p> : null}

      {vote.open && data.canPropose ? (
        <div className="grid gap-2 border-t border-border pt-4">
          <p className="text-sm text-muted-foreground">
            Propose un jeu, n&apos;importe lequel (facultatif) : {mine}/{data.limit} propositions. Proposer un jeu, c&apos;est voter pour lui.
          </p>
          <IgdbGameSearch actionLabel="Proposer" onPick={onPropose} pendingIgdbId={pendingIgdbId} />
        </div>
      ) : null}
      {vote.open && vote.proposalsOpen && data.registered && !data.canPropose ? (
        <p className="text-sm text-muted-foreground">
          Tu as proposé {data.limit} jeux : retires-en un pour en proposer un autre.
        </p>
      ) : null}
      {vote.open && !data.registered && registerHref !== undefined ? (
        <p className="text-sm text-muted-foreground">
          <Link className="font-semibold text-accent-text underline-offset-4 hover:underline" href={registerHref}>
            Inscris-toi
          </Link>{" "}
          pour proposer des jeux et voter.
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
  canReact: boolean;
  canWithdraw: boolean;
  onReact: (proposal: GameProposal, change: { voted: boolean } | { owned: boolean }) => void;
  onWithdraw: (proposal: GameProposal) => void;
  pending: boolean;
  proposal: GameProposal;
  registrants: number;
};

const TOGGLE =
  "inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded border px-3 text-sm font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-50";

function ProposalCard({ canReact, canWithdraw, onReact, onWithdraw, pending, proposal, registrants }: CardProps) {
  return (
    <li className={cn("grid gap-2 rounded-lg border bg-surface p-3", proposal.selectedRank !== null ? "border-accent" : "border-border")}>
      <div className="flex items-center gap-3">
        {proposal.coverUrl !== null ? (
          // eslint-disable-next-line @next/next/no-img-element -- IGDB covers come from their CDN, outside next/image's allow-list
          <img alt="" className="h-16 w-12 shrink-0 rounded object-cover" loading="lazy" src={proposal.coverUrl} />
        ) : (
          <span aria-hidden="true" className="flex h-16 w-12 shrink-0 items-center justify-center rounded bg-surface-2">
            <Gamepad2 className="size-5 text-muted-foreground" />
          </span>
        )}
        <div className="min-w-0 flex-1">
          {proposal.selectedRank !== null ? (
            <p className="mb-1 inline-flex items-center gap-1 rounded-full bg-accent/15 px-2 py-0.5 text-xs font-semibold text-accent-text">
              <Star aria-hidden="true" className="size-3 fill-current" />
              Au programme
            </p>
          ) : null}
          <p className="truncate text-sm font-semibold text-foreground">{proposal.name}</p>
          <p className="flex items-center gap-1 text-xs text-muted-foreground">
            <Users aria-hidden="true" className="size-3 shrink-0" />
            {playersLabel(proposal)}
          </p>
          {proposal.platforms.length > 0 ? <p className="truncate text-xs text-muted-foreground">{proposal.platforms.join(" · ")}</p> : null}
          {proposal.steamAppId !== null ? (
            <a
              className="inline-flex items-center gap-1 text-xs font-semibold text-accent-text underline-offset-4 hover:underline"
              href={`https://store.steampowered.com/app/${proposal.steamAppId}`}
              rel="noopener noreferrer"
              target="_blank"
            >
              Page Steam
              <ExternalLink aria-hidden="true" className="size-3" />
            </a>
          ) : null}
          <p className="truncate text-xs text-muted-foreground">{proposal.mine ? "Proposé par toi" : `Proposé par ${proposal.authorName}`}</p>
        </div>
        <div className="grid shrink-0 justify-items-end gap-0.5 text-right">
          <p className="text-lg font-semibold text-foreground">
            {proposal.votes} <span className="text-xs font-normal text-muted-foreground">{proposal.votes > 1 ? "votes" : "vote"}</span>
          </p>
          <p className="text-xs text-muted-foreground">{proposal.owners > 1 ? `${proposal.owners} l'ont déjà` : proposal.owners === 1 ? "1 l'a déjà" : "Personne ne l'a"}</p>
        </div>
      </div>
      {proposal.tooSmall ? (
        <p className="flex items-center gap-1.5 text-xs text-warning">
          <AlertTriangle aria-hidden="true" className="size-3.5 shrink-0" />
          {`Jusqu'à ${Math.max(proposal.maxPlayersOnline ?? 0, proposal.maxPlayersOffline ?? 0)} joueurs, ${registrants} inscrits`}
        </p>
      ) : null}
      {canReact ? (
        <div className="flex flex-wrap items-center gap-2">
          <button
            aria-pressed={proposal.myVote}
            className={cn(TOGGLE, proposal.myVote ? "border-accent bg-accent/10 text-accent-text" : "border-border text-muted-foreground hover:border-accent")}
            onClick={() => onReact(proposal, { voted: !proposal.myVote })}
            type="button"
          >
            <Heart aria-hidden="true" className={cn("size-4", proposal.myVote && "fill-current")} />
            {proposal.myVote ? "Je vote pour" : "Voter"}
          </button>
          <button
            aria-pressed={proposal.myOwned}
            className={cn(TOGGLE, proposal.myOwned ? "border-success bg-success/10 text-success" : "border-border text-muted-foreground hover:border-success")}
            onClick={() => onReact(proposal, { owned: !proposal.myOwned })}
            type="button"
          >
            {proposal.myOwned ? <Check aria-hidden="true" className="size-4" /> : <Package aria-hidden="true" className="size-4" />}
            Je l&apos;ai déjà
          </button>
          {canWithdraw ? (
            <button
              aria-label={`Retirer ma proposition : ${proposal.name}`}
              className="ml-auto inline-flex size-9 cursor-pointer items-center justify-center rounded border border-border text-muted-foreground transition-colors hover:border-danger hover:text-danger disabled:cursor-not-allowed disabled:opacity-50"
              disabled={pending}
              onClick={() => onWithdraw(proposal)}
              type="button"
            >
              <X aria-hidden="true" className="size-4" />
            </button>
          ) : null}
        </div>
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
