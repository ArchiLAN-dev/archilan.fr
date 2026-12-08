import { http, HttpResponse } from "msw";
import { server } from "../../tests/setup";
import { TEST_API_BASE_URL } from "../../tests/constants";
import { fetchIgdbSearch, isIgdbGameCard, playersLabel } from "./game-proposals-api";

const BASE = TEST_API_BASE_URL;
const lockdown = {
  igdbId: 250616,
  name: "Lockdown Protocol",
  slug: "lockdown-protocol",
  coverUrl: null,
  platforms: ["PC (Microsoft Windows)"],
  maxPlayersOnline: 8,
  maxPlayersOffline: null,
};

/** Story 57.2: a member searches any game on IGDB. */
describe("IGDB search for members", () => {
  it("reads the games with their player counts", async () => {
    server.use(http.get(`${BASE}/igdb/search`, () => HttpResponse.json({ data: [lockdown], meta: {} })));

    expect(await fetchIgdbSearch("lockdown")).toEqual({ kind: "found", games: [lockdown] });
  });

  it("asks nothing for a query too short", async () => {
    expect(await fetchIgdbSearch(" a ")).toEqual({ kind: "too_short" });
  });

  it("tells a spent allowance from a failure", async () => {
    server.use(
      http.get(`${BASE}/igdb/search`, () =>
        HttpResponse.json({ error: { code: "igdb_search_limited", message: "Attends une minute." } }, { status: 429 }),
      ),
    );
    expect(await fetchIgdbSearch("lockdown")).toEqual({ kind: "limited", message: "Attends une minute." });

    server.use(http.get(`${BASE}/igdb/search`, () => HttpResponse.json({ error: { code: "igdb_unavailable" } }, { status: 502 })));
    expect((await fetchIgdbSearch("lockdown")).kind).toBe("error");
  });

  it("refuses a card without its player counts", () => {
    expect(isIgdbGameCard(lockdown)).toBe(true);
    expect(isIgdbGameCard({ ...lockdown, maxPlayersOnline: undefined })).toBe(false);
    expect(isIgdbGameCard({ ...lockdown, platforms: [6] })).toBe(false);
  });

  it("says how many can play, or that nobody knows", () => {
    expect(playersLabel({ maxPlayersOnline: 8, maxPlayersOffline: null })).toBe("Jusqu'à 8 joueurs en ligne");
    expect(playersLabel({ maxPlayersOnline: 2, maxPlayersOffline: 4 })).toBe("Jusqu'à 4 joueurs en local");
    expect(playersLabel({ maxPlayersOnline: 1, maxPlayersOffline: null })).toBe("Un seul joueur");
    expect(playersLabel({ maxPlayersOnline: null, maxPlayersOffline: null })).toBe("Nombre de joueurs inconnu");
  });
});
