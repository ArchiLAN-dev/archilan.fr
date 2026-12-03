import { apiErrorMessage } from "@/lib/api-error";
import { apiFetch } from "@/lib/apiFetch";
import { env } from "@/lib/env";
import { hasBooleanProp, hasNullableStringProp, hasNumberProp, hasStringProp } from "@/lib/type-guards";

/** Story 51.9: the admin groups of members, the audience of a community survey. Admins only. */
export type MemberGroupSummary = {
  id: string;
  name: string;
  description: string | null;
  /** Every account in the group; a banned one counts here, not in a survey's audience. */
  memberCount: number;
  createdAt: string;
  updatedAt: string;
};

export type MemberGroupMember = { userId: string; displayName: string; slug: string | null; banned: boolean; addedAt: string };

export type MemberGroup = MemberGroupSummary & { members: MemberGroupMember[] };

export type GroupMutationResult = { ok: true; id: string | null } | { ok: false; message: string };

export const GROUP_NAME_MAX = 60;
export const GROUP_DESCRIPTION_MAX = 500;

export const memberGroupsKey = ["admin-member-groups"] as const;

export function memberGroupKey(groupId: string) {
  return ["admin-member-group", groupId] as const;
}

function isObject(v: unknown): v is Record<string, unknown> {
  return typeof v === "object" && v !== null;
}

export function isMemberGroupSummary(v: unknown): v is MemberGroupSummary {
  return (
    isObject(v) &&
    hasStringProp(v, "id") &&
    hasStringProp(v, "name") &&
    hasNullableStringProp(v, "description") &&
    hasNumberProp(v, "memberCount") &&
    hasStringProp(v, "createdAt") &&
    hasStringProp(v, "updatedAt")
  );
}

function isMember(v: unknown): v is MemberGroupMember {
  return (
    isObject(v) &&
    hasStringProp(v, "userId") &&
    hasStringProp(v, "displayName") &&
    hasNullableStringProp(v, "slug") &&
    hasBooleanProp(v, "banned") &&
    hasStringProp(v, "addedAt")
  );
}

export function isMemberGroup(v: unknown): v is MemberGroup {
  return isMemberGroupSummary(v) && "members" in v && Array.isArray(v.members) && v.members.every(isMember);
}

function dataOf(payload: unknown): unknown {
  return isObject(payload) && "data" in payload ? payload.data : undefined;
}

export async function fetchMemberGroups(): Promise<MemberGroupSummary[] | null> {
  try {
    const res = await apiFetch(`${env.apiBaseUrl}/admin/member-groups`);
    if (!res.ok) return null;
    const data = dataOf(await res.json());
    return Array.isArray(data) ? data.filter(isMemberGroupSummary) : null;
  } catch {
    return null;
  }
}

export async function fetchMemberGroup(groupId: string): Promise<MemberGroup | null> {
  try {
    const res = await apiFetch(`${env.apiBaseUrl}/admin/member-groups/${groupId}`);
    if (!res.ok) return null;
    const data = dataOf(await res.json());
    return isMemberGroup(data) ? data : null;
  } catch {
    return null;
  }
}

/** A write: the id the API created (201), null for a 204, or the API's message. */
async function mutate(method: string, path: string, body?: unknown): Promise<GroupMutationResult> {
  try {
    const res = await apiFetch(`${env.apiBaseUrl}${path}`, {
      method,
      ...(body === undefined ? {} : { headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) }),
    });
    if (res.status === 204) return { ok: true, id: null };
    const payload: unknown = await res.json().catch(() => null);
    if (res.ok) {
      const data = dataOf(payload);
      return { ok: true, id: isObject(data) && hasStringProp(data, "id") ? data.id : null };
    }
    return { ok: false, message: apiErrorMessage(payload) ?? "L'enregistrement a échoué." };
  } catch {
    return { ok: false, message: "Impossible de contacter l'API." };
  }
}

export function createMemberGroup(fields: { name: string; description?: string }): Promise<GroupMutationResult> {
  return mutate("POST", "/admin/member-groups", fields);
}

/** An empty description removes it. */
export function reviseMemberGroup(groupId: string, fields: { name?: string; description?: string }): Promise<GroupMutationResult> {
  return mutate("PATCH", `/admin/member-groups/${groupId}`, fields);
}

export function deleteMemberGroup(groupId: string): Promise<GroupMutationResult> {
  return mutate("DELETE", `/admin/member-groups/${groupId}`);
}

export function addGroupMember(groupId: string, userId: string): Promise<GroupMutationResult> {
  return mutate("PUT", `/admin/member-groups/${groupId}/members/${userId}`);
}

export function removeGroupMember(groupId: string, userId: string): Promise<GroupMutationResult> {
  return mutate("DELETE", `/admin/member-groups/${groupId}/members/${userId}`);
}
