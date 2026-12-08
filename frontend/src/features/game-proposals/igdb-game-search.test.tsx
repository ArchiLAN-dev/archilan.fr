import { renderToStaticMarkup } from "react-dom/server";

import { IgdbSearchResults } from "./igdb-game-search";

const game = {
  igdbId: 250616,
  name: "Lockdown Protocol",
  slug: "lockdown-protocol",
  coverUrl: null,
  platforms: ["PC (Microsoft Windows)", "PlayStation 5"],
  maxPlayersOnline: 8,
  maxPlayersOffline: null,
};
const noop = () => {};

/** Story 57.2: the results of an IGDB search, ready for story 57.3 to propose one. */
describe("IGDB search results", () => {
  it("shows each game with its players, its platforms and the action", () => {
    const html = renderToStaticMarkup(
      <IgdbSearchResults actionLabel="Proposer" loading={false} onPick={noop} pendingIgdbId={null} result={{ kind: "found", games: [game] }} />,
    );

    expect(html).toContain("Lockdown Protocol");
    expect(html).toContain("Jusqu&#x27;à 8 joueurs en ligne");
    expect(html).toContain("PC (Microsoft Windows) · PlayStation 5");
    expect(html).toContain('aria-label="Proposer : Lockdown Protocol"');
  });

  it("says when nothing matched, and shows nothing before the member typed enough", () => {
    expect(
      renderToStaticMarkup(<IgdbSearchResults actionLabel="Proposer" loading={false} onPick={noop} pendingIgdbId={null} result={{ kind: "found", games: [] }} />),
    ).toContain("Aucun jeu trouvé.");
    expect(renderToStaticMarkup(<IgdbSearchResults actionLabel="Proposer" loading={false} onPick={noop} pendingIgdbId={null} result={null} />)).toBe("");
  });

  it("shows the API's message when the search is limited", () => {
    const html = renderToStaticMarkup(
      <IgdbSearchResults actionLabel="Proposer" loading={false} onPick={noop} pendingIgdbId={null} result={{ kind: "limited", message: "Attends une minute." }} />,
    );

    expect(html).toContain("Attends une minute.");
  });
});
