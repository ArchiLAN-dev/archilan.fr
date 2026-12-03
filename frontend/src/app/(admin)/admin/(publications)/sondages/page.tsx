import type { Metadata } from "next";

import { AdminCommunitySurveysPage } from "@/features/surveys/admin-community-surveys";

export const metadata: Metadata = {
  title: "Sondages de la communauté",
};

/** Story 51.7: the surveys with no event. */
export default function AdminSondagesPage() {
  return <AdminCommunitySurveysPage />;
}
