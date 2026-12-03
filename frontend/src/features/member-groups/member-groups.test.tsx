import { renderToStaticMarkup } from "react-dom/server";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";

import { server } from "../../tests/setup";
import { TEST_API_BASE_URL } from "../../tests/constants";
import { SurveyAudienceFields } from "../surveys/admin-survey-audience";
import { isAdminSurvey, type AdminSurvey } from "../surveys/admin-surveys-api";
import { MemberGroupEditor } from "./admin-member-group-page";
import { MemberGroupList, memberCountLabel } from "./admin-member-groups";
import {
  addGroupMember,
  deleteMemberGroup,
  fetchMemberGroup,
  fetchMemberGroups,
  isMemberGroup,
  isMemberGroupSummary,
  memberGroupsKey,
  type MemberGroup,
  type MemberGroupSummary,
} from "./member-groups-api";

jest.mock("next/navigation", () => ({ useRouter: () => ({ push: jest.fn(), replace: jest.fn() }) }));

const BASE = TEST_API_BASE_URL;

const summary: MemberGroupSummary = {
  id: "g1",
  name: "Staff ArchiLAN 4",
  description: "Les orgas de l'event",
  memberCount: 2,
  createdAt: "2026-12-03T10:00:00+00:00",
  updatedAt: "2026-12-03T10:00:00+00:00",
};

const group: MemberGroup = {
  ...summary,
  members: [
    { userId: "u1", displayName: "Alice", slug: "alice", banned: false, addedAt: "2026-12-03T10:00:00+00:00" },
    { userId: "u2", displayName: "Banni", slug: null, banned: true, addedAt: "2026-12-03T10:05:00+00:00" },
  ],
};

function render(node: React.ReactNode, client = new QueryClient()): string {
  return renderToStaticMarkup(<QueryClientProvider client={client}>{node}</QueryClientProvider>);
}

describe("admin groups of members (story 51.9)", () => {
  it("validates the API payloads", () => {
    expect(isMemberGroupSummary(summary)).toBe(true);
    expect(isMemberGroupSummary({ ...summary, memberCount: "2" })).toBe(false);
    expect(isMemberGroup(group)).toBe(true);
    expect(isMemberGroup({ ...group, members: [{ userId: "u1" }] })).toBe(false);
  });

  it("lists the groups with their size, or says there is none", () => {
    expect(render(<MemberGroupList groups={[]} />)).toContain("Aucun groupe pour l&#x27;instant.");
    const html = render(<MemberGroupList groups={[summary, { ...summary, id: "g2", name: "Solo", description: null, memberCount: 1 }]} />);
    expect(html).toContain('href="/admin/groupes/g1"');
    expect(html).toContain("2 membres");
    expect(html).toContain("1 membre<");
    expect(memberCountLabel(0)).toBe("0 membre");
  });

  it("shows a group's members, flags the banned ones and offers to remove each", () => {
    const html = render(<MemberGroupEditor group={group} />);
    expect(html).toContain("Staff ArchiLAN 4");
    expect(html).toContain('href="/admin/utilisateurs/u1"');
    expect(html).toContain("banni, hors des sondages");
    expect(html).toContain('aria-label="Retirer Alice"');
    expect(render(<MemberGroupEditor group={{ ...group, members: [], memberCount: 0 }} />)).toContain("Personne dans ce groupe");
  });

  it("reads and writes through the API", async () => {
    server.use(
      http.get(`${BASE}/admin/member-groups`, () => HttpResponse.json({ data: [summary, { id: "broken" }], meta: {} })),
      http.get(`${BASE}/admin/member-groups/g1`, () => HttpResponse.json({ data: group, meta: {} })),
      http.put(`${BASE}/admin/member-groups/g1/members/u3`, () => new HttpResponse(null, { status: 204 })),
      http.delete(`${BASE}/admin/member-groups/g1`, () =>
        HttpResponse.json({ error: { code: "member_group_in_use", message: "Un sondage publié s'adresse à ce groupe : il ne se supprime plus." } }, { status: 409 }),
      ),
    );
    await expect(fetchMemberGroups()).resolves.toEqual([summary]);
    await expect(fetchMemberGroup("g1")).resolves.toEqual(group);
    await expect(addGroupMember("g1", "u3")).resolves.toEqual({ ok: true, id: null });
    await expect(deleteMemberGroup("g1")).resolves.toEqual({ ok: false, message: "Un sondage publié s'adresse à ce groupe : il ne se supprime plus." });
  });
});

describe("a survey to a group (story 51.9)", () => {
  it("accepts a group survey from the API", () => {
    const survey: AdminSurvey = {
      id: "s1",
      eventId: null,
      title: "Ton avis",
      intro: "",
      audience: "group",
      audienceEventIds: [],
      audienceGroupId: "g1",
      audienceSize: 2,
      anonymous: false,
      sendEmail: false,
      status: "draft",
      opensAt: "2026-12-03T10:00:00+00:00",
      closesAt: "2026-12-10T10:00:00+00:00",
      publishedAt: null,
      openingNotifiedAt: null,
      lastRemindedAt: null,
      questions: [],
    };
    expect(isAdminSurvey(survey)).toBe(true);
    expect(isAdminSurvey({ ...survey, audienceGroupId: 4 })).toBe(false);
  });

  it("offers the groups with their size when the audience is a group", () => {
    const client = new QueryClient();
    client.setQueryData(memberGroupsKey, [summary]);
    const props = { community: true, eventIds: [], groupId: "g1", onAudience: jest.fn(), onEventIds: jest.fn(), onGroupId: jest.fn() };

    const html = render(<SurveyAudienceFields {...props} audience="group" />, client);
    expect(html).toContain("Un groupe de membres");
    expect(html).toContain("Staff ArchiLAN 4 (2 membres)");
    expect(html).toContain("un membre ajouté après la publication y entre");
    expect(render(<SurveyAudienceFields {...props} audience="members" />, client)).not.toContain("Choisir un groupe");

    const empty = new QueryClient();
    empty.setQueryData(memberGroupsKey, []);
    expect(render(<SurveyAudienceFields {...props} audience="group" groupId="" />, empty)).toContain('href="/admin/groupes"');
  });
});
