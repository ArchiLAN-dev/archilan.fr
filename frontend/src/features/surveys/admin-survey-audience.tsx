"use client";

import Link from "next/link";
import { useQuery } from "@tanstack/react-query";

import { fetchAdminEvents } from "@/features/admin/admin-events-api";
import { fetchMemberGroups, memberGroupsKey } from "@/features/member-groups/member-groups-api";
import type { SurveyAudience } from "./admin-surveys-api";

const fieldClass = "min-h-9 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground";

const EVENT_OPTIONS: { value: SurveyAudience; label: string }[] = [
  { value: "registrants", label: "Inscrits (avant l'événement)" },
  { value: "participants", label: "Participants (après l'événement)" },
  { value: "registration", label: "À l'inscription (étape du parcours)" },
];

/** Story 51.7: the publics of a survey with no event. */
const COMMUNITY_OPTIONS: { value: SurveyAudience; label: string }[] = [
  { value: "members", label: "Tout le monde (tous les comptes)" },
  { value: "adherents", label: "Adhérents à jour" },
  { value: "alumni", label: "Anciens participants d'événements choisis" },
  // Story 51.9: an admin group of members, kept by hand.
  { value: "group", label: "Un groupe de membres" },
];

const ALL: SurveyAudience[] = ["registration", "registrants", "participants", "members", "adherents", "alumni", "group"];

export function audienceOf(value: string, fallback: SurveyAudience = "registrants"): SurveyAudience {
  return ALL.find((audience) => audience === value) ?? fallback;
}

type Props = {
  /** A survey with no event (story 51.7) picks a community audience, an event's survey one of its registrations. */
  community: boolean;
  audience: SurveyAudience;
  onAudience: (audience: SurveyAudience) => void;
  eventIds: string[];
  onEventIds: (eventIds: string[]) => void;
  /** Story 51.9: the group of a `group` audience, "" when none is chosen yet. */
  groupId?: string;
  onGroupId?: (groupId: string) => void;
  disabled?: boolean;
};

/**
 * The public of a survey, for `alumni` the events whose participants it speaks to, for `group` (story 51.9) the admin
 * group it speaks to.
 */
export function SurveyAudienceFields({
  community,
  audience,
  onAudience,
  eventIds,
  onEventIds,
  groupId = "",
  onGroupId = () => undefined,
  disabled = false,
}: Props) {
  const options = community ? COMMUNITY_OPTIONS : EVENT_OPTIONS;

  return (
    <div className="grid gap-3">
      <label className="grid gap-1 text-sm text-foreground">
        Public
        <select
          className={fieldClass}
          disabled={disabled}
          onChange={(event) => onAudience(audienceOf(event.target.value, community ? "members" : "registrants"))}
          value={audience}
        >
          {options.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </select>
      </label>
      {community && audience === "members" ? (
        <p className="text-xs text-muted-foreground">
          Tous les comptes non bannis. Le mail ne part qu&apos;aux adresses vérifiées ; les autres voient le sondage sur le site.
        </p>
      ) : null}
      {community && audience === "alumni" ? <AlumniEvents disabled={disabled} eventIds={eventIds} onEventIds={onEventIds} /> : null}
      {community && audience === "group" ? <GroupPicker disabled={disabled} groupId={groupId} onGroupId={onGroupId} /> : null}
    </div>
  );
}

/** Story 51.9: the admin groups, with their size; the banned members of a group are left out of the survey. */
function GroupPicker({ groupId, onGroupId, disabled }: { groupId: string; onGroupId: (groupId: string) => void; disabled: boolean }) {
  const groups = useQuery({ queryKey: memberGroupsKey, queryFn: fetchMemberGroups, staleTime: 60_000, retry: false });

  return (
    <div className="grid gap-1">
      <label className="grid gap-1 text-sm text-foreground">
        Groupe
        <select className={fieldClass} disabled={disabled || !groups.data} onChange={(event) => onGroupId(event.target.value)} value={groupId}>
          <option value="">Choisir un groupe…</option>
          {(groups.data ?? []).map((group) => (
            <option key={group.id} value={group.id}>
              {group.name} ({group.memberCount} membre{group.memberCount > 1 ? "s" : ""})
            </option>
          ))}
        </select>
      </label>
      {groups.isLoading ? <p className="text-xs text-muted-foreground">Chargement des groupes…</p> : null}
      {groups.data === null ? <p className="text-xs text-danger">Impossible de charger les groupes.</p> : null}
      {groups.data?.length === 0 ? (
        <p className="text-xs text-muted-foreground">
          Aucun groupe : crée-le d&apos;abord dans{" "}
          <Link className="underline" href="/admin/groupes">
            Utilisateurs, Groupes
          </Link>
          .
        </p>
      ) : null}
      <p className="text-xs text-muted-foreground">
        Le public suit le groupe : un membre ajouté après la publication y entre, un membre retiré en sort.
      </p>
    </div>
  );
}

function AlumniEvents({ eventIds, onEventIds, disabled }: { eventIds: string[]; onEventIds: (eventIds: string[]) => void; disabled: boolean }) {
  const events = useQuery({ queryKey: ["admin-events"], queryFn: fetchAdminEvents, staleTime: 60_000, retry: false });
  const list = events.data?.kind === "ready" ? [...events.data.events].sort((a, b) => b.startsAt.localeCompare(a.startsAt)) : null;

  function toggle(id: string, checked: boolean) {
    onEventIds(checked ? [...eventIds, id] : eventIds.filter((eventId) => eventId !== id));
  }

  return (
    <fieldset className="grid gap-2 rounded-lg border border-border p-3" disabled={disabled}>
      <legend className="px-1 text-sm text-foreground">Événements ({eventIds.length} choisi{eventIds.length > 1 ? "s" : ""})</legend>
      <p className="text-xs text-muted-foreground">
        Les comptes qui ont joué à l&apos;un d&apos;eux : une place dans une session lancée, ou une inscription confirmée si
        l&apos;événement n&apos;a lancé aucune session.
      </p>
      {events.isLoading ? <p className="text-sm text-muted-foreground">Chargement…</p> : null}
      {events.data !== undefined && list === null ? <p className="text-sm text-danger">Impossible de charger les événements.</p> : null}
      {list === null ? null : (
        <ul className="grid max-h-56 gap-1 overflow-y-auto">
          {list.map((event) => (
            <li key={event.id}>
              <label className="flex items-center gap-2 text-sm text-foreground">
                <input
                  checked={eventIds.includes(event.id)}
                  className="size-4"
                  onChange={(change) => toggle(event.id, change.target.checked)}
                  type="checkbox"
                />
                {event.title}
                <span className="text-xs text-muted-foreground">{event.startsAt.slice(0, 10)}</span>
              </label>
            </li>
          ))}
        </ul>
      )}
    </fieldset>
  );
}
