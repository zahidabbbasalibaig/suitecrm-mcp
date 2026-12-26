/**
 * SuiteCRM REST V8 client. Password grant uses the current request user.
 * OAuth tokens and discovered modules are cached per CRM username so one
 * user's module list cannot leak into another user's calls.
 */
import { apiBase, crm } from "./config.ts";
import { crmUser } from "./identity.ts";

type Session = { access: string; exp: number; modules: Set<string> | null };

const sessions = new Map<string, Session>();
let detectedSeries: 7 | 8 = crm.series === "8" ? 8 : 7;
let packageInstalled = false;

/** Session row for the CRM user bound to this request. */
function session(): Session {
  const key = crmUser().username;
  let row = sessions.get(key);
  if (!row) {
    row = { access: "", exp: 0, modules: null };
    sessions.set(key, row);
  }
  return row;
}

/** Fetch the current series API. Combines the MCP abort signal with a 30s timeout. */
async function request(path: string, init: RequestInit, signal?: AbortSignal): Promise<Response> {
  const series = detectedSeries;
  const url = path.startsWith("http") ? path : `${apiBase(series)}${path}`;
  return fetch(url, {
    ...init,
    signal: signal ? AbortSignal.any([signal, AbortSignal.timeout(30_000)]) : AbortSignal.timeout(30_000),
  });
}

/**
 * Password-grant login for crmUser(). auto tries series 7, then 8.
 * Client credentials is unused: that grant is one assigned CRM user.
 */
export async function login(): Promise<void> {
  const trySeries: Array<7 | 8> = crm.series === "auto" ? [7, 8] : [crm.series === "8" ? 8 : 7];
  let last = "SuiteCRM login failed";
  for (const series of trySeries) {
    detectedSeries = series;
    const loginUser = crmUser();
    const body = new URLSearchParams({
      grant_type: "password",
      client_id: crm.clientId,
      client_secret: crm.clientSecret,
      username: loginUser.username,
      password: loginUser.password,
    });
    const res = await request("/access_token", {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body,
    });
    if (!res.ok) {
      last = `OAuth failed on series ${series}: HTTP ${res.status}`;
      continue;
    }
    const json = (await res.json()) as { access_token?: string; expires_in?: number };
    if (!json.access_token) {
      last = "OAuth response had no access_token";
      continue;
    }
    const row = session();
    row.access = json.access_token;
    // Refresh 30s early so a call does not race token expiry.
    row.exp = Date.now() + (json.expires_in ?? 3600) * 1000 - 30_000;
    await detectPackage();
    await refreshModules();
    return;
  }
  throw new Error(last);
}

/** Return a live access token for the current CRM user, logging in again if needed. */
async function ensureToken(): Promise<string> {
  const row = session();
  if (!row.access || Date.now() >= row.exp) await login();
  return session().access;
}

/** Call /Api/V8{path} as the current user. One retry after HTTP 401. */
export async function v8<T>(path: string, init: RequestInit = {}, signal?: AbortSignal): Promise<T> {
  const access = await ensureToken();
  const headers = new Headers(init.headers);
  headers.set("Authorization", `Bearer ${access}`);
  headers.set("Accept", "application/json");
  if (init.body && !headers.has("Content-Type")) headers.set("Content-Type", "application/json");
  let res = await request(`/V8${path}`, { ...init, headers }, signal);
  if (res.status === 401) {
    session().access = "";
    headers.set("Authorization", `Bearer ${await ensureToken()}`);
    res = await request(`/V8${path}`, { ...init, headers }, signal);
  }
  const text = await res.text();
  let data: unknown = text;
  try {
    data = text ? JSON.parse(text) : {};
  } catch {
    data = { raw: text };
  }
  if (!res.ok) {
    const err = data as { errors?: Array<{ detail?: string; title?: string }> };
    const detail = err.errors?.[0]?.detail || err.errors?.[0]?.title || text || `HTTP ${res.status}`;
    throw new Error(`SuiteCRM V8 ${res.status}: ${detail}`);
  }
  return data as T;
}

/** POST to the installed package action runner. */
export async function packageCall<T>(payload: Record<string, unknown>, signal?: AbortSignal): Promise<T> {
  if (!packageInstalled) throw new Error("Install the SuiteCRM MCP package, then retry.");
  return v8<T>("/custom/suitecrm-mcp/run", { method: "POST", body: JSON.stringify(payload) }, signal);
}

