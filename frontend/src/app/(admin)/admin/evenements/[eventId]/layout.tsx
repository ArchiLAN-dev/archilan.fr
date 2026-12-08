import { AdminEventNav } from "@/features/admin/event-hub/admin-event-nav";

type Props = { children: React.ReactNode; params: Promise<{ eventId: string }> };

/** Story 3.17: every page of an event shares the hub's sections; story 3.18 puts them in a bar across the top. */
export default async function AdminEventLayout({ children, params }: Props) {
  const { eventId } = await params;

  return (
    // Story 57.7: the pages of an event get their margin here, once; a page brings none of its own.
    <div className="min-w-0">
      <AdminEventNav eventId={eventId} />
      <div className="min-w-0 px-4 pb-10 pt-6 md:px-6">{children}</div>
    </div>
  );
}
