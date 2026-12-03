import type { Metadata } from "next";

import { MemberSurveysPanel } from "@/features/surveys/member-surveys-panel";

// Story 51.8: the surveys asked of the member, community and event surveys alike.
export const metadata: Metadata = { title: "Sondages" };

export default function SondagesPage() {
  return <MemberSurveysPanel />;
}
