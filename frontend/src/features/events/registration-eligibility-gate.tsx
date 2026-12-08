"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { use, useEffect, useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { AlertCircle, CalendarClock, CheckCircle, Lock, Users, XCircle } from "lucide-react";

import { apiFetch } from "@/lib/apiFetch";
import { env } from "@/lib/env";
import {
  fetchAuthProbe,
  fetchRegistrationEligibility,
  submitRegistration,
  type EligibilityReason,
  type EligibilityResult,
  type RegistrationEligibilityResult,
} from "./events-api";
import { EmailVerificationBanner } from "@/features/auth/email-verification-banner";
import { SeatCounter } from "./seat-counter";
import { RegistrationConfirmedScreen } from "./registration-confirmed";
import { useRegistrationSurveys } from "@/features/surveys/registration-questions";

// "error" results are thrown inside the queryFn so TanStack keeps the last good data when a
// 30 s background poll fails (the seat counter must not blank out on a transient failure).
type EligibilityQueryData = Exclude<RegistrationEligibilityResult, { kind: "error" }>;

export function RegistrationEligibilityGate({
  params,
}: {
  params: Promise<{ eventSlug: string }>;
}) {
  const { eventSlug } = use(params);
  const router = useRouter();
  const queryClient = useQueryClient();

  // Fresh session probe on every gate entry (staleTime 0), like the pre-TanStack effect.
  const authQuery = useQuery({
    queryKey: ["registration-auth-probe"],
    queryFn: fetchAuthProbe,
    staleTime: 0,
    retry: false,
  });

  useEffect(() => {
    if (authQuery.data === "unauthenticated") {
      router.push(`/connexion?returnTo=/evenements/${eventSlug}/inscription`);
    }
  }, [authQuery.data, eventSlug, router]);

  const eligibilityQuery = useQuery({
    queryKey: ["registration-eligibility", eventSlug],
    queryFn: async (): Promise<EligibilityQueryData> => {
      const fresh = await fetchRegistrationEligibility(eventSlug);
      if (fresh.kind === "error") throw new Error(fresh.message);
      if (fresh.kind === "not_found") return fresh;

      // 30 s poll semantics preserved from the pre-TanStack interval: once the gate decision
      // is made, a refetch only updates the seat counts in place - it never flips the
      // eligible/ineligible decision, except when capacity fills up.
      const prev = queryClient.getQueryData<EligibilityQueryData>([
        "registration-eligibility",
        eventSlug,
      ]);
      if (!prev || prev.kind !== "success") return fresh;

      const updatedResult: EligibilityResult = { ...prev.result, event: fresh.result.event };
      if (!fresh.result.eligible && fresh.result.reason === "capacity_full") {
        return {
          kind: "success",
          result: { ...updatedResult, eligible: false, reason: "capacity_full" },
        };
      }
      return { kind: "success", result: updatedResult };
    },
    enabled: authQuery.data === "authenticated",
    // Seat counts must be fresh on every mount (the pre-TanStack gate always refetched).
    staleTime: 0,
    // Poll eligibility every 30s to refresh seat count and detect capacity changes.
    refetchInterval: 30_000,
    retry: false,
  });

  // The API is unreachable (auth probe network failure) - same terminal error as before.
  if (authQuery.data === null) {
    return (
      <div className="grid gap-4 card-glow rounded-lg border border-border p-8 text-center">
        <AlertCircle aria-hidden="true" className="mx-auto size-8 text-danger" />
        <p className="font-heading text-xl font-semibold text-foreground">Erreur</p>
        <p className="text-sm text-muted-foreground">Impossible de contacter l&apos;API.</p>
      </div>
    );
  }

  const gateResult = eligibilityQuery.data;

  if (gateResult === undefined) {
    if (eligibilityQuery.isError) {
      const message =
        eligibilityQuery.error instanceof Error
          ? eligibilityQuery.error.message
          : "Impossible de contacter l'API.";
      return (
        <div className="grid gap-4 card-glow rounded-lg border border-border p-8 text-center">
          <AlertCircle aria-hidden="true" className="mx-auto size-8 text-danger" />
          <p className="font-heading text-xl font-semibold text-foreground">Erreur</p>
          <p className="text-sm text-muted-foreground">{message}</p>
        </div>
      );
    }

    return (
      <div aria-hidden="true" className="grid gap-8">
        {/* header */}
        <div className="grid gap-3">
          <div className="h-3 w-20 animate-pulse rounded bg-surface-2" />
          <div className="h-10 w-72 animate-pulse rounded bg-surface-2" />
          <div className="h-4 w-48 animate-pulse rounded bg-surface-2" />
        </div>
        {/* seat counter */}
        <div className="h-16 w-full animate-pulse rounded-lg border border-border bg-surface-2" />
        {/* eligibility panel */}
        <div className="grid gap-4 rounded-lg border border-border p-6">
          <div className="h-5 w-40 animate-pulse rounded bg-surface-2" />
          <div className="h-4 w-64 animate-pulse rounded bg-surface-2" />
          <div className="h-11 w-44 animate-pulse rounded bg-surface-2" />
        </div>
        {/* back link */}
        <div className="h-4 w-36 animate-pulse rounded bg-surface-2" />
      </div>
    );
  }

  if (gateResult.kind === "not_found") {
    return (
      <div className="grid gap-4 card-glow rounded-lg border border-border p-8 text-center">
        <XCircle aria-hidden="true" className="mx-auto size-8 text-danger" />
        <p className="font-heading text-xl font-semibold text-foreground">Événement introuvable</p>
        <p className="text-sm text-muted-foreground">Cet événement n&apos;existe pas ou n&apos;est plus accessible.</p>
        <Link className="text-sm text-accent-text hover:text-accent-text-hover" href="/evenements">
          Voir tous les événements
        </Link>
      </div>
    );
  }

  const { result } = gateResult;
  // A failed background poll keeps the last data (queryFn throws on error) and only flags
  // the seat counter as disconnected, like the pre-TanStack interval.
  const seatCounterDisconnected = eligibilityQuery.isError;

  return (
    <article className="grid gap-8">
      <header className="grid gap-2">
        <h1 className="font-heading text-4xl font-bold leading-tight text-foreground">
          {result.event.title}
        </h1>
        <p className="text-sm text-muted-foreground">
          {result.event.venue} · <time dateTime={result.event.startsAt}>{formatDate(result.event.startsAt)}</time>
        </p>
      </header>

      <SeatCounter
        capacity={result.event.capacity}
        confirmedRegistrations={result.event.confirmedRegistrations}
        loading={seatCounterDisconnected}
      />

      {result.eligible ? (
        <EligiblePanel eventSlug={eventSlug} withGames={result.event.gameSelectionEnabled !== false} />
      ) : result.reason === "private_event" ? (
        <>
          <IneligiblePanel
            hasAccessCode={result.event.hasPrivateAccessPassword === true}
            opensAt={result.opensAt}
            reason={result.reason}
          />
          <p className="text-sm text-muted-foreground">
            Pas encore adhérent ?{" "}
            <Link className="font-semibold text-accent-text hover:underline" href="/adhesion">
              Adhérer à ArchiLAN
            </Link>
          </p>
          {result.event.hasPrivateAccessPassword === true ? (
            <PrivateAccessDisclosure
              eventSlug={eventSlug}
              onGranted={() =>
                queryClient.setQueryData<EligibilityQueryData>(
                  ["registration-eligibility", eventSlug],
                  (prev) =>
                    prev?.kind === "success"
                      ? { kind: "success", result: { ...prev.result, eligible: true, reason: null } }
                      : prev,
                )
              }
            />
          ) : null}
        </>
      ) : result.reason === "email_not_verified" ? (
        <EmailVerificationBanner />
      ) : (
        <IneligiblePanel reason={result.reason} opensAt={result.opensAt} />
      )}

      <Link className="text-sm text-accent-text hover:text-accent-text-hover" href={`/evenements/${eventSlug}`}>
        Retour à la page de l&apos;événement
      </Link>
    </article>
  );
}

