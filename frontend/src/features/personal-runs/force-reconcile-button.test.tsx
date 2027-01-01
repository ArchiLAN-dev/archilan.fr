/**
 * @jest-environment ./src/tests/jsdom-environment.mjs
 */
import { act } from "react";
import { createRoot, type Root } from "react-dom/client";

import { forceReconcileSession } from "./personal-runs-api";
import {
  FORCE_RECONCILE_DELAY_MS,
  FORCE_RECONCILE_STILL_STARTING,
  ForceReconcileButton,
  forceReconcileDelayLeft,
} from "./force-reconcile-button";

jest.mock("./personal-runs-api", () => ({
  forceReconcileSession: jest.fn(),
}));

const reconcile = jest.mocked(forceReconcileSession);

(globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;

/**
 * Story 33.38: the button used to show from the first second of "Démarrage en cours…", and a click there failed
 * a session the orchestrateur was about to run.
 */
describe("forceReconcileDelayLeft", () => {
  const since = "2027-01-01T10:00:00.000Z";
  const sinceMs = Date.parse(since);

  test("waits 2 minutes from the last transition", () => {
    expect(forceReconcileDelayLeft(since, sinceMs)).toBe(FORCE_RECONCILE_DELAY_MS);
    expect(forceReconcileDelayLeft(since, sinceMs + 90_000)).toBe(30_000);
  });

  test("is due once the 2 minutes are over, or without a usable date", () => {
    expect(forceReconcileDelayLeft(since, sinceMs + FORCE_RECONCILE_DELAY_MS + 1)).toBe(0);
    expect(forceReconcileDelayLeft(null, sinceMs)).toBe(0);
    expect(forceReconcileDelayLeft("pas une date", sinceMs)).toBe(0);
  });
});

describe("ForceReconcileButton", () => {
  let container: HTMLDivElement;
  let root: Root;

  beforeEach(() => {
    jest.useFakeTimers();
    jest.setSystemTime(new Date("2027-01-01T10:00:10.000Z"));
    container = document.createElement("div");
    document.body.appendChild(container);
    root = createRoot(container);
    reconcile.mockReset();
  });

  afterEach(() => {
    act(() => root.unmount());
    container.remove();
    jest.useRealTimers();
  });

  function mount(onResolved: () => Promise<void> = () => Promise.resolve()) {
    act(() => {
      root.render(<ForceReconcileButton onResolved={onResolved} sessionId="s1" since="2027-01-01T10:00:00.000Z" />);
    });
  }

  function button(): HTMLButtonElement | null {
    return container.querySelector("button");
  }

  test("stays hidden during the first 2 minutes, then shows", () => {
    mount();
    expect(button()).toBeNull();

    act(() => jest.advanceTimersByTime(100_000));
    expect(button()).toBeNull();

    act(() => jest.advanceTimersByTime(10_000));
    expect(button()?.textContent).toContain("Forcer la résolution");
  });

  test("a start still under way tells the player to wait, without refreshing", async () => {
    reconcile.mockResolvedValue({ kind: "still_starting" });
    const onResolved = jest.fn(() => Promise.resolve());
    mount(onResolved);
    act(() => jest.advanceTimersByTime(FORCE_RECONCILE_DELAY_MS));

    await act(async () => button()?.click());

    expect(reconcile).toHaveBeenCalledWith("s1");
    expect(container.textContent).toContain(FORCE_RECONCILE_STILL_STARTING);
    expect(container.textContent).toContain("arrêtée automatiquement");
    expect(onResolved).not.toHaveBeenCalled();
  });

  test("a resolved session refreshes the run", async () => {
    reconcile.mockResolvedValue({ kind: "resolved" });
    const onResolved = jest.fn(() => Promise.resolve());
    mount(onResolved);
    act(() => jest.advanceTimersByTime(FORCE_RECONCILE_DELAY_MS));

    await act(async () => button()?.click());

    expect(onResolved).toHaveBeenCalledTimes(1);
  });

  test("a refresh that fails gives the button back, with a message", async () => {
    reconcile.mockResolvedValue({ kind: "resolved" });
    mount(() => Promise.reject(new Error("network")));
    act(() => jest.advanceTimersByTime(FORCE_RECONCILE_DELAY_MS));

    await act(async () => button()?.click());

    expect(button()?.disabled).toBe(false);
    expect(container.textContent).toContain("recharge-la");
  });

  test("an error shows the server's message", async () => {
    reconcile.mockResolvedValue({ kind: "error", message: "Accès non autorisé." });
    mount();
    act(() => jest.advanceTimersByTime(FORCE_RECONCILE_DELAY_MS));

    await act(async () => button()?.click());

    expect(container.textContent).toContain("Accès non autorisé.");
  });
});
