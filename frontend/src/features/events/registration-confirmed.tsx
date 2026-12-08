"use client";

import Link from "next/link";
import { CheckCircle } from "lucide-react";

import { DiscordNudge } from "@/features/discord/discord-promo";
import { GameProposalsSection } from "@/features/game-proposals/game-proposals-section";
import type { RecapSlot } from "./events-api";

type Props = {
  eventSlug: string;
  eventTitle: string;
  slots: RecapSlot[];
  /**
   * Story 57.7: the games of the evening right under the confirmation, when the event has a vote (the section shows
   * nothing otherwise). Off on the recap page, which already shows them below.
   */
  withProposals?: boolean;
};

/** The screen once the registration is confirmed: from the recap, the one-click registration or the last question. */
export function RegistrationConfirmedScreen({ eventSlug, eventTitle, slots, withProposals = false }: Props) {
  return (
    <div className="grid gap-8">
      <div className="grid gap-4 card-glow rounded-lg border border-border p-8 text-center">
        <CheckCircle aria-hidden="true" className="mx-auto size-12 text-success" />
        <h1 className="font-heading text-2xl font-bold text-foreground">Inscription confirmée !</h1>
        <p className="text-muted-foreground">
          Ton inscription pour <strong>{eventTitle}</strong> a bien été enregistrée. Un mail de confirmation est en route.
          À très bientôt !
        </p>
      </div>

      {/* The event slug is its id. */}
      {withProposals ? <GameProposalsSection eventId={eventSlug} /> : null}

      {/* Story 30.50: the next step is the community. */}
      <DiscordNudge cta="Rejoindre le Discord" title="Prochaine étape : rejoindre le Discord">
        Les annonces de l&apos;événement, la constitution des équipes et les questions de dernière minute passent par le
        Discord.
      </DiscordNudge>

      {slots.length > 0 ? (
        <section className="grid gap-3">
          <h2 className="font-heading text-lg font-semibold text-foreground">Tes jeux</h2>
          <ul className="divide-y divide-border rounded-lg border border-border" role="list">
            {slots.map((slot) => (
              <li key={slot.slotId} className="bg-background px-4 py-3 first:rounded-t-lg last:rounded-b-lg">
                <p className="text-sm font-semibold text-foreground">{slot.gameName}</p>
              </li>
            ))}
          </ul>
        </section>
      ) : null}

      <Link
        className="inline-flex min-h-11 w-full items-center justify-center rounded border border-border px-6 text-sm font-semibold text-foreground transition-colors hover:border-accent hover:text-accent-text sm:w-fit"
        href={`/evenements/${eventSlug}`}
      >
        Retour à l&apos;événement
      </Link>
    </div>
  );
}