type ReserveState =
  | { kind: "idle" }
  | { kind: "loading" }
  | { kind: "reserved"; registrationId: string; confirmError?: string }
  /** Story 57.7: the one-click registration of an event without Archipelago selection went through. */
  | { kind: "confirmed"; eventTitle: string }
  | { kind: "already_registered"; registrationId: string }
  | { kind: "capacity_full" }
  | { kind: "email_not_verified" }
  | { kind: "error"; message: string | null };

/**
 * Story 57.1: where the panel sends the member once their seat is held. A fresh reservation goes to the games step,
 * or, on an event without Archipelago selection, to the questions step (which moves on to the recap when there are
 * none); a member already registered goes to the recap.
 */
export function stepAfterReservation(
  kind: "reserved" | "already_registered",
  withGames: boolean,
): { step: "jeux" | "questions" | "recap"; label: string } {
  if (kind === "already_registered") return { step: "recap", label: "Voir mon récapitulatif →" };
  return withGames ? { step: "jeux", label: "Choisir mes jeux →" } : { step: "questions", label: "Confirmer mon inscription →" };
}

export function EligiblePanel({ eventSlug, withGames }: { eventSlug: string; withGames: boolean }) {
  const queryClient = useQueryClient();
  const router = useRouter();
  const [state, setState] = useState<ReserveState>({ kind: "idle" });
  // Story 57.7: the organisers' questions at registration come before the one-click confirmation.
  const surveys = useRegistrationSurveys(eventSlug);

  if (state.kind === "confirmed") {
    return <RegistrationConfirmedScreen eventSlug={eventSlug} eventTitle={state.eventTitle} slots={[]} withProposals />;
  }

  if (state.kind === "capacity_full") {
    return (
      <div className="grid gap-4 rounded-lg border border-danger/40 bg-surface/40 backdrop-blur-md p-6">
        <div className="flex items-center gap-3">
          <XCircle aria-hidden="true" className="size-5 text-danger" />
          <p className="font-heading text-xl font-semibold text-foreground">Événement complet</p>
        </div>
        <p className="text-sm leading-6 text-muted-foreground">
          Toutes les places viennent d&apos;être réservées. Surveille les annonces ArchiLAN pour les prochaines sessions.
        </p>
        <Link
          className="text-sm text-accent-text hover:text-accent-text-hover"
          href={`/evenements/${eventSlug}`}
        >
          Retour à l&apos;événement
        </Link>
      </div>
    );
  }

  if (state.kind === "reserved" || state.kind === "already_registered") {
    const next = stepAfterReservation(state.kind, withGames);
    return (
      <div className="grid gap-4 rounded-lg border border-success/40 bg-surface/40 backdrop-blur-md p-6">
        <div className="flex items-center gap-3">
          <CheckCircle aria-hidden="true" className="size-5 text-success" />
          <p className="font-heading text-xl font-semibold text-foreground">
            {state.kind === "already_registered" ? "Tu es déjà inscrit" : "Place réservée"}
          </p>
        </div>
        <p className="text-sm leading-6 text-muted-foreground">
          {state.kind === "already_registered"
            ? withGames
              ? "Tu as déjà une inscription pour cet événement. Retrouve tes jeux et confirme-la depuis le récapitulatif si ce n'est pas encore fait."
              : "Tu as déjà une inscription pour cet événement. Confirme-la depuis le récapitulatif si ce n'est pas encore fait."
            : withGames
              ? "Ta place est réservée, mais ton inscription n'est pas encore confirmée. Choisis tes jeux, puis confirme ton inscription depuis le récapitulatif : tu recevras alors un email de confirmation."
              : "Ta place est réservée, mais ton inscription n'est pas encore confirmée. Confirme-la depuis le récapitulatif : tu recevras alors un email de confirmation."}
        </p>
        {state.kind === "reserved" && state.confirmError !== undefined ? (
          <p className="text-sm text-danger" role="alert">{state.confirmError}</p>
        ) : null}
        <p className="text-xs text-muted-foreground">
          Réf. inscription&nbsp;: <code className="font-mono">{state.registrationId}</code>
        </p>
        <Link
          className="inline-flex min-h-12 w-fit items-center justify-center rounded bg-accent px-6 font-semibold text-white transition-colors hover:bg-accent-hover"
          href={`/evenements/${eventSlug}/inscription/${state.registrationId}/${next.step}`}
        >
          {next.label}
        </Link>
      </div>
    );
  }

  async function handleReserve() {
    setState({ kind: "loading" });

    try {
      const res = await apiFetch(`${env.apiBaseUrl}/events/${eventSlug}/registrations`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
      });

      if (res.status === 409) {
        setState({ kind: "capacity_full" });
        return;
      }

      if (!res.ok) {
        // Story 4.22: say why (unverified email, closed in the meantime...) instead of "try again".
        const failure = apiFailure(await res.json().catch(() => null));
        setState(failure.code === "email_not_verified" ? { kind: "email_not_verified" } : { kind: "error", message: failure.message });
        return;
      }

      const payload: unknown = await res.json();
      const data = payload && typeof payload === "object" && "data" in payload
        ? (payload as { data: unknown }).data
        : null;

      if (
        data &&
        typeof data === "object" &&
        "registrationId" in data &&
        typeof (data as { registrationId?: unknown }).registrationId === "string"
      ) {
        const registrationId = (data as { outcome: string; registrationId: string }).registrationId;
        const outcome = (data as { outcome: string; registrationId: string }).outcome;
        // The event-page CTA caches my-registration: a fresh reservation must invalidate it.
        void queryClient.invalidateQueries({ queryKey: ["event-my-registration"] });
        if (outcome !== "already_registered" && !withGames) {
          await confirmAtOnce(registrationId);
          return;
        }
        setState(
          outcome === "already_registered"
            ? { kind: "already_registered", registrationId }
            : { kind: "reserved", registrationId },
        );
      } else {
        setState({ kind: "error", message: null });
      }
    } catch {
      setState({ kind: "error", message: null });
    }
  }

  /**
   * Story 57.7: without Archipelago selection there is nothing to choose between reserving and confirming, so one
   * click does both. The organisers' questions, when there are some, come first: their last answer confirms.
   */
  async function confirmAtOnce(registrationId: string) {
    const questionsHref = `/evenements/${eventSlug}/inscription/${registrationId}/questions`;
    if (surveys !== undefined && surveys.length > 0) {
      router.push(questionsHref);
      return;
    }
    const result = await submitRegistration(registrationId);
    if (result.kind === "questions") {
      router.push(questionsHref);
      return;
    }
    if (result.kind === "error") {
      // The seat stays held: the reserved screen leads to the recap, where the member confirms by hand.
      setState({ kind: "reserved", registrationId, confirmError: result.message });
      return;
    }
    void queryClient.invalidateQueries({ queryKey: ["event-my-registration"] });
    setState({ kind: "confirmed", eventTitle: result.eventTitle ?? "l'événement" });
  }

  if (state.kind === "email_not_verified") {
    return <EmailVerificationBanner />;
  }

  return (
    <div className="grid gap-5 rounded-lg border border-success/40 bg-surface/40 backdrop-blur-md p-6">
      <div className="flex items-center gap-3">
        <CheckCircle aria-hidden="true" className="size-5 text-success" />
        <p className="font-heading text-xl font-semibold text-foreground">Inscription disponible</p>
      </div>
      <p className="text-sm leading-6 text-muted-foreground">
        {withGames
          ? "Tu peux commencer ton inscription pour cet événement. Tu choisiras tes jeux et configureras tes options Archipelago dans les étapes suivantes."
          : "Un clic suffit : ta place est réservée et ton inscription confirmée, avec un mail de confirmation."}
      </p>
      {state.kind === "error" ? (
        <p className="text-sm text-danger" role="alert">{state.message ?? "Une erreur est survenue. Réessaie dans quelques instants."}</p>
      ) : null}
      <button
        className="inline-flex min-h-12 w-fit items-center justify-center rounded bg-accent px-6 font-semibold text-white transition-colors hover:bg-accent-hover disabled:opacity-50"
        disabled={state.kind === "loading"}
        onClick={() => { void handleReserve(); }}
        type="button"
      >
        {state.kind === "loading" ? "Inscription…" : withGames ? "Commencer l’inscription" : "S'inscrire"}
      </button>
    </div>
  );
}

