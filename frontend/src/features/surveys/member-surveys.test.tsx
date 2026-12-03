import { renderToStaticMarkup } from "react-dom/server";
import { http, HttpResponse } from "msw";

import { server } from "../../tests/setup";
import { TEST_API_BASE_URL } from "../../tests/constants";
import { HomeSurveyNotice } from "./home-survey-banner";
import { MemberSurveysList } from "./member-surveys-panel";
import { fetchMemberSurveys, isSurveyForm, surveyAnswerPath, surveysToAnswer, type MemberSurvey } from "./surveys-api";

const BASE = TEST_API_BASE_URL;

const community: MemberSurvey = {
  id: "c1",
  title: "Quel jeu pour la prochaine hebdo ?",
  eventId: null,
  eventTitle: null,
  anonymous: false,
  closesAt: "2026-12-20T17:00:00+00:00",
  closed: false,
  answered: false,
};
const ofEvent: MemberSurvey = { ...community, id: "e1", title: "Viens-tu ?", eventId: "archilan-5", eventTitle: "ArchiLAN 5", closesAt: "2026-12-24T17:00:00+00:00" };
const answered: MemberSurvey = { ...community, id: "a1", title: "Ton avis sur la LAN", answered: true };
const anonymousAnswered: MemberSurvey = { ...answered, id: "a2", title: "Anonyme", anonymous: true };
const closed: MemberSurvey = { ...answered, id: "a3", title: "Fermé", closed: true };

describe("story 51.8 - the surveys asked of a member", () => {
  it("answers a community survey on its own page and an event survey under its event", () => {
    expect(surveyAnswerPath(community)).toBe("/sondages/c1");
    expect(surveyAnswerPath(ofEvent)).toBe("/evenements/archilan-5/sondages/e1");
  });

  it("keeps only the open surveys not answered yet", () => {
    expect(surveysToAnswer([community, answered, closed, ofEvent]).map((s) => s.id)).toEqual(["c1", "e1"]);
  });

  it("lists the surveys to answer, then those answered, with what can still be done", () => {
    const html = renderToStaticMarkup(<MemberSurveysList surveys={[community, ofEvent, answered, anonymousAnswered, closed]} />);

    expect(html).toContain("À répondre");
    expect(html).toContain("Déjà répondu");
    expect(html).toContain('href="/sondages/c1"');
    expect(html).toContain('href="/evenements/archilan-5/sondages/e1"');
    expect(html).toContain("ArchiLAN 5");
    expect(html).toContain("Communauté ArchiLAN");
    // A nominative answer is changed; an anonymous one and a closed survey are only listed.
    expect(html).toContain('href="/sondages/a1"');
    expect(html).toContain("Modifier");
    expect(html).not.toContain('href="/sondages/a2"');
    expect(html).not.toContain('href="/sondages/a3"');
    expect(html).toContain("Fermé");
  });

  it("says when nothing waits", () => {
    const html = renderToStaticMarkup(<MemberSurveysList surveys={[]} />);
    expect(html).toContain("Aucun sondage ne t&#x27;attend");
    expect(html).not.toContain("Déjà répondu");
  });

  it("shows on the home page the survey closing soonest, and how many others wait", () => {
    const html = renderToStaticMarkup(<HomeSurveyNotice surveys={[community, ofEvent, answered]} />);
    expect(html).toContain("Quel jeu pour la prochaine hebdo ?");
    expect(html).toContain('href="/sondages/c1"');
    expect(html).toContain("et 1 autre");
    expect(html).toContain('href="/compte/sondages"');

    expect(renderToStaticMarkup(<HomeSurveyNotice surveys={[community]} />)).not.toContain("/compte/sondages");
  });

  it("shows nothing on the home page once every survey is answered", () => {
    expect(renderToStaticMarkup(<HomeSurveyNotice surveys={[answered, closed]} />)).toBe("");
  });

  it("reads the member's surveys, and null for a visitor", async () => {
    server.use(http.get(`${BASE}/me/surveys`, () => HttpResponse.json({ data: [community, { id: "broken" }], meta: {} })));
    await expect(fetchMemberSurveys()).resolves.toEqual([community]);

    server.use(http.get(`${BASE}/me/surveys`, () => HttpResponse.json({ error: { code: "unauthorized" } }, { status: 401 })));
    await expect(fetchMemberSurveys()).resolves.toBeNull();
  });

  it("reads the form of a community survey, which has no event", () => {
    const form = { id: "c1", eventId: null, title: "T", intro: "", anonymous: false, closesAt: community.closesAt, answered: false, questions: [], myAnswers: [] };
    expect(isSurveyForm(form)).toBe(true);
  });
});
