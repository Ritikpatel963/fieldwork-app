import { API_BASE_URL, API_PREFIX } from "./config";
import { getAuthToken } from "../auth/tokenStore";

export type HttpMethod = "GET" | "POST" | "PUT" | "PATCH" | "DELETE";

export type HttpError = {
  status: number;
  message: string;
  isTimeout?: boolean;
  isNetworkError?: boolean;
  errors?: Record<string, string[]>;
  details?: unknown;
};

export type NetworkIssue = {
  kind: "offline" | "timeout" | "server";
  message: string;
} | null;

const DEFAULT_JSON_TIMEOUT_MS = 15000;
const DEFAULT_UPLOAD_TIMEOUT_MS = 45000;

let currentNetworkIssue: NetworkIssue = null;
const networkListeners = new Set<(issue: NetworkIssue) => void>();
const unauthorizedListeners = new Set<() => void>();

export function getNetworkIssue(): NetworkIssue {
  return currentNetworkIssue;
}

export function clearNetworkIssue(): void {
  setNetworkIssue(null);
}

export function subscribeNetworkIssue(
  listener: (issue: NetworkIssue) => void,
): () => void {
  networkListeners.add(listener);
  return () => {
    networkListeners.delete(listener);
  };
}

export function subscribeUnauthorized(listener: () => void): () => void {
  unauthorizedListeners.add(listener);
  return () => {
    unauthorizedListeners.delete(listener);
  };
}

function setNetworkIssue(issue: NetworkIssue): void {
  currentNetworkIssue = issue;
  networkListeners.forEach((fn) => {
    try {
      fn(issue);
    } catch {}
  });
}

async function buildHeaders(
  token: string | null,
  extra?: HeadersInit,
  isFormData = false,
): Promise<HeadersInit> {
  return {
    Accept: "application/json",
    ...(isFormData ? {} : { "Content-Type": "application/json" }),
    "bypass-tunnel-reminder": "true",
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
    ...(extra ?? {}),
  };
}

async function executeRequest<TResponse>(
  path: string,
  options?: {
    method?: HttpMethod;
    body?: BodyInit;
    headers?: HeadersInit;
    timeoutMs?: number;
    isFormData?: boolean;
  },
): Promise<TResponse> {
  const normalizedPath = path.startsWith("/") ? path : `/${path}`;
  const url = `${API_BASE_URL}${API_PREFIX}${normalizedPath}`;
  const timeoutMs =
    options?.timeoutMs ??
    (options?.isFormData ? DEFAULT_UPLOAD_TIMEOUT_MS : DEFAULT_JSON_TIMEOUT_MS);

  const token = await getAuthToken();
  const controller = new AbortController();
  let didTimeout = false;
  const timer = setTimeout(() => {
    didTimeout = true;
    controller.abort();
  }, timeoutMs);

  let response: Response;
  try {
    response = await fetch(url, {
      method: options?.method ?? "GET",
      headers: await buildHeaders(token, options?.headers, Boolean(options?.isFormData)),
      body: options?.body,
      signal: controller.signal,
    });
  } catch (netErr: any) {
    const isAbort = didTimeout || netErr?.name === "AbortError";
    const message = isAbort
      ? "Server is taking too long to respond. Please check your internet connection and try again."
      : "No internet connection or unable to reach server. Please check your mobile data or Wi-Fi.";

    setNetworkIssue({
      kind: isAbort ? "timeout" : "offline",
      message,
    });

    const err: HttpError = {
      status: 0,
      message,
      isTimeout: isAbort,
      isNetworkError: true,
      details: netErr,
    };
    throw err;
  } finally {
    clearTimeout(timer);
  }

  const contentType = response.headers.get("content-type") ?? "";
  const isJson = contentType.includes("application/json");
  const data = isJson
    ? await response.json().catch(() => null)
    : await response.text().catch(() => null);

  if (!response.ok) {
    let resolvedMessage: string = (data as any)?.message;

    // If Laravel returned validation errors, extract the first clear error
    if ((data as any)?.errors && typeof (data as any).errors === "object") {
      const errKeys = Object.keys((data as any).errors);
      if (errKeys.length > 0) {
        const firstVal = (data as any).errors[errKeys[0]];
        if (Array.isArray(firstVal) && firstVal.length > 0) {
          resolvedMessage = firstVal[0];
        } else if (typeof firstVal === "string") {
          resolvedMessage = firstVal;
        }
      }
    }

    if (!resolvedMessage) {
      if (response.status === 401) {
        resolvedMessage = "Session expired. Please log in again.";
      } else if (response.status === 403) {
        resolvedMessage = "You do not have permission to perform this action.";
      } else if (response.status === 404) {
        resolvedMessage = "The requested resource was not found.";
      } else if (response.status >= 500) {
        resolvedMessage = "Server is temporarily unavailable. Please try again later.";
      } else {
        resolvedMessage = `Request failed with status ${response.status}`;
      }
    }

    if (response.status >= 500) {
      setNetworkIssue({
        kind: "server",
        message: "Server is experiencing issues. Please try again in a moment.",
      });
    } else if (
      token &&
      response.status === 401 &&
      !normalizedPath.startsWith("/auth/login") &&
      !normalizedPath.startsWith("/auth/logout")
    ) {
      unauthorizedListeners.forEach((fn) => {
        try {
          fn();
        } catch {}
      });
    }

    const err: HttpError = {
      status: response.status,
      message: resolvedMessage,
      errors: (data as any)?.errors,
      details: data ?? undefined,
    };
    throw err;
  }

  if (currentNetworkIssue !== null) {
    setNetworkIssue(null);
  }

  return data as TResponse;
}

export async function requestJson<TResponse>(
  path: string,
  options?: {
    method?: HttpMethod;
    body?: unknown;
    headers?: HeadersInit;
    timeoutMs?: number;
  },
): Promise<TResponse> {
  return executeRequest<TResponse>(path, {
    method: options?.method ?? "GET",
    headers: options?.headers,
    timeoutMs: options?.timeoutMs,
    body: options?.body === undefined ? undefined : JSON.stringify(options.body),
    isFormData: false,
  });
}

export async function requestFormData<TResponse>(
  path: string,
  formData: FormData,
  options?: {
    method?: HttpMethod;
    headers?: HeadersInit;
    timeoutMs?: number;
  },
): Promise<TResponse> {
  return executeRequest<TResponse>(path, {
    method: options?.method ?? "POST",
    headers: options?.headers,
    timeoutMs: options?.timeoutMs,
    body: formData,
    isFormData: true,
  });
}
