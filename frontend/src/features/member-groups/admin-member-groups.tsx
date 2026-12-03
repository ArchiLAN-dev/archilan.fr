"use client";

import Link from "next/link";
import { useState } from "react";
import { useRouter } from "next/navigation";
import { useQuery } from "@tanstack/react-query";
import { Plus, Users } from "lucide-react";

import { buttonVariants } from "@/components/ui/button";
import {
  createMemberGroup,
  fetchMemberGroups,
  GROUP_DESCRIPTION_MAX,
  GROUP_NAME_MAX,
  memberGroupsKey,
  type MemberGroupSummary,
} from "./member-groups-api";

const fieldClass = "min-h-9 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground";

/** Story 51.9: the admin groups of members, the audience of a community survey, and a new one. */
export function AdminMemberGroupsPage() {
  const groups = useQuery({ queryKey: memberGroupsKey, queryFn: fetchMemberGroups, staleTime: 0, retry: false });

  return (
    <div className="grid gap-6 p-6 md:p-8">
      <header>
        <h1 className="font-heading text-2xl font-bold text-foreground">Groupes de membres</h1>
        <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
          Des groupes tenus à la main (« Staff ArchiLAN 4 », « Bêta-testeurs ») pour adresser un sondage à un public que rien ne
          permet de calculer. Les membres ne voient pas les groupes dont ils font partie.
        </p>
      </header>
      <NewMemberGroupForm />
      {groups.isLoading ? <p className="text-sm text-muted-foreground">Chargement…</p> : null}
      {groups.data === null ? <p className="text-sm text-danger">Impossible de charger les groupes.</p> : null}
      {groups.data ? <MemberGroupList groups={groups.data} /> : null}
    </div>
  );
}

export function MemberGroupList({ groups }: { groups: MemberGroupSummary[] }) {
  if (groups.length === 0) {
    return <p className="text-sm text-muted-foreground">Aucun groupe pour l&apos;instant.</p>;
  }

  return (
    <ul className="grid gap-2">
      {groups.map((group) => (
        <li key={group.id}>
          <Link
            className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border bg-surface p-4 transition-colors hover:border-accent"
            href={`/admin/groupes/${group.id}`}
          >
            <span className="grid gap-0.5">
              <span className="font-semibold text-foreground">{group.name}</span>
              {group.description === null ? null : <span className="text-sm text-muted-foreground">{group.description}</span>}
            </span>
            <span className="inline-flex items-center gap-1.5 text-sm text-muted-foreground">
              <Users aria-hidden className="size-4" />
              {memberCountLabel(group.memberCount)}
            </span>
          </Link>
        </li>
      ))}
    </ul>
  );
}

export function memberCountLabel(count: number): string {
  return `${count} membre${count > 1 ? "s" : ""}`;
}

function NewMemberGroupForm() {
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [name, setName] = useState("");
  const [description, setDescription] = useState("");
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  if (!open) {
    return (
      <button className={`${buttonVariants({ variant: "primary" })} w-fit`} onClick={() => setOpen(true)} type="button">
        <Plus aria-hidden className="size-4" />
        Nouveau groupe
      </button>
    );
  }

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    const result = await createMemberGroup({ name: name.trim(), ...(description.trim() === "" ? {} : { description: description.trim() }) });
    setPending(false);
    if (!result.ok) {
      setError(result.message);
      return;
    }
    if (result.id !== null) router.push(`/admin/groupes/${result.id}`);
  }

  return (
    <form className="grid max-w-xl gap-4 rounded-xl border border-border bg-surface p-5" onSubmit={(event) => void submit(event)}>
      <h2 className="font-heading text-lg font-semibold text-foreground">Nouveau groupe</h2>
      <label className="grid gap-1 text-sm text-foreground">
        Nom
        <input className={fieldClass} maxLength={GROUP_NAME_MAX} onChange={(event) => setName(event.target.value)} required value={name} />
      </label>
      <label className="grid gap-1 text-sm text-foreground">
        Description (facultative)
        <textarea
          className={`${fieldClass} min-h-20 py-2`}
          maxLength={GROUP_DESCRIPTION_MAX}
          onChange={(event) => setDescription(event.target.value)}
          value={description}
        />
      </label>
      {error === null ? null : (
        <p className="text-sm text-danger" role="alert">
          {error}
        </p>
      )}
      <div className="flex gap-2">
        <button className={buttonVariants({ variant: "primary" })} disabled={pending || name.trim() === ""} type="submit">
          Créer
        </button>
        <button className={buttonVariants({ variant: "ghost" })} onClick={() => setOpen(false)} type="button">
          Annuler
        </button>
      </div>
    </form>
  );
}
