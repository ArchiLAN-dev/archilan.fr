import { http, HttpResponse } from "msw";
import { renderToStaticMarkup } from "react-dom/server";

import { SlotCard } from "@/components/session/PlayerProgressGrid";
import type { PlayersSlot } from "@/features/overlay/overlay-api";

import { server } from "../../tests/setup";
import { TEST_API_BASE_URL } from "../../tests/constants";
import { CheckListPanel } from "./check-panels";
import { CheckRow } from "./check-row";
import { fetchSetAsideChecks, fetchSetAsideCounts, setCheckAside } from "./set-aside-api";
import type { CheckEntry } from "./types";
import { withCheckAside, withoutCheck } from "./use-set-aside-checks";

const BASE = TEST_API_BASE_URL;
const noop = () => Promise.resolve();

const checks: CheckEntry[] = [
  { id: 1, name: "Chest" },
  { id: 2, name: "Shop Item 1" },
  { id: 3, name: "Shop Item 2" },
];

describe("checks set aside (story 9.62)", () => {
  test("a row offers the button only to a player of the slot", () => {
    const withButton = renderToStaticMarkup(<CheckRow check={checks[0]} currentSlot={2} onToggleSetAside={noop} variant="reachable" />);
    expect(withButton).toContain("Mettre « Chest » de côté");

    const readOnly = renderToStaticMarkup(<CheckRow check={checks[0]} currentSlot={2} variant="reachable" />);
    expect(readOnly).not.toContain("de côté");
  });

  test("a row set aside is struck through, can be taken back and offers no hint", () => {
    const html = renderToStaticMarkup(
      <CheckRow check={checks[1]} currentSlot={2} onHintRequest={noop} onToggleSetAside={noop} setAside variant="reachable" />,
    );

    expect(html).toContain("line-through");
    expect(html).toContain("Reprendre « Shop Item 1 »");
    expect(html).not.toContain("Demander un indice");
  });

  test("the panel moves the checks set aside to a folded section and counts the rest", () => {
    const html = renderToStaticMarkup(
      <CheckListPanel
        checks={checks}
        currentSlot={2}
        emptyMessage="Rien"
        setAsideIds={new Set([2, 3])}
        title="Checks faisables maintenant"
        variant="reachable"
      />,
    );

    expect(html).toContain("(1)");
    expect(html).toContain("<details");
    expect(html).toContain("Mis de côté (2)");
    expect(html.indexOf("Chest")).toBeLessThan(html.indexOf("<details"));
    expect(html.indexOf("Shop Item 1")).toBeGreaterThan(html.indexOf("<details"));
  });

  test("a panel whose checks are all set aside says so and keeps them in the section", () => {
    const html = renderToStaticMarkup(
      <CheckListPanel checks={checks} currentSlot={2} emptyMessage="Aucun check faisable." setAsideIds={new Set([1, 2, 3])} title="T" variant="reachable" />,
    );

    expect(html).toContain("Aucun check faisable.");
    expect(html).toContain("Mis de côté (3)");
  });

  test("without any set aside, the panel has no section", () => {
    const html = renderToStaticMarkup(<CheckListPanel checks={checks} currentSlot={2} emptyMessage="Rien" title="T" variant="reachable" />);

    expect(html).toContain("(3)");
    expect(html).not.toContain("<details");
  });
});

describe("the optimistic list (story 9.62 review)", () => {
  const cave = { locationId: 1, locationName: "Cave", origin: "player" as const };
  const pit = { locationId: 2, locationName: "Pit", origin: "excluded" as const };

  test("undoing a refused set-aside removes only that check", () => {
    // Cave set aside, then Pit (accepted) meanwhile, then Cave refused: Pit stays.
    expect(withoutCheck([cave, pit], 1)).toEqual([pit]);
  });

  test("undoing a refused resume puts the check back once, with its origin", () => {
    expect(withCheckAside([cave], pit)).toEqual([cave, pit]);
    expect(withCheckAside([cave, pit], pit)).toEqual([cave, pit]);
  });
});

