"use client";

import { useId, useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Gamepad2, Search, Users } from "lucide-react";

import { useDebouncedValue } from "@/lib/use-debounced-value";
import { fetchIgdbSearch, IGDB_MIN_QUERY_LENGTH, playersLabel, type IgdbGameCard, type IgdbSearchResult } from "./game-proposals-api";

/** A day on the server; an hour here is plenty for a field the member types into a few times. */
const SEARCH_STALE_TIME = 60 * 60 * 1000;

type Props = {
  /** What a result's button does (story 57.3: propose the game). */
  actionLabel: string;
  onPick: (game: IgdbGameCard) => void;
  /** A result being handled (its button waits). */
  pendingIgdbId?: number | null;
};

/**
 * Story 57.2: search any game on IGDB (not only the Archipelago catalogue), with its platforms and how many can
 * play. Waits for a pause in the typing; the API caches and limits the searches.
 */
export function IgdbGameSearch({ actionLabel, onPick, pendingIgdbId = null }: Props) {
  const inputId = useId();
  const [query, setQuery] = useState("");
  const debounced = useDebouncedValue(query.trim(), 350);
  const enabled = debounced.length >= IGDB_MIN_QUERY_LENGTH;

  const { data, isFetching } = useQuery({
    queryKey: ["igdb-search", debounced.toLowerCase()],
    queryFn: () => fetchIgdbSearch(debounced),
    enabled,
    staleTime: SEARCH_STALE_TIME,
    retry: false,
  });

  return (
    <div className="grid gap-3">
      <label className="text-sm font-semibold text-foreground" htmlFor={inputId}>
        Chercher un jeu
      </label>
      <div className="relative">
        <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
        <input
          autoComplete="off"
          className="min-h-11 w-full rounded border border-border bg-background pl-9 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus:border-accent focus:outline-none"
          id={inputId}
          onChange={(event) => setQuery(event.target.value)}
          placeholder="Lockdown Protocol, Among Us, Mario Kart…"
          type="search"
          value={query}
        />
      </div>
      <IgdbSearchResults
        actionLabel={actionLabel}
        loading={enabled && isFetching && data === undefined}
        onPick={onPick}
        pendingIgdbId={pendingIgdbId}
        result={enabled ? (data ?? null) : null}
      />
    </div>
  );
}

type ResultsProps = {
  actionLabel: string;
  loading: boolean;
  onPick: (game: IgdbGameCard) => void;
  pendingIgdbId: number | null;
  /** null before the member typed enough. */
  result: IgdbSearchResult | null;
};

export function IgdbSearchResults({ actionLabel, loading, onPick, pendingIgdbId, result }: ResultsProps) {
  if (loading) return <p className="text-sm text-muted-foreground">Recherche…</p>;
  if (result === null || result.kind === "too_short") return null;
  if (result.kind !== "found") return <p className="text-sm text-danger">{result.message}</p>;
  if (result.games.length === 0) return <p className="text-sm text-muted-foreground">Aucun jeu trouvé.</p>;

  return (
    <ul className="grid gap-2" role="list">
      {result.games.map((game) => (
        <li className="flex items-center gap-3 rounded-lg border border-border bg-surface p-2" key={game.igdbId}>
          {game.coverUrl !== null ? (
            // eslint-disable-next-line @next/next/no-img-element -- IGDB covers come from their CDN, outside next/image's allow-list
            <img alt="" className="h-16 w-12 shrink-0 rounded object-cover" loading="lazy" src={game.coverUrl} />
          ) : (
            <span aria-hidden="true" className="flex h-16 w-12 shrink-0 items-center justify-center rounded bg-surface-2">
              <Gamepad2 className="size-5 text-muted-foreground" />
            </span>
          )}
          <div className="min-w-0 flex-1">
            <p className="truncate text-sm font-semibold text-foreground">{game.name}</p>
            <p className="flex items-center gap-1 text-xs text-muted-foreground">
              <Users aria-hidden="true" className="size-3 shrink-0" />
              {playersLabel(game)}
            </p>
            {game.platforms.length > 0 ? (
              <p className="truncate text-xs text-muted-foreground">{game.platforms.join(" · ")}</p>
            ) : null}
          </div>
          <button
            aria-label={`${actionLabel} : ${game.name}`}
            className="inline-flex min-h-9 shrink-0 cursor-pointer items-center rounded border border-accent px-3 text-sm font-semibold text-accent-text transition-colors hover:bg-accent/10 disabled:cursor-not-allowed disabled:opacity-50"
            disabled={pendingIgdbId !== null}
            onClick={() => onPick(game)}
            type="button"
          >
            {pendingIgdbId === game.igdbId ? "…" : actionLabel}
          </button>
        </li>
      ))}
    </ul>
  );
}
