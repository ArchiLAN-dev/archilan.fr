import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { renderToStaticMarkup } from "react-dom/server";

import { server } from "../../tests/setup";
import { TEST_API_BASE_URL } from "../../tests/constants";
import {
  configureGameVote,
  fetchGameProposals,
  markGameOwned,
  proposeGame,
  voteForGame,
  withdrawGameProposal,
  withReaction,
  type GameProposals,
} from "./game-proposals-api";
import { AdminGameProposalsView } from "./admin-game-proposals";
import { AdminGamePicksEditor } from "./admin-game-vote";
import { movePick, retainedIds, type AdminGameProposal, type AdminGameProposals } from "./game-proposals-api";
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
  votes: 3,
  owners: 1,
  myVote: false,
  myOwned: false,
  tooSmall: false,
  selectedRank: null,
  steamAppId: null,
};
const proposals: GameProposals = {
  vote: { closesAt: "2027-06-14T18:00:00+00:00", open: true, proposalsOpen: true },
  limit: 5,
  registered: true,
  canPropose: true,
  registrants: 6,
  proposals: [proposal],
  myRemoved: [],
};
const noop = () => {};

function view(data: GameProposals, registerHref?: string): string {
  return renderToStaticMarkup(
    <QueryClientProvider client={new QueryClient()}>
      <GameProposalsView
      data={data}
      notice={null}
      onPropose={noop}
      onReact={noop}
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
    expect(await proposeGame("e1", 1234)).toEqual({ ok: true, message: null });
    expect(body).toEqual({ igdbId: 1234 });

    server.use(
      http.post(`${BASE}/events/e1/game-proposals`, () =>
        HttpResponse.json({ error: { code: "game_proposal_limit", message: "Tu as déjà proposé 5 jeux." } }, { status: 409 }),
      ),
    );
    expect(await proposeGame("e1", 1234)).toEqual({ ok: false, message: "Tu as déjà proposé 5 jeux." });

    server.use(
      http.post(`${BASE}/events/e1/game-proposals`, () =>
        HttpResponse.json({ data: { proposalId: "p1", created: false }, meta: { message: "Ce jeu est déjà proposé : ton vote est compté." } }),
      ),
    );
    expect(await proposeGame("e1", 1234)).toEqual({ ok: true, message: "Ce jeu est déjà proposé : ton vote est compté." });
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
    const html = view({ ...proposals, proposals: [{ ...proposal, mine: true, votes: 1, myVote: true }] });

    expect(html).toContain("Proposé par toi");
    expect(html).toContain('aria-label="Retirer ma proposition : Lockdown Protocol"');
  });

  it("asks a visitor to register, and says when the proposals are closed", () => {
    const visitor = view({ ...proposals, registered: false, canPropose: false }, "/evenements/e1/inscription");
    expect(visitor).toContain('href="/evenements/e1/inscription"');
    expect(visitor).not.toContain("Chercher un jeu");

    const closed = view({ ...proposals, vote: { ...proposals.vote, open: false }, canPropose: false, proposals: [{ ...proposal, mine: true }] });
    expect(closed).toContain("Le vote est clos");
    expect(closed).not.toContain("Retirer ma proposition");
  });

  it("tells a registrant at the limit how to propose another", () => {
    expect(view({ ...proposals, canPropose: false })).toContain("Tu as proposé 5 jeux");
  });

  it("shows the votes and owners, and the member's own choices", () => {
    const html = view({ ...proposals, proposals: [{ ...proposal, myVote: true, myOwned: true, owners: 2 }] });

    expect(html).toContain("3 <span");
    expect(html).toContain("votes</span>");
    expect(html).toContain("2 l&#x27;ont déjà");
    expect(html).toContain('aria-pressed="true"');
    expect(html).toContain("Je vote pour");
  });

  it("keeps a proposal others vote for, and offers no buttons to a visitor", () => {
    expect(view({ ...proposals, proposals: [{ ...proposal, mine: true, myVote: true }] })).not.toContain("Retirer ma proposition");
    const visitor = view({ ...proposals, registered: false, canPropose: false });
    expect(visitor).not.toContain("Voter");
    expect(visitor).not.toContain("Je l&#x27;ai déjà");
  });

  it("warns of a game too small for the registrants", () => {
    expect(view({ ...proposals, proposals: [{ ...proposal, tooSmall: true }] })).toContain("Jusqu&#x27;à 8 joueurs, 6 inscrits");
    expect(view(proposals)).not.toContain("inscrits</p>");
  });
});

/** Story 57.4: a vote or "I own it" shows before the API answers. */
describe("reactions", () => {
  it("applies a vote and an owning to the list, once", () => {
    const voted = withReaction(proposals, "p1", { voted: true });
    expect(voted.proposals[0]).toMatchObject({ myVote: true, votes: 4 });
    expect(withReaction(voted, "p1", { voted: true }).proposals[0].votes).toBe(4);
    expect(withReaction(voted, "p1", { voted: false }).proposals[0]).toMatchObject({ myVote: false, votes: 3 });
    expect(withReaction(proposals, "p1", { owned: true }).proposals[0]).toMatchObject({ myOwned: true, owners: 2, votes: 3 });
    expect(withReaction(proposals, "other", { voted: true })).toEqual(proposals);
  });

  it("sends the vote and the owning", async () => {
    const bodies: unknown[] = [];
    server.use(
      http.put(`${BASE}/events/e1/game-proposals/p1/vote`, async ({ request }) => {
        bodies.push(await request.json());
        return HttpResponse.json({ data: null });
      }),
      http.put(`${BASE}/events/e1/game-proposals/p1/owned`, async ({ request }) => {
        bodies.push(await request.json());
        return HttpResponse.json({ error: { code: "game_vote_closed", message: "Le vote sur les jeux est terminé." } }, { status: 409 });
      }),
    );

    expect(await voteForGame("e1", "p1", true)).toBeNull();
    expect(await markGameOwned("e1", "p1", true)).toBe("Le vote sur les jeux est terminé.");
    expect(bodies).toEqual([{ voted: true }, { owned: true }]);
  });
});

