"use client";

import Link from "next/link";
import { useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { AlertCircle, CheckCircle, Trash2 } from "lucide-react";

import { apiFetch } from "@/lib/apiFetch";
import { env } from "@/lib/env";

type CancelState =
  | { kind: "idle" }
  | { kind: "confirming" }
  | { kind: "cancelling" }
  | { kind: "error"; message: string };

/** The API's error message on a refused cancellation, or null when the body carries none. */
export function cancelFailureMessage(body: unknown): string | null {
  if (typeof body !== "object" || body === null || !("error" in body)) return null;
  const { error } = body;
  if (typeof error !== "object" || error === null || !("message" in error)) return null;
  return typeof error.message === "string" ? error.message : null;
}

type Props = {
  registrationId: string;
  /** Called once the API cancelled the registration; the page then shows the cancelled screen. */
  onCancelled: () => void;
};

/**
 * Story 57.1: the member cancels their registration. It lived on the games step only; an event without
 * Archipelago skips that step, so the recap carries it too.
 */
export function CancelRegistration({ registrationId, onCancelled }: Props) {
  const queryClient = useQueryClient();
  const [state, setState] = useState<CancelState>({ kind: "idle" });

  async function handleConfirmed() {
    setState({ kind: "cancelling" });
    try {
      const res = await apiFetch(`${env.apiBaseUrl}/registrations/${registrationId}`, { method: "DELETE" });
      if (!res.ok) {
        const body: unknown = await res.json().catch(() => null);
        setState({ kind: "error", message: cancelFailureMessage(body) ?? "Impossible d'annuler l'inscription." });
        return;
      }
      // The event-page CTA caches my-registration: a cancellation must invalidate it.
      void queryClient.invalidateQueries({ queryKey: ["event-my-registration"] });
      onCancelled();
    } catch {
      setState({ kind: "error", message: "Impossible de contacter l'API." });
    }
  }

  if (state.kind === "confirming") {
    return (
      <div className="rounded-lg border border-danger/40 bg-surface/40 backdrop-blur-md p-5">
        <p className="font-semibold text-foreground">Annuler mon inscription ?</p>
        <p className="mt-1 text-sm text-muted-foreground">
          Ta place sera libérée et tu ne pourras plus accéder à cet événement avec cette inscription.
          Cette action est irréversible.
        </p>
        <div className="mt-4 flex flex-wrap gap-3">
          <button
            className="inline-flex min-h-10 cursor-pointer items-center justify-center rounded border border-danger bg-danger px-5 text-sm font-semibold text-white transition-colors hover:bg-danger/90"
            type="button"
            onClick={() => {
              void handleConfirmed();
            }}
          >
            Confirmer l&apos;annulation
          </button>
          <button
            className="inline-flex min-h-10 cursor-pointer items-center justify-center rounded border border-border px-5 text-sm font-semibold text-foreground transition-colors hover:border-accent"
            type="button"
            onClick={() => setState({ kind: "idle" })}
          >
            Garder mon inscription
          </button>
        </div>
      </div>
    );
  }

  if (state.kind === "cancelling") {
    return <p className="text-sm text-muted-foreground">Annulation en cours…</p>;
  }

  return (
    <div className="grid gap-2">
      <button
        className="inline-flex min-h-10 w-fit cursor-pointer items-center gap-2 rounded border border-danger/30 px-4 text-sm font-medium text-danger transition-colors hover:border-danger hover:bg-danger/10"
        type="button"
        onClick={() => setState({ kind: "confirming" })}
      >
        <Trash2 aria-hidden="true" className="size-4" />
        Annuler mon inscription
      </button>
      {state.kind === "error" ? (
        <p className="flex items-center gap-2 text-sm text-danger">
          <AlertCircle aria-hidden="true" className="size-4 shrink-0" />
          {state.message}
        </p>
      ) : null}
    </div>
  );
}

export function RegistrationCancelledScreen({ eventSlug }: { eventSlug: string }) {
  return (
    <div className="grid gap-4 card-glow rounded-lg border border-border p-8 text-center">
      <CheckCircle aria-hidden="true" className="mx-auto size-10 text-success" />
      <h1 className="font-heading text-2xl font-bold text-foreground">Inscription annulée</h1>
      <p className="text-sm text-muted-foreground">
        Ta place a été libérée. Tu peux revenir sur la page de l&apos;événement si tu changes d&apos;avis.
      </p>
      <Link
        className="inline-flex min-h-11 items-center justify-center justify-self-center rounded border border-accent px-5 text-sm font-semibold text-accent-text transition-colors hover:bg-accent/10"
        href={`/evenements/${eventSlug}`}
      >
        Retour à l&apos;événement
      </Link>
    </div>
  );
}
