/* eslint-disable @typescript-eslint/no-explicit-any */
export const API_ORIGIN = process.env.NEXT_PUBLIC_API_URL || "http://127.0.0.1:8088";

export type Row = Record<string, any>;

export function authToken(): string {
  if (typeof window === "undefined") return "";
  return localStorage.getItem("gymstack_token") || "";
}

export function saveSession(token: string, user: Row) {
  localStorage.setItem("gymstack_token", token);
  localStorage.setItem("gymstack_user", JSON.stringify(user));
}

export function currentUser(): Row | null {
  if (typeof window === "undefined") return null;
  const raw = localStorage.getItem("gymstack_user");
  return raw ? JSON.parse(raw) : null;
}

export function clearSession() {
  localStorage.removeItem("gymstack_token");
  localStorage.removeItem("gymstack_user");
}

async function request(path: string, options: RequestInit, sendAuth: boolean): Promise<any> {
  const headers = new Headers(options.headers);
  headers.set("Accept", "application/json");
  if (options.body && !(options.body instanceof FormData)) {
    headers.set("Content-Type", "application/json");
  }
  if (sendAuth) {
    const token = authToken();
    if (token) headers.set("Authorization", `Bearer ${token}`);
  }

  const response = await fetch(`${API_ORIGIN}/api/v1${path}`, { ...options, headers });
  const json = await response.json().catch(() => ({}));
  if (!response.ok) {
    const first = json?.errors ? Object.values(json.errors)[0] : null;
    const message = (Array.isArray(first) ? first[0] : null) || json?.message || "Request failed";
    throw new Error(String(message));
  }
  return json;
}

export function api(path: string, options: RequestInit = {}): Promise<any> {
  return request(path, options, true);
}

export function publicApi(path: string, options: RequestInit = {}): Promise<any> {
  return request(path, options, false);
}
