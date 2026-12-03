"use client";

import Link from "next/link";
import { use, useState } from "react";
import { useRouter } from "next/navigation";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { ArrowLeft, Trash2, UserMinus } from "lucide-react";

import { buttonVariants } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { UserCombobox } from "@/features/admin/admin-user-combobox";
import type { UserSearchResult } from "@/features/admin/admin-membership-api";
import { memberCountLabel } from "./admin-member-groups";
import {
  addGroupMember,
  deleteMemberGroup,
  fetchMemberGroup,
  GROUP_DESCRIPTION_MAX,
  GROUP_NAME_MAX,
  memberGroupKey,
  memberGroupsKey,
  removeGroupMember,
  reviseMemberGroup,
  type GroupMutationResult,
  type MemberGroup,
} from "./member-groups-api";

const fieldClass = "min-h-9 w-full rounded-lg border border-border bg-background px-3 text-sm text-foreground";

/** Story 51.9: one admin group, its name, its description and its members. */
export function AdminMemberGroupPage({ params }: { params: Promise<{ groupId: string }> }) {
  const { groupId } = use(params);
  const group = useQuery({ queryKey: memberGroupKey(groupId), queryFn: () => fetchMemberGroup(groupId), staleTime: 0, retry: false });

  const back = (
    <Link className="inline-flex items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground" href="/admin/groupes">
      <ArrowLeft aria-hidden className="size-4" />
      Groupes
    </Link>
  );

  return (
    <div className="grid gap-6 p-6 md:p-8">
      {back}
      {group.isLoading ? <p className="text-sm text-muted-foreground">Chargement…</p> : null}
      {!group.isLoading && !group.data ? <p className="text-sm text-danger">Groupe introuvable.</p> : null}
      {group.data ? <MemberGroupEditor group={group.data} /> : null}
    </div>
  );
}

export function MemberGroupEditor({ group }: { group: MemberGroup }) {
  const router = useRouter();
  const queryClient = useQueryClient();
  const [name, setName] = useState(group.name);
  const [description, setDescription] = useState(group.description ?? "");
  const [picked, setPicked] = useState<UserSearchResult | null>(null);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [confirmDelete, setConfirmDelete] = useState(false);
  const changed = name.trim() !== group.name || description.trim() !== (group.description ?? "");

  async function run(write: () => Promise<GroupMutationResult>): Promise<boolean> {
    setPending(true);
    setError(null);
    const result = await write();
    setPending(false);
    if (!result.ok) {
      setError(result.message);
      return false;
    }
    await Promise.all([
      queryClient.invalidateQueries({ queryKey: memberGroupKey(group.id) }),
      queryClient.invalidateQueries({ queryKey: memberGroupsKey }),
    ]);
    return true;
  }

  async function add() {
    if (picked === null) return;
    if (await run(() => addGroupMember(group.id, picked.id))) setPicked(null);
  }

  return (
    <div className="grid gap-6">
      <header className="grid gap-1">
        <h1 className="font-heading text-2xl font-bold text-foreground">{group.name}</h1>
        <p className="text-sm text-muted-foreground">{memberCountLabel(group.memberCount)}</p>
      </header>

      <form
        className="grid max-w-xl gap-4 rounded-xl border border-border bg-surface p-5"
        onSubmit={(event) => {
          event.preventDefault();
          void run(() => reviseMemberGroup(group.id, { name: name.trim(), description: description.trim() }));
        }}
      >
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
        <div className="flex flex-wrap gap-2">
          <button className={buttonVariants({ variant: "primary" })} disabled={pending || !changed || name.trim() === ""} type="submit">
            Enregistrer
          </button>
          <button className={buttonVariants({ variant: "ghost" })} onClick={() => setConfirmDelete(true)} type="button">
            <Trash2 aria-hidden className="size-4" />
            Supprimer le groupe
          </button>
        </div>
      </form>

      {error === null ? null : (
        <p className="text-sm text-danger" role="alert">
          {error}
        </p>
      )}

      <section className="grid max-w-xl gap-3">
        <h2 className="font-heading text-lg font-semibold text-foreground">Ajouter un membre</h2>
        <UserCombobox onSelect={setPicked} selected={picked} />
        <button className={`${buttonVariants({ variant: "secondary" })} w-fit`} disabled={pending || picked === null} onClick={() => void add()} type="button">
          Ajouter au groupe
        </button>
      </section>

      <section className="grid gap-3">
        <h2 className="font-heading text-lg font-semibold text-foreground">Membres</h2>
        {group.members.length === 0 ? (
          <p className="text-sm text-muted-foreground">Personne dans ce groupe pour l&apos;instant.</p>
        ) : (
          <ul className="grid gap-1">
            {group.members.map((member) => (
              <li className="flex items-center justify-between gap-2 rounded-lg border border-border bg-surface px-3 py-2" key={member.userId}>
                <span className="text-sm text-foreground">
                  <Link className="hover:text-accent-text" href={`/admin/utilisateurs/${member.userId}`}>
                    {member.displayName}
                  </Link>
                  {member.banned ? <span className="ml-2 text-xs text-danger">banni, hors des sondages</span> : null}
                </span>
                <button
                  aria-label={`Retirer ${member.displayName}`}
                  className={buttonVariants({ variant: "ghost" })}
                  disabled={pending}
                  onClick={() => void run(() => removeGroupMember(group.id, member.userId))}
                  type="button"
                >
                  <UserMinus aria-hidden className="size-4" />
                </button>
              </li>
            ))}
          </ul>
        )}
      </section>

      <ConfirmDialog
        confirmLabel="Supprimer"
        description="Le groupe disparaît, ses membres restent. Un groupe auquel s'adresse un sondage publié ne se supprime pas."
        onConfirm={() => {
          void run(() => deleteMemberGroup(group.id)).then((ok) => {
            setConfirmDelete(false);
            if (ok) router.push("/admin/groupes");
          });
        }}
        onOpenChange={setConfirmDelete}
        open={confirmDelete}
        pending={pending}
        title="Supprimer ce groupe ?"
        tone="danger"
      />
    </div>
  );
}
