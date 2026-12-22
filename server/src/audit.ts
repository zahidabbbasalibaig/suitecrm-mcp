/**
 * Append one JSON line per tool call: time, tool, CRM username, ok.
 * Arguments, field values, and tokens stay out of the log.
 */
import { appendFileSync, mkdirSync } from "node:fs";
import { join } from "node:path";
import { serverRoot } from "./config.ts";
import { crmUser } from "./identity.ts";

const logDir = join(serverRoot, "logs");

/** Append one audit line. Failures are swallowed so logging cannot break a tool. */
export function audit(tool: string, ok: boolean): void {
  try {
    mkdirSync(logDir, { recursive: true });
    const line = JSON.stringify({
      t: new Date().toISOString(),
      tool,
      user: crmUser().username,
      ok,
    });
    appendFileSync(join(logDir, "audit.log"), line + "\n");
  } catch {
    // ponytail: audit must never break a tool call
  }
}
