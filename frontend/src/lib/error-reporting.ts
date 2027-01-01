import type { ErrorEvent, EventHint } from "@sentry/nextjs";

/**
 * Story 33.32: the options every Sentry SDK of the front starts with (browser, Node.js server, edge). Errors only,
 * no performance tracing nor session replay, no personal data. Bugsink receives them (Sentry protocol).
 */
export interface ErrorReportingOptions {
  dsn: string;
  release?: string;
  environment: string;
  sendDefaultPii: false;
  tracesSampleRate: 0;
  ignoreErrors: (string | RegExp)[];
  denyUrls: RegExp[];
  beforeSend: (event: ErrorEvent, hint: EventHint) => ErrorEvent | null;
}

const EMAIL = /[\w.+-]+@[\w-]+\.[\w.-]+/gu;

/**
 * Noise a visitor's browser makes and we cannot fix: a dropped connection, an aborted request, a layout loop warning.
 * Anchored on purpose: a plain string matches as a substring, and "Failed to fetch" would also hide "Failed to fetch
 * dynamically imported module" - the stale chunks after a deploy, which we do want to see.
 */
const IGNORED_ERRORS: (string | RegExp)[] = [
  /^ResizeObserver loop/u,
  /^(TypeError: )?Failed to fetch$/u,
  /^(TypeError: )?NetworkError when attempting to fetch resource\.?$/u,
  /^(TypeError: )?Load failed$/u,
  /^(AbortError: )?The operation was aborted\.?$/u,
];

const EXTENSION_URLS = [/^chrome-extension:\/\//u, /^moz-extension:\/\//u, /^safari-(web-)?extension:\/\//u];

function mask(text: string): string {
  return text.replace(EMAIL, "[email]");
}

function withoutQuery(value: unknown): string | undefined {
  return typeof value === "string" ? mask(value.split("?")[0] ?? "") : undefined;
}

function scrubBreadcrumbData(data: Record<string, unknown> | undefined): Record<string, unknown> | undefined {
  if (data === undefined) return undefined;
  const kept: Record<string, unknown> = {};
  for (const key of ["url", "from", "to"] as const) {
    const value = withoutQuery(data[key]);
    if (value !== undefined) kept[key] = value;
  }
  for (const key of ["method", "status_code"] as const) {
    if (typeof data[key] === "string" || typeof data[key] === "number") kept[key] = data[key];
  }
  return Object.keys(kept).length === 0 ? undefined : kept;
}

/** Keeps a request's method and path only: headers, cookies, body and query string can carry tokens. */
export function scrubEvent(event: ErrorEvent): ErrorEvent {
  if (event.request) {
    const url = event.request.url?.split("?")[0];
    event.request = { method: event.request.method, url };
  }
  if (event.message) event.message = mask(event.message);
  for (const exception of event.exception?.values ?? []) {
    if (exception.value) exception.value = mask(exception.value);
  }
  // A fetch, an XHR or a navigation keeps its URL in `data` (a reset or confirmation token in the query string), a
  // console breadcrumb its arguments: only the path and the status stay.
  for (const breadcrumb of event.breadcrumbs ?? []) {
    if (breadcrumb.message) breadcrumb.message = mask(breadcrumb.message);
    breadcrumb.data = scrubBreadcrumbData(breadcrumb.data);
  }
  if (event.user) event.user = event.user.id === undefined ? undefined : { id: event.user.id };

  return event;
}

const RSC_INVARIANT = /^Invariant: Expected RSC response, got text\/plain\./u;
const UNKNOWN_SERVER_ACTION = /failed-to-find-server-action|Server Reference ID did not match/u;

/**
 * Story 33.35: a scanner posting a made-up Server Action id (`Next-Action: x`) makes Next.js throw "Expected RSC
 * response" right after logging that it cannot find the action. Nothing of ours is broken. The same invariant
 * without that trace is a real Next.js failure, and still reported.
 */
export function isUnknownServerActionProbe(event: ErrorEvent): boolean {
  const invariant = (event.exception?.values ?? []).some((exception) => RSC_INVARIANT.test(exception.value ?? ""));
  if (!invariant) return false;

  return (event.breadcrumbs ?? []).some((breadcrumb) => UNKNOWN_SERVER_ACTION.test(breadcrumb.message ?? ""));
}

/** Null when no DSN is configured: the SDK is then not started at all. */
export function errorReportingOptions(dsn: string, release: string, environment: string): ErrorReportingOptions | null {
  if (dsn.trim() === "") return null;

  return {
    dsn: dsn.trim(),
    release: release.trim() === "" ? undefined : release.trim(),
    environment,
    sendDefaultPii: false,
    tracesSampleRate: 0,
    ignoreErrors: IGNORED_ERRORS,
    denyUrls: EXTENSION_URLS,
    beforeSend: (event) => (isUnknownServerActionProbe(event) ? null : scrubEvent(event)),
  };
}
