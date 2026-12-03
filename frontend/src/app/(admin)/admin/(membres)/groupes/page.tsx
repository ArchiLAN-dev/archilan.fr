import type { Metadata } from "next";

import { AdminMemberGroupsPage } from "@/features/member-groups/admin-member-groups";

export const metadata: Metadata = {
  title: "Groupes de membres",
};

/** Story 51.9: the admin groups of members. */
export default function AdminGroupesPage() {
  return <AdminMemberGroupsPage />;
}
