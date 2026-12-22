#!/usr/bin/env node
/**
 * Stdio MCP entry for Cursor, VS Code, and Claude Desktop.
 * The client spawns this process. Protocol messages go on stdout.
 * Logs go on stderr. Login uses the SuiteCRM user in server/.env.
 */
import { serveStdio } from "@modelcontextprotocol/server/stdio";
import { crm } from "./config.ts";
import { runAs } from "./identity.ts";
import { createServer } from "./mcp.ts";

if (!crm.url || !crm.username || !crm.password || !crm.clientId || !crm.clientSecret) {
  console.error("SUITECRM_URL, SUITECRM_CLIENT_ID, SUITECRM_CLIENT_SECRET, SUITECRM_USERNAME, and SUITECRM_PASSWORD are required");
  process.exit(1);
}

const loginUser = { username: crm.username, password: crm.password };

// List tools even if SuiteCRM is briefly down. The first V8 call logs in.
runAs(loginUser, () => {
  serveStdio(createServer, {
    onerror: (error) => console.error(error.message),
  });
});
