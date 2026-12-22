#!/usr/bin/env node
/**
 * Streamable HTTP MCP entry. Binds to config host/port, default localhost:3100.
 * Each /mcp request must present a bearer token mapped to a SuiteCRM user.
 */
import { createMcpExpressApp } from "@modelcontextprotocol/express";
import { toNodeHandler } from "@modelcontextprotocol/node";
import { createMcpHandler } from "@modelcontextprotocol/server";
import { flags, mcpToken } from "./config.ts";
import { identityForHeader, loadIdentities, runAs } from "./identity.ts";
import { createServer } from "./mcp.ts";
import { login } from "./suitecrm.ts";

if (!mcpToken || loadIdentities().length === 0) {
  console.error("MCP_BEARER_TOKEN is required");
  process.exit(1);
}

// Prove the default .env user can reach SuiteCRM before accepting clients.
await login();

const handler = createMcpHandler(createServer);
const app = createMcpExpressApp();
const nodeHandler = toNodeHandler(handler);

// In-memory per-token counters. A process restart clears them.
const hits = new Map<string, { count: number; windowStart: number }>();

app.all("/mcp", (req, res) => {
  const identity = identityForHeader(req.header("authorization"));
  if (!identity) {
    res.status(401).json({ error: "Unauthorized" });
    return;
  }
  // Fixed one-minute window per MCP token, not per CRM user.
  const now = Date.now();
  const bucket = hits.get(identity.token) ?? { count: 0, windowStart: now };
  if (now - bucket.windowStart > 60_000) {
    bucket.count = 0;
    bucket.windowStart = now;
  }
  bucket.count += 1;
  hits.set(identity.token, bucket);
  if (bucket.count > flags.rateLimitPerMinute) {
    res.status(429).json({ error: "Rate limit exceeded" });
    return;
  }
  // Bind this request to the mapped SuiteCRM login for OAuth and audit.
  runAs(identity, () => {
    void nodeHandler(req, res, req.body);
  });
});

app.listen(flags.port, flags.host, () => {
  console.error(`suitecrm-mcp listening on http://${flags.host}:${flags.port}/mcp`);
});
