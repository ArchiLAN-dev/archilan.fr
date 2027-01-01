"use client";

import { useEffect, useState } from "react";
import { Loader2, RotateCcw } from "lucide-react";
import { forceReconcileSession } from "./personal-runs-api";

/** How long a start or a restart runs before the player is offered to force it (story 33.38). */
export const FORCE_RECONCILE_DELAY_MS = 2 * 60 * 1000;

/**
 * The API forces nothing while the orchestrateur still reports the start and the session is under its own threshold
 * (10 minutes for a launch): past it, the watchdog fails a start that never ends by itself.
 */
export const FORCE_RECONCILE_STILL_STARTING =
  "La partie démarre encore. Si elle reste bloquée, elle sera arrêtée automatiquement dans quelques minutes.";

/** Milliseconds left before the button shows, from the last transition of the session. 0 when it is due. */
export function forceReconcileDelayLeft(since: string | null, nowMs: number): number {
  if (since === null) return 0;
  const sinceMs = Date.parse(since);
  if (Number.isNaN(sinceMs)) return 0;
  return Math.max(0, sinceMs + FORCE_RECONCILE_DELAY_MS - nowMs);
}

type Props = {
  sessionId: string;
  /** Last transition of the session (ISO 8601), the start of the wait. */
  since: string | null;
  onResolved: () => Promise<void>;
};

/**
 * "Bloqué ? Forcer la résolution" (story 17.14), shown only once a start has run for 2 minutes: a normal start
 * takes seconds, and forcing it in that window used to fail a session about to run (story 33.38).
 */
export function ForceReconcileButton({ sessionId, since, onResolved }: Props) {
  const [visible, setVisible] = useState(false);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const timer = window.setTimeout(() => setVisible(true), forceReconcileDelayLeft(since, Date.now()));
    return () => window.clearTimeout(timer);
  }, [since]);

  if (!visible) return null;

  async function handleClick() {
    setBusy(true);
    setNotice(null);
    setError(null);
    try {
      const outcome = await forceReconcileSession(sessionId);
      if (outcome.kind === "still_starting") {
        setNotice(FORCE_RECONCILE_STILL_STARTING);
      } else if (outcome.kind === "error") {
        setError(outcome.message);
      } else {
        await onResolved();
      }
    } catch {
      setError("La page n'a pas pu se mettre à jour : recharge-la.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="mt-2 flex flex-col items-center gap-1.5">
      <button
        className="inline-flex items-center gap-2 rounded border border-border bg-background px-3 py-1.5 text-xs font-medium text-muted-foreground transition-colors hover:text-foreground disabled:opacity-50"
        disabled={busy}
        onClick={() => void handleClick()}
        type="button"
      >
        {busy ? <Loader2 aria-hidden className="size-3.5 animate-spin" /> : <RotateCcw aria-hidden className="size-3.5" />}
        Bloqué ? Forcer la résolution
      </button>
      {notice !== null && <p className="text-xs text-muted-foreground" role="status">{notice}</p>}
      {error !== null && <p className="text-xs text-[color:var(--color-danger)]" role="alert">{error}</p>}
    </div>
  );
}
