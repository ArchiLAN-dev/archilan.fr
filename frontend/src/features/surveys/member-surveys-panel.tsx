"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";
import { CheckCircle, MessageCircleQuestion } from "lucide-react";

import { DEFAULT_STALE_TIME } from "@/lib/query-client";
import { surveyClosing } from "./event-survey-banner";
import { fetchMemberSurveys, MEMBER_SURVEYS_KEY, surveyAnswerPath, surveysToAnswer, type MemberSurvey } from "./surveys-api";

/** Story 51.8: `/compte/sondages`, the surveys asked of the member: to answer first, then those already answered. */
export function MemberSurveysPanel() {
  const { data, isLoading } = useQuery({
    queryKey: MEMBER_SURVEYS_KEY,
    queryFn: fetchMemberSurveys,
    staleTime: DEFAULT_STALE_TIME,
    retry: false,
  });

  if (isLoading) return <div className="h-40 w-full animate-pulse rounded-xl bg-surface" />;
  if (data === null || data === undefined) {
    return <p className="rounded-xl border border-border bg-surface p-6 text-muted-foreground">Tes sondages n&apos;ont pas pu être chargés.</p>;
  }

  return <MemberSurveysList surveys={data} />;
}

export function MemberSurveysList({ surveys }: { surveys: MemberSurvey[] }) {
  const toAnswer = surveysToAnswer(surveys);
  const answered = surveys.filter((survey) => survey.answered);

  return (
    <div className="grid gap-6">
      <section aria-labelledby="surveys-to-answer" className="grid gap-3">
        <h2 className="font-heading text-lg font-semibold text-foreground" id="surveys-to-answer">
          À répondre
        </h2>
        {toAnswer.length === 0 ? (
          <p className="rounded-xl border border-border bg-surface p-5 text-sm text-muted-foreground">Aucun sondage ne t&apos;attend pour l&apos;instant.</p>
        ) : (
          <ul className="grid gap-3">
            {toAnswer.map((survey) => (
              <SurveyRow key={survey.id} survey={survey} />
            ))}
          </ul>
        )}
      </section>

      {answered.length === 0 ? null : (
        <section aria-labelledby="surveys-answered" className="grid gap-3">
          <h2 className="font-heading text-lg font-semibold text-foreground" id="surveys-answered">
            Déjà répondu
          </h2>
          <ul className="grid gap-3">
            {answered.map((survey) => (
              <SurveyRow key={survey.id} survey={survey} />
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}

function SurveyRow({ survey }: { survey: MemberSurvey }) {
  // A nominative answer is changed until the survey closes; an anonymous one or a closed survey is only a trace.
  const action = survey.closed || (survey.answered && survey.anonymous) ? null : survey.answered ? "Modifier" : "Répondre";

  return (
    <li className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border p-4">
      <div className="flex min-w-0 flex-[1_1_240px] items-start gap-3">
        {survey.answered ? (
          <CheckCircle aria-hidden className="mt-0.5 size-5 shrink-0 text-success" />
        ) : (
          <MessageCircleQuestion aria-hidden className="mt-0.5 size-5 shrink-0 text-accent-text" />
        )}
        <div className="grid min-w-0 gap-0.5">
          <span className="font-semibold text-foreground">{survey.title}</span>
          <span className="text-xs text-muted-foreground">
            {survey.eventTitle ?? "Communauté ArchiLAN"}
            {" · "}
            {survey.closed ? "Fermé" : `Jusqu'au ${surveyClosing(survey.closesAt)}`}
          </span>
        </div>
      </div>
      {action === null ? null : (
        <Link
          className={
            survey.answered
              ? "inline-flex min-h-10 items-center rounded-lg border border-border px-4 text-sm font-semibold text-foreground transition-colors hover:border-accent"
              : "inline-flex min-h-10 items-center rounded-lg bg-accent px-4 text-sm font-semibold text-white transition-colors hover:bg-accent-hover"
          }
          href={surveyAnswerPath(survey)}
        >
          {action}
        </Link>
      )}
    </li>
  );
}
