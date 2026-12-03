import type { Metadata } from "next";

import { AdminSurveyPage } from "@/features/surveys/admin-survey-page";

export const metadata: Metadata = {
  title: "Sondage",
};

type Props = {
  params: Promise<{ surveyId: string }>;
};

/** Story 51.7: a community survey, with the editor and the results of an event's survey. */
export default function AdminSondagePage({ params }: Props) {
  return <AdminSurveyPage params={params} />;
}
