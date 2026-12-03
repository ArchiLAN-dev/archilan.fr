"use client";

import Link from "next/link";
import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { MessageCircleQuestion, X } from "lucide-react";

import { useAuth } from "@/features/auth/auth-context";
import { DEFAULT_STALE_TIME } from "@/lib/query-client";
import { fetchMemberSurveys, MEMBER_SURVEYS_KEY, surveyAnswerPath, surveysToAnswer, type MemberSurvey } from "./surveys-api";

const DISMISSED_KEY = "archilan.home-survey-banner.dismissed";

function readDismissed(): boolean {
  try {
    return typeof window !== "undefined" && window.sessionStorage.getItem(DISMISSED_KEY) === "1";
  } catch {
    return false;
  }
}

/**
 * Story 51.8: on the home page, for a logged-in member, the survey waiting for their answer that closes soonest,
 * with how many others wait. Hidden for the session once dismissed; never shown to a visitor.
 */
export function HomeSurveyBanner() {
  const { user } = useAuth();
  const [dismissed, setDismissed] = useState(readDismissed);
  const { data } = useQuery({
    // A visitor is asked nothing: no call, no 401 to refresh.
    enabled: user !== null,
    queryKey: MEMBER_SURVEYS_KEY,
    queryFn: fetchMemberSurveys,
    staleTime: DEFAULT_STALE_TIME,
    retry: false,
  });

  if (user === null || dismissed) return null;

  return (
    <HomeSurveyNotice
      onDismiss={() => {
        try {
          window.sessionStorage.setItem(DISMISSED_KEY, "1");
        } catch {
          // Private mode: hidden until the page is left, which is enough.
        }
        setDismissed(true);
      }}
      surveys={data ?? []}
    />
  );
}

type HomeSurveyNoticeProps = { surveys: MemberSurvey[]; onDismiss?: () => void };

export function HomeSurveyNotice({ surveys, onDismiss }: HomeSurveyNoticeProps) {
  const waiting = surveysToAnswer(surveys);
  const first = waiting[0];
  if (first === undefined) return null;
  const others = waiting.length - 1;

  return (
    <section aria-label="Sondage à répondre" className="flex max-w-xl items-start gap-3 rounded-xl border border-accent/40 bg-background/70 p-4 backdrop-blur-sm">
      <MessageCircleQuestion aria-hidden className="mt-0.5 size-5 shrink-0 text-accent-text" />
      <div className="grid min-w-0 flex-1 gap-1">
        <p className="text-sm text-foreground">
          Un sondage t&apos;attend : <span className="font-semibold">{first.title}</span>
        </p>
        <p className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
          <Link className="font-semibold text-accent-text hover:underline" href={surveyAnswerPath(first)}>
            Répondre
          </Link>
          {others > 0 ? (
            <Link className="text-muted-foreground hover:text-foreground hover:underline" href="/compte/sondages">
              et {others} {others > 1 ? "autres" : "autre"}
            </Link>
          ) : null}
        </p>
      </div>
      {onDismiss === undefined ? null : (
        <button
          aria-label="Masquer"
          className="inline-flex size-8 shrink-0 items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-surface-2 hover:text-foreground"
          onClick={onDismiss}
          type="button"
        >
          <X aria-hidden className="size-4" />
        </button>
      )}
    </section>
  );
}
