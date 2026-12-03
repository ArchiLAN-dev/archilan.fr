"use client";

import { useState } from "react";
import { useRouter } from "next/navigation";
import { useQuery } from "@tanstack/react-query";
import { Plus } from "lucide-react";

import { buttonVariants } from "@/components/ui/button";
import { communitySurveysKey, createCommunitySurvey, fetchCommunitySurveys, SURVEY_TITLE_MAX, type SurveyAudience } from "./admin-surveys-api";
import { SurveyList } from "./admin-event-surveys";
import { SurveyAudienceFields } from "./admin-survey-audience";

const fieldClass = "min-h-9 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground";

/** Story 51.7: the surveys with no event, to everyone or to a computed public, and a new one. */
export function AdminCommunitySurveysPage() {
  const surveys = useQuery({ queryKey: communitySurveysKey, queryFn: fetchCommunitySurveys, staleTime: 0, retry: false });

  return (
    <div className="grid gap-6 p-6 md:p-8">
      <header>
        <h1 className="font-heading text-2xl font-bold text-foreground">Sondages de la communauté</h1>
        <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
          Une question à tout le monde, aux adhérents, aux anciens participants ou à un groupe de membres, sans passer par un événement. Les sondages d&apos;un
          événement restent dans sa page.
        </p>
      </header>
      <NewCommunitySurveyForm />
      {surveys.isLoading ? <p className="text-sm text-muted-foreground">Chargement…</p> : null}
      {surveys.data === null ? <p className="text-sm text-danger">Impossible de charger les sondages.</p> : null}
      {surveys.data ? <SurveyList eventId={null} surveys={surveys.data} /> : null}
    </div>
  );
}

function NewCommunitySurveyForm() {
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [title, setTitle] = useState("");
  const [audience, setAudience] = useState<SurveyAudience>("members");
  const [eventIds, setEventIds] = useState<string[]>([]);
  const [groupId, setGroupId] = useState("");
  const [anonymous, setAnonymous] = useState(false);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (!open) {
    return (
      <button className={`${buttonVariants({ variant: "primary" })} w-fit`} onClick={() => setOpen(true)} type="button">
        <Plus aria-hidden className="size-4" />
        Nouveau sondage
      </button>
    );
  }

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    const result = await createCommunitySurvey({
      title: title.trim(),
      audience,
      anonymous,
      ...(audience === "alumni" ? { audienceEventIds: eventIds } : {}),
      ...(audience === "group" ? { audienceGroupId: groupId } : {}),
    });
    setPending(false);
    if (!result.ok) {
      setError(result.message);
      return;
    }
    if (result.id !== null) router.push(`/admin/sondages/${result.id}`);
  }

  return (
    <form className="grid max-w-xl gap-4 rounded-xl border border-border bg-surface p-5" onSubmit={(event) => void submit(event)}>
      <h2 className="font-heading text-lg font-semibold text-foreground">Nouveau sondage</h2>
      <label className="grid gap-1 text-sm text-foreground">
        Titre
        <input className={fieldClass} maxLength={SURVEY_TITLE_MAX} onChange={(event) => setTitle(event.target.value)} required value={title} />
      </label>
      <SurveyAudienceFields
        audience={audience}
        community
        eventIds={eventIds}
        groupId={groupId}
        onAudience={setAudience}
        onEventIds={setEventIds}
        onGroupId={setGroupId}
      />
      <label className="flex items-start gap-2 text-sm text-foreground">
        <input checked={anonymous} className="mt-1 size-4" onChange={(event) => setAnonymous(event.target.checked)} type="checkbox" />
        <span>
          Anonyme
          <span className="block text-xs text-muted-foreground">
            On saura qui a répondu, pas qui a répondu quoi. Ne change plus une fois le sondage publié.
          </span>
        </span>
      </label>
      <p className="text-xs text-muted-foreground">
        Ouvert une semaine à partir de maintenant, sans mail : la période et l&apos;envoi d&apos;un mail se règlent ensuite avec les questions.
      </p>
      {error === null ? null : (
        <p className="text-sm text-danger" role="alert">
          {error}
        </p>
      )}
      <div className="flex gap-2">
        <button
          className={buttonVariants({ variant: "primary" })}
          disabled={pending || title.trim() === "" || (audience === "alumni" && eventIds.length === 0) || (audience === "group" && groupId === "")}
          type="submit"
        >
          Créer
        </button>
        <button className={buttonVariants({ variant: "ghost" })} onClick={() => setOpen(false)} type="button">
          Annuler
        </button>
      </div>
    </form>
  );
}
