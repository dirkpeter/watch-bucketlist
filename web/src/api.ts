// Calls to the PHP API (/api/…). Every failure becomes an ApiError with the
// fields of the server's error format { error: { code, message, fields } }.

export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly code: string,
    message: string,
    readonly fields: Record<string, string> = {},
  ) {
    super(message);
    this.name = 'ApiError';
  }

  /** No answer from the server (offline, timeout, server down). */
  get isNetwork(): boolean {
    return this.status === 0;
  }
}

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

/** Called when the server reports that the session is gone (401). */
let onUnauthenticated: (() => void) | null = null;

export function setUnauthenticatedHandler(handler: (() => void) | null): void {
  onUnauthenticated = handler;
}

const TIMEOUT_MS = 15_000;

export async function api<T>(method: Method, path: string, body?: unknown): Promise<T> {
  return send<T>(method, path, body === undefined ? undefined : { type: 'application/json', data: JSON.stringify(body) }, TIMEOUT_MS);
}

async function send<T>(method: Method, path: string, body: { type: string; data: BodyInit } | undefined, timeout: number): Promise<T> {
  const init: RequestInit = {
    method,
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
    signal: AbortSignal.timeout(timeout),
  };
  if (body !== undefined) {
    init.headers = { ...init.headers, 'Content-Type': body.type };
    init.body = body.data;
  }

  let response: Response;
  try {
    response = await fetch(`/api${path}`, init);
  } catch {
    throw new ApiError(0, 'network', 'Keine Verbindung zum Server. Bitte prüfe deine Internetverbindung.');
  }

  if (response.status === 204) {
    return undefined as T;
  }

  let data: unknown = null;
  try {
    data = await response.json();
  } catch {
    // Not JSON: e.g. an error page of the hoster.
  }

  if (!response.ok) {
    const error = parseError(response.status, data);
    if (error.code === 'not_authenticated' && path !== '/auth/login') {
      onUnauthenticated?.();
    }
    throw error;
  }

  return data as T;
}

function parseError(status: number, data: unknown): ApiError {
  if (typeof data === 'object' && data !== null && 'error' in data) {
    const error = (data as { error: { code?: unknown; message?: unknown; fields?: unknown } }).error;
    const fields: Record<string, string> = {};
    if (typeof error.fields === 'object' && error.fields !== null) {
      for (const [key, value] of Object.entries(error.fields)) {
        if (typeof value === 'string') {
          fields[key] = value;
        }
      }
    }

    return new ApiError(
      status,
      typeof error.code === 'string' ? error.code : 'unknown',
      typeof error.message === 'string' ? error.message : 'Unbekannter Fehler.',
      fields,
    );
  }

  return new ApiError(status, 'unknown', `Der Server antwortet nicht wie erwartet (HTTP ${status}).`);
}
