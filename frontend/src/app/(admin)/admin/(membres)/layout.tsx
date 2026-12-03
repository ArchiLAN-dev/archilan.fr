import type { ReactNode } from "react";

import { AdminSectionTabs } from "@/features/admin/admin-section-tabs";

/** Story 51.9: the accounts and the admin groups of members, one menu entry, its pages behind tabs. */
export default function AdminMembersLayout({ children }: { children: ReactNode }) {
  return (
    <>
      <AdminSectionTabs section="users" />
      {children}
    </>
  );
}
