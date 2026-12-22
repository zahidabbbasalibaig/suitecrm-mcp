/**
 * Maps each MCP bearer token to one SuiteCRM username and password.
 * Default token comes from .env. Extra people go in gitignored users.json.
 * runAs() stores the login for the current request so OAuth and audit
 * use that CRM user, not a process-wide default.
 */
import { AsyncLocalStorage } from "node:async_hooks";
import { timingSafeEqual } from "node:crypto";
import { existsSync, readFileSync } from "node:fs";
import { join } from "node:path";
import { crm, mcpToken, serverRoot } from "./config.ts";

export type CrmLogin = { username: string; password: string };
export type McpIdentity = CrmLogin & { token: string };

const als = new AsyncLocalStorage<CrmLogin>();

/** Constant-time compare. Length mismatch returns false without leaking timing on equal lengths. */
function sameToken(got: string, expected: string): boolean {
  const a = Buffer.from(got);
  const b = Buffer.from(expected);
  return a.length === b.length && a.length > 0 && timingSafeEqual(a, b);
}

/** Reloaded on every request so users.json edits do not need a restart. */
export function loadIdentities(): McpIdentity[] {
  const identities: McpIdentity[] = [];
  if (mcpToken && crm.username) {
    identities.push({ token: mcpToken, username: crm.username, password: crm.password });
  }
  const file = join(serverRoot, "users.json");
  if (!existsSync(file)) return identities;
  const extra = JSON.parse(readFileSync(file, "utf8")) as Array<{ token?: string; username?: string; password?: string }>;
  if (!Array.isArray(extra)) throw new Error("users.json must be an array");
  for (const row of extra) {
    if (!row?.token || !row.username || row.password == null) {
      throw new Error("users.json rows need token, username, and password");
    }
    identities.push({ token: row.token, username: row.username, password: String(row.password) });
  }
  return identities;
}

/** Returns the mapped login, or null when the Authorization header is missing or unknown. */
export function identityForHeader(header: string | undefined): McpIdentity | null {
  const got = header?.startsWith("Bearer ") ? header.slice(7) : "";
  for (const identity of loadIdentities()) {
    if (sameToken(got, identity.token)) return identity;
  }
  return null;
}

/** Run fn with this CRM login bound to the current async request. */
export function runAs<T>(login: CrmLogin, fn: () => T): T {
  return als.run(login, fn);
}

/** Current request login. Falls back to the .env user outside a request. */
export function crmUser(): CrmLogin {
  return als.getStore() ?? { username: crm.username, password: crm.password };
}
