import { renderToStaticMarkup } from "react-dom/server";

import AdminEventLayout from "../../../app/(admin)/admin/evenements/[eventId]/layout";

jest.mock("./admin-event-nav", () => ({ AdminEventNav: () => <nav>barre</nav> }));

/** Story 57.7: every page of an event gets the same margin from the layout, and brings none of its own. */
describe("admin event layout", () => {
  it("gives the page its margin, once", async () => {
    const html = renderToStaticMarkup(await AdminEventLayout({ children: <p>page</p>, params: Promise.resolve({ eventId: "e1" }) }));

    expect(html).toContain('<div class="min-w-0 px-4 pb-10 pt-6 md:px-6"><p>page</p></div>');
  });
});
