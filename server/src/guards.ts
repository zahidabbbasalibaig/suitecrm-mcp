/**
 * Server-side gates. Flags, module allowlisting, and SQL rejection live here
 * so a model cannot skip them by calling a hidden tool name.
 */
import { flags } from "./config.ts";
import { hasDiscoveredModule, listDiscoveredModules, modulesLoaded, refreshModules } from "./suitecrm.ts";

/** Admin and identity modules stay off generic CRUD. crm_list_users is a narrow Users read. */
const BLOCKED = new Set([
  "Administration",
  "ACL",
  "ACLActions",
  "ACLRoles",
  "Configurator",
  "OAuth2Clients",
  "OAuth2Tokens",
  "OAuthKeys",
  "OAuthTokens",
  "UpgradeWizard",
  "ModuleBuilder",
  "Studio",
  "Dropdown",
  "DynamicFields",
  "SchedulersJobs",
  "Trackers",
  "UserPreferences",
  "EAPM",
  "Users",
  "Employees",
]);

export function isBlockedModule(module: string): boolean {
  return BLOCKED.has(module);
}

/** Discovered modules minus the blocked list. Used by crm_list_modules. */
export async function listAllowedModules(): Promise<string[]> {
  await refreshModules();
  return listDiscoveredModules().filter((module) => !BLOCKED.has(module));
}

/** Relationship link names go into a V8 URL path. Reject anything that can change the path. */
export function assertLink(link: string): void {
  if (!/^[A-Za-z0-9_]+$/.test(link)) {
    throw new Error("Relationship link is not allowed.");
  }
}

/** Reject unknown, blocked, or undiscovered module names. Refresh once if the cache is stale. */
export async function assertModule(module: string): Promise<void> {
  if (!/^[A-Za-z0-9_]+$/.test(module) || BLOCKED.has(module)) {
    throw new Error(`Module ${module} is not allowed. Use crm_list_modules.`);
  }
  if (!modulesLoaded() || !hasDiscoveredModule(module)) {
    try {
      await refreshModules();
    } catch {
      // Keep the last good module list if SuiteCRM is briefly unreachable.
    }
  }
  if (!hasDiscoveredModule(module)) {
    throw new Error(`Module ${module} is not allowed. Use crm_list_modules.`);
  }
}

/** Throw when a flag is off. Tools also hide themselves, but these checks still run. */
export function assertRead(): void {
  if (!flags.allowRead) throw new Error("Read is disabled.");
}

export function assertCreate(): void {
  if (!flags.allowCreate) throw new Error("Create is disabled.");
}

export function assertUpdate(): void {
  if (!flags.allowUpdate) throw new Error("Update is disabled.");
}

export function assertDelete(): void {
  if (!flags.allowDelete) throw new Error("Delete is disabled.");
}

export function assertSend(): void {
  if (!flags.allowSend) throw new Error("Send is disabled.");
}

/** Block SQL-looking strings. Search and crm_query take field filters instead. */
export function rejectSql(value: unknown): void {
  if (typeof value === "string" && /\b(select|insert|update|delete|drop|union|where)\b/i.test(value) && /[;=]/.test(value)) {
    throw new Error("SQL strings are rejected. Use field filters.");
  }
}

/** Keep page size between 1 and maxPageSize. */
export function clampLimit(limit?: number): number {
  const n = limit ?? flags.pageSize;
  return Math.min(Math.max(1, n), flags.maxPageSize);
}

/** MCP tool result: pretty JSON text plus structuredContent. */
export function jsonResult(data: unknown) {
  const text = JSON.stringify(data, null, 2);
  return { content: [{ type: "text" as const, text }], structuredContent: data as Record<string, unknown> };
}
