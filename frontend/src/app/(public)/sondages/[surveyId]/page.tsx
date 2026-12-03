import type { Metadata } from "next";
import { SurveyResponseGate } from "@/features/surveys/survey-response-form";

export const metadata: Metadata = {
  title: "Sondage",
  description: "Réponds aux questions de l'équipe ArchiLAN.",
  openGraph: { title: "Sondage" },
  robots: { index: false, follow: false },
};

type SurveyPageProps = {
  params: Promise<{ surveyId: string }>;
};

/** Story 51.8: a member answers a community survey, one with no event. */
export default function CommunitySurveyPage({ params }: SurveyPageProps) {
  return (
    <div className="mx-auto max-w-2xl px-4 py-10 sm:px-6">
      <SurveyResponseGate params={params} />
    </div>
  );
}
