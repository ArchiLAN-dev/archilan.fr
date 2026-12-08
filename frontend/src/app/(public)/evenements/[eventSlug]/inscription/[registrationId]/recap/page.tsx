import type { Metadata } from "next";
import { RegistrationRecapGate } from "@/features/events/registration-recap-gate";
import { HubLink } from "@/features/registrant-hub/hub-link";
import { PresenceCard } from "@/features/presence/presence-editor";
import { BroadcastConsentCard } from "@/features/streaming/broadcast-consent-card";
import { RegistrationGameProposals } from "@/features/game-proposals/game-proposals-section";

export const metadata: Metadata = {
  title: "Récapitulatif de l'inscription",
  description: "Vérifiez et confirmez votre inscription à l'événement ArchiLAN.",
  robots: { index: false, follow: false },
};

type RecapPageProps = {
  params: Promise<{ eventSlug: string; registrationId: string }>;
};

export default function RecapPage({ params }: RecapPageProps) {
  return (
    <div className="mx-auto max-w-content px-4 py-10 sm:px-6">
      {/* Story 53.7: back to the registrant space. */}
      <HubLink params={params} />
      <RegistrationRecapGate params={params} />
      {/* Story 57.3: on an evening with a vote, the registrant may propose games (optional). */}
      <RegistrationGameProposals params={params} />
      {/* Story 47.1: whether the ArchiLAN broadcast may show the member's stream. */}
      <BroadcastConsentCard params={params} />
      {/* Story 52.2: when the member is at the event. */}
      <PresenceCard params={params} />
    </div>
  );
}
