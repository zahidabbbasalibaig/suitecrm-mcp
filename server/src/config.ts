/**
 * Loads server/.env and config.json. Environment variables override flags,
 * bind address, and the per-token rate limit. Restart after changing flags.
 */
import { readFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import dotenv from "dotenv";

const here = dirname(fileURLToPath(import.meta.url));
export const serverRoot = join(here, "..");

// Load server/.env by path. Stdio clients often start this process from another cwd.
dotenv.config({ path: join(serverRoot, ".env") });

export type Flags = {
  allowRead: boolean;
  allowCreate: boolean;
  allowUpdate: boolean;
  allowDelete: boolean;
  allowAdmin: boolean;
  allowSend: boolean;
  host: string;
  port: number;
  pageSize: number;
  maxPageSize: number;
  rateLimitPerMinute: number;
};

const fileFlags = JSON.parse(readFileSync(join(serverRoot, "config.json"), "utf8")) as Flags;

/** Treat 1/true as on. Empty env keeps the config.json value. */
function envBool(name: string, fallback: boolean): boolean {
  const raw = process.env[name];
  if (raw == null || raw === "") return fallback;
  return raw === "1" || raw.toLowerCase() === "true";
}

/** Flags from config.json, overridden by ALLOW_* and MCP_* env vars. Restart after a change. */
export const flags: Flags = {
  ...fileFlags,
  allowRead: envBool("ALLOW_READ", fileFlags.allowRead),
  allowCreate: envBool("ALLOW_CREATE", fileFlags.allowCreate),
  allowUpdate: envBool("ALLOW_UPDATE", fileFlags.allowUpdate),
  allowDelete: envBool("ALLOW_DELETE", fileFlags.allowDelete),
  allowAdmin: envBool("ALLOW_ADMIN", fileFlags.allowAdmin),
  allowSend: envBool("ALLOW_SEND", fileFlags.allowSend ?? false),
  host: process.env.MCP_HOST || fileFlags.host,
  port: Number(process.env.MCP_PORT || fileFlags.port),
  rateLimitPerMinute: Number(process.env.MCP_RATE_LIMIT || fileFlags.rateLimitPerMinute || 120),
};

/** SuiteCRM connection from .env. Passwords and client secrets stay here, never in logs. */
export const crm = {
  url: (process.env.SUITECRM_URL || "").replace(/\/$/, ""),
  series: (process.env.SUITECRM_SERIES || "auto") as "7" | "8" | "auto",
  clientId: process.env.SUITECRM_CLIENT_ID || "",
  clientSecret: process.env.SUITECRM_CLIENT_SECRET || "",
  username: process.env.SUITECRM_USERNAME || "",
  password: process.env.SUITECRM_PASSWORD || "",
};

export const mcpToken = process.env.MCP_BEARER_TOKEN || "";

/** SuiteCRM 8 serves the legacy API under /legacy/Api. */
export function apiBase(series: 7 | 8): string {
  return series === 8 ? `${crm.url}/legacy/Api` : `${crm.url}/Api`;
}