/** True when /custom/suitecrm-mcp/health answers ok. Also trusts series 8 from health. */
export async function detectPackage(): Promise<boolean> {
  try {
    const health = await v8<{ ok?: boolean; series?: number }>("/custom/suitecrm-mcp/health");
    packageInstalled = Boolean(health?.ok);
    if (health?.series === 8) detectedSeries = 8;
  } catch {
    packageInstalled = false;
  }
  return packageInstalled;
}

/** Package detection from the last health check. Package tools stay hidden when false. */
export function hasPackage(): boolean {
  return packageInstalled;
}

/** Detected SuiteCRM series after login or health. */
export function currentSeries(): 7 | 8 {
  return detectedSeries;
}

/** Store module names for the current CRM user only. */
export function rememberModules(names: string[]): void {
  session().modules = new Set(names.filter((name) => /^[A-Za-z0-9_]+$/.test(name)));
}

/** Reload /meta/modules for the current CRM user, plus package modules hidden from V8 tabs. */
export async function refreshModules(): Promise<string[]> {
  const payload = await v8<{ data?: { attributes?: Record<string, unknown> } }>("/meta/modules");
  const names = Object.keys(payload.data?.attributes ?? {});
  if (packageInstalled) {
    try {
      const extra = await packageCall<{ modules?: string[] }>({ action: "list_modules" });
      names.push(...(extra.modules ?? []));
    } catch {
      // Keep the V8 module list if the package module scan fails.
    }
  }
  rememberModules(names);
  return listDiscoveredModules();
}

/** Module set for the current CRM user. Null until the first successful refresh. */
function moduleSet(): Set<string> | null {
  return session().modules;
}

/** Sorted module names discovered for the current user. */
export function listDiscoveredModules(): string[] {
  return [...(moduleSet() ?? [])].sort();
}

export function hasDiscoveredModule(module: string): boolean {
  return Boolean(moduleSet()?.has(module));
}

export function modulesLoaded(): boolean {
  return moduleSet() !== null;
}

export type V8Record = { id: string; type?: string; attributes?: Record<string, unknown> };

/** Decode SuiteCRM stored HTML entities in string fields. */
export function plainValue(value: unknown): unknown {
  if (typeof value !== "string") return value;
  return value
    .replace(/&#039;/g, "'")
    .replace(/&quot;/g, '"')
    .replace(/&lt;/g, "<")
    .replace(/&gt;/g, ">")
    .replace(/&amp;/g, "&");
}

/** Drop empty relationship stubs so list tools stay readable. */
export function compactRecord(row: Record<string, unknown>, fields?: string[]): Record<string, unknown> {
  const source = fields?.length ? ["id", ...fields] : Object.keys(row);
  const out: Record<string, unknown> = {};
  for (const key of source) {
    if (!(key in row)) continue;
    const value = plainValue(row[key]);
    if (!fields?.length) {
      if (value === "" || value === null || value === undefined) continue;
      if (key.endsWith("_link")) continue;
      if (typeof value === "object") continue;
    }
    out[key] = value;
  }
  if (!("id" in out) && "id" in row) out.id = row.id;
  return out;
}

/** Flatten a V8 list payload into compact id-plus-attributes records. */
export function unwrapList(payload: { data?: V8Record[]; meta?: Record<string, unknown> }, fields?: string[]) {
  return {
    records: (payload.data ?? []).map((row) => compactRecord({ id: row.id, ...(row.attributes ?? {}) }, fields)),
    meta: payload.meta ?? {},
  };
}

/** Flatten one V8 record, or null when data is missing. */
export function unwrapOne(payload: { data?: V8Record }) {
  const row = payload.data;
  if (!row) return null;
  const out: Record<string, unknown> = { id: row.id };
  for (const [key, value] of Object.entries(row.attributes ?? {})) out[key] = plainValue(value);
  return out;
}

/** Build a V8 list URL from field filters. Does not accept SQL. */
export function listQuery(opts: {
  module: string;
  filters?: Record<string, Record<string, string>>;
  operator?: "and" | "or";
  sort?: string;
  page?: number;
  size?: number;
  fields?: string[];
}): string {
  const q = new URLSearchParams();
  q.set("page[number]", String(opts.page ?? 1));
  q.set("page[size]", String(opts.size ?? 20));
  if (opts.sort) q.set("sort", opts.sort);
  if (opts.fields?.length) q.set(`fields[${opts.module}]`, opts.fields.join(","));
  const filters = opts.filters ?? {};
  const keys = Object.keys(filters);
  if (keys.length > 1) q.set("filter[operator]", opts.operator ?? "and");
  for (const [field, expr] of Object.entries(filters)) {
    for (const [op, value] of Object.entries(expr)) {
      q.set(`filter[${field}][${op}]`, value);
    }
  }
  return `/module/${opts.module}?${q.toString()}`;
}
