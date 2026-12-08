/**
 * @jest-environment ./src/tests/jsdom-environment.mjs
 */
import { act } from "react";
import { createRoot, type Root } from "react-dom/client";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";

import { apiFetch } from "@/lib/apiFetch";
import type { MySurvey } from "@/features/surveys/surveys-api";
import { EligiblePanel } from "./registration-eligibility-gate";
import { submitRegistration } from "./events-api";

const push = jest.fn();
jest.mock("next/navigation", () => ({ useRouter: () => ({ push, replace: jest.fn() }) }));
jest.mock("../../lib/apiFetch", () => ({ apiFetch: jest.fn() }));
let surveys: MySurvey[] | undefined = [];
jest.mock("../surveys/registration-questions", () => ({ useRegistrationSurveys: () => surveys }));
// The games of the evening read their own data: a marker is enough to see where they show.
jest.mock("../game-proposals/game-proposals-section", () => ({
  GameProposalsSection: ({ eventId }: { eventId: string }) => <p>{`Jeux proposés de ${eventId}`}</p>,
}));

const fetchMock = jest.mocked(apiFetch);
const json = (status: number, body: unknown) => new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });

(globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;

let container: HTMLDivElement;
let root: Root;

function render(withGames: boolean) {
  act(() => {
    root.render(
      <QueryClientProvider client={new QueryClient()}>
        <EligiblePanel eventSlug="e1" withGames={withGames} />
      </QueryClientProvider>,
    );
  });
}

async function clickRegister() {
  const button = container.querySelector("button");
  if (button === null) throw new Error("no button");
  await act(async () => {
    button.click();
  });
}

beforeEach(() => {
  surveys = [];
  push.mockReset();
  fetchMock.mockReset();
  container = document.createElement("div");
  document.body.appendChild(container);
  root = createRoot(container);
});

afterEach(() => {
  act(() => root.unmount());
  container.remove();
});

describe("story 57.7: one-click registration without Archipelago selection", () => {
  it("reserves and confirms in one click, then offers the games of the evening", async () => {
    fetchMock
      .mockResolvedValueOnce(json(201, { data: { outcome: "reserved", registrationId: "r1" } }))
      .mockResolvedValueOnce(json(200, { data: { eventTitle: "ArchiGAME #2" } }));
    render(false);
    expect(container.textContent).toContain("Un clic suffit");

    await clickRegister();

    expect(fetchMock.mock.calls.map(([url]) => String(url))).toEqual([expect.stringContaining("/events/e1/registrations"), expect.stringContaining("/registrations/r1/submit")]);
    expect(container.textContent).toContain("Inscription confirmée !");
    expect(container.textContent).toContain("ArchiGAME #2");
    expect(container.textContent).toContain("Jeux proposés de e1");
    expect(push).not.toHaveBeenCalled();
  });

  it("leads to the organisers' questions first", async () => {
    surveys = [{ id: "s1" } as MySurvey];
    fetchMock.mockResolvedValueOnce(json(201, { data: { outcome: "reserved", registrationId: "r1" } }));
    render(false);

    await clickRegister();

    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(push).toHaveBeenCalledWith("/evenements/e1/inscription/r1/questions");
  });

  it("goes to the questions when a required one still waits", async () => {
    fetchMock
      .mockResolvedValueOnce(json(201, { data: { outcome: "reserved", registrationId: "r1" } }))
      .mockResolvedValueOnce(json(422, { error: { code: "registration_survey_incomplete", message: "Réponds d'abord" } }));
    render(false);

    await clickRegister();

    expect(push).toHaveBeenCalledWith("/evenements/e1/inscription/r1/questions");
  });

  it("keeps the seat and says why when the confirmation fails", async () => {
    fetchMock
      .mockResolvedValueOnce(json(201, { data: { outcome: "reserved", registrationId: "r1" } }))
      .mockResolvedValueOnce(json(422, { error: { code: "registration_closed", message: "Les inscriptions sont closes." } }));
    render(false);

    await clickRegister();

    expect(container.textContent).toContain("Place réservée");
    expect(container.textContent).toContain("Les inscriptions sont closes.");
  });

  it("leaves the Archipelago registration as it was", async () => {
    fetchMock.mockResolvedValueOnce(json(201, { data: { outcome: "reserved", registrationId: "r1" } }));
    render(true);
    expect(container.textContent).toContain("Commencer l’inscription");

    await clickRegister();

    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(container.textContent).toContain("Place réservée");
    expect(container.textContent).toContain("Choisir mes jeux");
  });
});

describe("submitRegistration", () => {
  it("reads the confirmation, the questions and the failures", async () => {
    fetchMock.mockResolvedValueOnce(json(200, { data: { eventTitle: "Soirée" } }));
    await expect(submitRegistration("r1")).resolves.toEqual({ kind: "confirmed", eventTitle: "Soirée" });

    fetchMock.mockResolvedValueOnce(json(422, { error: { code: "registration_survey_incomplete", message: "Questions" } }));
    await expect(submitRegistration("r1")).resolves.toEqual({ kind: "questions", message: "Questions" });

    fetchMock.mockRejectedValueOnce(new Error("down"));
    await expect(submitRegistration("r1")).resolves.toEqual({ kind: "error", message: "Impossible de contacter l'API." });
  });
});