function IneligiblePanel({
  reason,
  opensAt,
  hasAccessCode = false,
}: {
  reason: EligibilityReason | null;
  opensAt: string | null;
  hasAccessCode?: boolean;
}) {
  const info = ineligibleInfo(reason, opensAt, hasAccessCode);

  return (
    <div className="grid gap-4 card-glow rounded-lg border border-border p-6">
      <div className="flex items-center gap-3">
        {info.icon}
        <p className="font-heading text-xl font-semibold text-foreground">{info.title}</p>
      </div>
      <p className="text-sm leading-6 text-muted-foreground">{info.description}</p>
    </div>
  );
}

function ineligibleInfo(
  reason: EligibilityReason | null,
  opensAt: string | null,
  hasAccessCode: boolean,
): { icon: React.ReactNode; title: string; description: string } {
  switch (reason) {
    case "private_event":
      return {
        icon: <Lock aria-hidden="true" className="size-5 text-muted-foreground" />,
        title: "Événement privé",
        description: hasAccessCode
          ? "Cet événement est réservé aux adhérents ArchiLAN à jour de leur cotisation. Si tu as un code d'accès, utilise-le ci-dessous."
          : "Cet événement est réservé aux adhérents ArchiLAN à jour de leur cotisation.",
      };
    case "event_completed":
      return {
        icon: <XCircle aria-hidden="true" className="size-5 text-muted-foreground" />,
        title: "Événement terminé",
        description: "Cet événement est terminé. Consulte les prochaines sessions sur la page des événements.",
      };
    case "event_in_progress":
      return {
        icon: <XCircle aria-hidden="true" className="size-5 text-muted-foreground" />,
        title: "Événement en cours",
        description: "Cet événement a déjà commencé. Les inscriptions ne sont plus disponibles.",
      };
    case "registration_not_open_yet":
      return {
        icon: <CalendarClock aria-hidden="true" className="size-5 text-accent-text" />,
        title: "Inscriptions pas encore ouvertes",
        description: opensAt
          ? `Les inscriptions ouvrent le ${formatDate(opensAt)}. Reviens à cette date pour t'inscrire.`
          : "Les inscriptions ne sont pas encore ouvertes pour cet événement.",
      };
    case "registration_closed":
      return {
        icon: <XCircle aria-hidden="true" className="size-5 text-danger" />,
        title: "Inscriptions fermées",
        description: "La période d'inscription pour cet événement est terminée.",
      };
    case "capacity_full":
      return {
        icon: <Users aria-hidden="true" className="size-5 text-danger" />,
        title: "Complet",
        description: "Toutes les places sont réservées. Surveille les annonces ArchiLAN pour les prochaines sessions.",
      };
    default:
      return {
        icon: <XCircle aria-hidden="true" className="size-5 text-danger" />,
        title: "Inscription indisponible",
        description: "L'inscription n'est pas disponible pour cet événement actuellement.",
      };
  }
}

