import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { renderToStaticMarkup } from "react-dom/server";

import { server } from "../../tests/setup";
import { TEST_API_BASE_URL } from "../../tests/constants";
import { configureGameVote, fetchGameProposals, proposeGame, withdrawGameProposal, type GameProposals } from "./game-proposals-api";
import { GameProposalsView } from "./game-proposals-section";

const BASE = TEST_API_BASE_URL;
const proposal = {
  id: "p1",
  igdbId: 250616,
  name: "Lockdown Protocol",
  slug: "lockdown-protocol",
  coverUrl: null,
  platforms: ["PC (Microsoft Windows)"],
  maxPlayersOnline: 8,
  maxPlayersOffline: null,
  proposedAt: "2027-06-01T10:00:00+00:00",
  authorName: "Alice",
  mine: false,
};
const proposals: GameProposals = {
  vote: { closesAt: "2027-06-14T18:00:00+00:00", open: true },
  limit: 5,
  registered: true,
  canPropose: true,
  proposals: [proposal],
};
const noop = () => {};

function view(data: GameProposals, registerHref?: string): string {
  return renderToStaticMarkup(
    <QueryClientProvider client={new QueryClient()}>
      <GameProposalsView
      data={data}
      message={null}
      onPropose={noop}
      onWithdraw={noop}
      pendingIgdbId={null}
      pendingProposalId={null}
      registerHref={registerHref}
      />
    </QueryClientProvider>,
  );
}

/** Story 57.3: the registrants of an evening propose games. */
describe("game proposals API", () => {
  it("reads the proposals, and 'none' for an event without a vote", async () => {
    server.use(http.get(`${BASE}/events/e1/game-proposals`, () => HttpResponse.json({ data: proposals, meta: {} })));
    expect(await fetchGameProposals("e1")).toEqual({ kind: "ready", data: proposals });

    server.use(http.get(`${BASE}/events/e1/game-proposals`, () => HttpResponse.json({ error: { code: "game_vote_not_found" } }, { status: 404 })));
    expect(await fetchGameProposals("e1")).toEqual({ kind: "none" });
  });

  it("refuses a malformed payload", async () => {
    server.use(http.get(`${BASE}/events/e1/game-proposals`, () => HttpResponse.json({ data: { ...proposals, proposals: [{ id: "p1" }] } })));
    expect((await fetchGameProposals("e1")).kind).toBe("error");
  });

  it("proposes by IGDB id and returns the API's message on a refusal", async () => {
    let body: unknown = null;
    server.use(
      http.post(`${BASE}/events/e1/game-proposals`, async ({ request }) => {
        body = await request.json();
        return HttpResponse.json({ data: { proposalId: "p2", created: true } }, { status: 201 });
      }),
    );
    expect(await proposeGame("e1", 1234)).toBeNull();
    expect(body).toEqual({ igdbId: 1234 });

    server.use(
      http.post(`${BASE}/events/e1/game-proposals`, () =>
        HttpResponse.json({ error: { code: "game_proposal_limit", message: "Tu as déjà proposé 5 jeux." } }, { status: 409 }),
      ),
    );
    expect(await proposeGame("e1", 1234)).toBe("Tu as déjà proposé 5 jeux.");
  });

  it("withdraws a proposal and configures the vote", async () => {
    let voteBody: unknown = null;
    server.use(
      http.delete(`${BASE}/events/e1/game-proposals/p1`, () => HttpResponse.json({ data: null })),
      http.put(`${BASE}/admin/events/e1/game-vote`, async ({ request }) => {
        voteBody = await request.json();
        return HttpResponse.json({ data: null });
      }),
    );
    expect(await withdrawGameProposal("e1", "p1")).toBeNull();
    expect(await configureGameVote("e1", true, null)).toBeNull();
    expect(voteBody).toEqual({ enabled: true, closesAt: null });
  });
});

describe("game proposals section", () => {
  it("lists the proposals with their author and offers the search to a registrant", () => {
    const html = view(proposals);

    expect(html).toContain("Jeux proposés");
    expect(html).toContain("Lockdown Protocol");
    expect(html).toContain("Proposé par Alice");
    expect(html).toContain("0/5 propositions");
    expect(html).toContain("Chercher un jeu");
    expect(html).not.toContain("Retirer ma proposition");
  });

  it("lets the author withdraw their own proposal while the vote is open", () => {
    const html = view({ ...proposals, proposals: [{ ...proposal, mine: true }] });

    expect(html).toContain("Proposé par toi");
    expect(html).toContain('aria-label="Retirer ma proposition : Lockdown Protocol"');
  });

  it("asks a visitor to register, and says when the proposals are closed", () => {
    const visitor = view({ ...proposals, registered: false, canPropose: false }, "/evenements/e1/inscription");
    expect(visitor).toContain('href="/evenements/e1/inscription"');
    expect(visitor).not.toContain("Chercher un jeu");

    const closed = view({ ...proposals, vote: { ...proposals.vote, open: false }, canPropose: false, proposals: [{ ...proposal, mine: true }] });
    expect(closed).toContain("Les propositions sont closes");
    expect(closed).not.toContain("Retirer ma proposition");
  });

  it("tells a registrant at the limit how to propose another", () => {
    expect(view({ ...proposals, canPropose: false })).toContain("Tu as proposé 5 jeux");
  });
});