describe("the progress grid's counter (story 9.62)", () => {
  const blocked: PlayersSlot = {
    slot_name: "Alice",
    checks_done: 3,
    checks_total: 10,
    items_received: 2,
    client_status: 20,
    goal_reached_at: null,
    reachable_now: 0,
  };

  test("a slot with checks set aside says how many, beside the reachable count", () => {
    const html = renderToStaticMarkup(<SlotCard setAsideCount={4} slot={{ ...blocked, reachable_now: 4 }} />);

    expect(html).toContain("4 mis de côté");
  });

  test("a slot without any shows no counter", () => {
    expect(renderToStaticMarkup(<SlotCard slot={{ ...blocked, reachable_now: 4 }} />)).not.toContain("mis de côté");
  });

  test("setting checks aside never changes the BK badge", () => {
    expect(renderToStaticMarkup(<SlotCard setAsideCount={4} slot={blocked} />)).toContain(">BK<");
    expect(renderToStaticMarkup(<SlotCard setAsideCount={4} slot={{ ...blocked, reachable_now: 4 }} />)).not.toContain(">BK<");
  });
});

describe("excluded at generation (story 9.63)", () => {
  test("a check the site set aside says why, and can be taken back like any other", () => {
    const html = renderToStaticMarkup(
      <CheckListPanel
        checks={checks}
        currentSlot={2}
        emptyMessage="Rien"
        excludedIds={new Set([2])}
        onToggleSetAside={noop}
        setAsideIds={new Set([2, 3])}
        title="Faisables"
        variant="reachable"
      />,
    );

    expect(html.match(/exclu à la génération/g)).toHaveLength(1);
    expect(html).toContain("Reprendre « Shop Item 1 »");
  });

  test("the mention only shows in the set-aside section", () => {
    const html = renderToStaticMarkup(<CheckRow check={checks[0]} currentSlot={2} excludedAtGeneration variant="reachable" />);

    expect(html).not.toContain("exclu à la génération");
  });
});

describe("set-aside API", () => {
  test("the list is read, and a malformed answer is an empty list", async () => {
    server.use(http.get(`${BASE}/sessions/s1/slots/2/set-aside-checks`, () => HttpResponse.json({ checks: [{ locationId: 5, locationName: "Chest" }] })));
    // An API older than story 9.63 sends no origin: the row is a player's.
    expect(await fetchSetAsideChecks("s1", 2)).toEqual([{ locationId: 5, locationName: "Chest", origin: "player" }]);

    server.use(http.get(`${BASE}/sessions/s1/slots/2/set-aside-checks`, () => HttpResponse.json({
      checks: [{ locationId: 6, locationName: "Pit", origin: "excluded" }, { locationId: 7, locationName: "Cave", origin: "other" }],
    })));
    expect(await fetchSetAsideChecks("s1", 2)).toEqual([
      { locationId: 6, locationName: "Pit", origin: "excluded" },
      { locationId: 7, locationName: "Cave", origin: "player" },
    ]);

    server.use(http.get(`${BASE}/sessions/s1/slots/2/set-aside-checks`, () => HttpResponse.json({ checks: [{ locationId: "5" }] })));
    expect(await fetchSetAsideChecks("s1", 2)).toEqual([]);
  });

  test("a refused write answers false, for the caller to roll back", async () => {
    server.use(http.put(`${BASE}/sessions/s1/slots/2/set-aside-checks/5`, () => new HttpResponse(null, { status: 403 })));

    expect(await setCheckAside("s1", 2, { id: 5, name: "Chest" })).toBe(false);
  });

  test("the counts keep positive numbers only", async () => {
    server.use(http.get(`${BASE}/sessions/s1/set-aside-check-counts`, () => HttpResponse.json({ counts: { "2": 3, "3": 0, "4": "x" } })));

    expect(await fetchSetAsideCounts("s1")).toEqual({ "2": 3 });
  });
});