function PrivateAccessDisclosure({
  eventSlug,
  onGranted,
}: {
  eventSlug: string;
  onGranted: () => void;
}) {
  // Story 4.23: a refused code and a failed check are two different messages.
  const [status, setStatus] = useState<"idle" | "loading" | "refused" | "limited" | "error">("idle");
  const [password, setPassword] = useState("");

  async function handleSubmit(e: React.FormEvent) {
    e.preventDefault();
    if (!password || status === "loading") return;
    setStatus("loading");

    try {
      const res = await apiFetch(`${env.apiBaseUrl}/events/${eventSlug}/verify-private-access`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ password }),
      });

      if (!res.ok) {
        setStatus(codeCheckFailure(res.status));
        return;
      }

      const payload: unknown = await res.json();
      if (isGrantedResponse(payload)) {
        onGranted();
      } else {
        setStatus("refused");
      }
    } catch {
      setStatus("error");
    }
  }

  return (
    <details className="card-glow rounded-lg border border-border">
      <summary className="cursor-pointer select-none px-5 py-4 text-sm font-semibold text-foreground hover:text-accent-text">
        J&apos;ai un code d&apos;accès
      </summary>
      <div className="border-t border-border p-5">
        <form className="grid gap-4" onSubmit={(e) => { void handleSubmit(e); }}>
          <div className="grid gap-1.5">
            <label className="text-sm font-medium text-foreground" htmlFor="private-access-password">
              Code d&apos;accès
            </label>
            <input
              autoComplete="off"
              className="h-10 rounded border border-border bg-background px-3 text-sm text-foreground focus:outline-none focus:ring-2 focus:ring-accent"
              disabled={status === "loading"}
              id="private-access-password"
              onChange={(e) => {
                setPassword(e.target.value);
                if (status === "error" || status === "refused") setStatus("idle");
              }}
              type="password"
              value={password}
            />
            {status === "refused" ? (
              <p className="text-xs text-danger" role="alert">Code d&apos;accès invalide.</p>
            ) : status === "limited" ? (
              <p className="text-xs text-danger" role="alert">Trop d&apos;essais. Réessaie dans une heure.</p>
            ) : status === "error" ? (
              <p className="text-xs text-danger" role="alert">Impossible de vérifier le code pour le moment. Réessaie dans quelques instants.</p>
            ) : null}
          </div>
          <button
            className="inline-flex min-h-10 w-fit items-center justify-center rounded bg-accent px-5 text-sm font-semibold text-white transition-colors hover:bg-accent-hover disabled:opacity-50"
            disabled={status === "loading" || !password}
            type="submit"
          >
            {status === "loading" ? "Vérification…" : "Accéder"}
          </button>
        </form>
      </div>
    </details>
  );
}

function formatDate(value: string) {
  return new Intl.DateTimeFormat("fr-FR", {
    dateStyle: "long",
  }).format(new Date(value));
}

function isGrantedResponse(payload: unknown): boolean {
  if (!payload || typeof payload !== "object") return false;
  const data = (payload as { data?: unknown }).data;
  return (
    !!data &&
    typeof data === "object" &&
    "granted" in (data as Record<string, unknown>) &&
    (data as { granted?: unknown }).granted === true
  );
}

/** The API's error envelope `{ error: { code, message } }`, read without trusting its shape. */
export function apiFailure(payload: unknown): { code: string | null; message: string | null } {
  const error: unknown = payload && typeof payload === "object" && "error" in payload ? payload.error : null;
  if (!error || typeof error !== "object") return { code: null, message: null };
  const code: unknown = "code" in error ? error.code : null;
  const message: unknown = "message" in error ? error.message : null;
  return {
    code: typeof code === "string" ? code : null,
    message: typeof message === "string" && message !== "" ? message : null,
  };
}

/** Story 4.24: ten refused codes in the hour block the member for a while; any other failure is a failed check. */
export function codeCheckFailure(httpStatus: number): "limited" | "error" {
  return httpStatus === 429 ? "limited" : "error";
}
