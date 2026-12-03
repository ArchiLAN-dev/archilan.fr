import type { Metadata } from "next";

import { AdminMemberGroupPage } from "@/features/member-groups/admin-member-group-page";

export const metadata: Metadata = {
  title: "Groupe de membres",
};

type Props = {
  params: Promise<{ groupId: string }>;
};

/** Story 51.9: one admin group and its members. */
export default function AdminGroupePage({ params }: Props) {
  return <AdminMemberGroupPage params={params} />;
}