/** Story 57.5: the games retained by the organisers. */
describe("retained games", () => {
  const closed: GameProposals = { ...proposals, vote: { ...proposals.vote, open: false }, canPropose: false };
  const retained = { ...proposal, id: "p2", name: "Among Us", selectedRank: 1, steamAppId: 945360 };

  it("marks the retained games and links their Steam page", () => {
    const html = view({ ...closed, proposals: [retained, proposal] });

    expect(html).toContain("Au programme");
    expect(html).toContain('href="https://store.steampowered.com/app/945360"');
    expect(html).toContain("Le vote est clos. Au programme : le jeu marqué");
    expect(html.match(/Au programme<\/p>/g)).toHaveLength(1);
  });

  it("says nothing is retained yet once the vote is over", () => {
    const html = view({ ...closed, proposals: [proposal] });

    expect(html).toContain("Le vote est clos : les organisateurs choisissent");
    expect(html).not.toContain("Page Steam");
  });

  it("reads and reorders the programme", () => {
    const list = [{ ...proposal, id: "a", selectedRank: 2 }, { ...proposal, id: "b", selectedRank: null }, { ...proposal, id: "c", selectedRank: 1 }];
    expect(retainedIds(list)).toEqual(["c", "a"]);
    expect(movePick(["c", "a"], 1, -1)).toEqual(["a", "c"]);
    expect(movePick(["c", "a"], 0, -1)).toEqual(["c", "a"]);
  });

  it("shows the admin the programme and the other games to retain", () => {
    const html = renderToStaticMarkup(
      <QueryClientProvider client={new QueryClient()}>
        <AdminGamePicksEditor data={{ ...proposals, proposals: [retained, proposal] }} eventId="e1" />
      </QueryClientProvider>,
    );

    expect(html).toContain("Clore le vote maintenant");
    expect(html).toContain('aria-label="Monter Among Us"');
    expect(html).toContain('aria-label="Retenir Lockdown Protocol"');
    expect(html).toContain("3 votes · 1 l&#x27;a");
  });
});

/** Story 57.6: the moderation of the vote. */
describe("vote moderation", () => {
  it("tells the registrants the proposals are closed while they still vote", () => {
    const html = view({ ...proposals, vote: { ...proposals.vote, proposalsOpen: false }, canPropose: false });

    expect(html).toContain("Les propositions sont fermées : vote pour les jeux de la liste");
    expect(html).not.toContain("Tu as proposé 5 jeux");
    expect(html).toContain("Voter");
  });

  it("shows its author why a proposal was taken out", () => {
    const html = view({ ...proposals, myRemoved: [{ name: "Tetris", reason: "Hors sujet" }] });

    expect(html).toContain("L&#x27;orga a retiré <strong");
    expect(html).toContain("Tetris</strong> de la liste : Hors sujet");
  });

  it("shows the admins the names of the voters and owners, and the ones taken out", () => {
    const base: AdminGameProposal = {
      id: "p1",
      igdbId: 250616,
      name: "Lockdown Protocol",
      platforms: ["PC"],
      maxPlayersOnline: 2,
      maxPlayersOffline: 8,
      proposedAt: "2027-06-01T10:00:00+00:00",
      authorName: "Alice",
      selectedRank: null,
      removed: false,
      removalReason: null,
      voters: ["Alice", "Bob"],
      owners: ["Bob"],
      tooSmall: true,
    };
    const data: AdminGameProposals = {
      vote: { closesAt: "2027-06-14T18:00:00+00:00", open: true, proposalsOpen: false, proposalsClosedByAdmin: true },
      registrants: 12,
      proposals: [base, { ...base, id: "p3", name: "Among Us", selectedRank: 1 }, { ...base, id: "p2", name: "Tetris", removed: true, removalReason: "Hors sujet", voters: [], owners: [], tooSmall: false }],
    };
    const html = renderToStaticMarkup(
      <QueryClientProvider client={new QueryClient()}>
        <AdminGameProposalsView data={data} eventId="e1" />
      </QueryClientProvider>,
    );

    expect(html).toContain("Propositions (2)");
    // The larger of the two caps, as on the public list.
    expect(html).toContain("Rouvrir les propositions");
    expect(html).toContain("2 votes</span> : Alice, Bob");
    expect(html).toContain("1 l&#x27;a déjà</span> : Bob");
    expect(html).toContain("Jusqu&#x27;à 8 joueurs, 12 inscrits");
    expect(html).toContain("Tetris</span> (Alice) : Hors sujet");
    // A game of the programme is moderated through the game picks.
    expect(html).toContain("Au programme : retirez-le des jeux retenus");
    expect(html.match(/>Retirer</g)).toHaveLength(1);
  });
});
