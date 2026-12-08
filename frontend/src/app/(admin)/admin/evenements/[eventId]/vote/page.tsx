import type { Metadata } from "next";

import { AdminGameVotePage } from "@/features/game-proposals/admin-game-vote";

export const metadata: Metadata = {
  title: "Vote sur les jeux",
};

type Props = {
  params: Promise<{ eventId: string }>;
};

export default function EventGameVotePage({ params }: Props) {
  return <AdminGameVotePage params={params} />;
}
