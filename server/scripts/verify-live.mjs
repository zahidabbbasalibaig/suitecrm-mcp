/** Live MCP smoke: unauth 401, tool list, whoami. Reads .env. Do not print secrets. */
import { readFileSync } from "node:fs";

const env = Object.fromEntries(
  readFileSync(new URL("../.env", import.meta.url), "utf8")
    .split(/\r?\n/)
    .filter(Boolean)
    .map((line) => {
      const i = line.indexOf("=");
      return [line.slice(0, i), line.slice(i + 1)];
    })
);

const unauth = await fetch("http://127.0.0.1:3100/mcp", {
  method: "POST",
  headers: { "Content-Type": "application/json" },
  body: "{}",
});
console.log("unauth", unauth.status);

const headers = {
  "Content-Type": "application/json",
  Accept: "application/json, text/event-stream",
  Authorization: "Bearer " + env.MCP_BEARER_TOKEN,
};

function parseRpc(text) {
  const dataLine = text.split(/\r?\n/).find((line) => line.startsWith("data:"));
  const raw = dataLine ? dataLine.slice(5).trim() : text;
  return JSON.parse(raw);
}

const init = await fetch("http://127.0.0.1:3100/mcp", {
  method: "POST",
  headers,
  body: JSON.stringify({
    jsonrpc: "2.0",
    id: 1,
    method: "initialize",
    params: { protocolVersion: "2025-03-26", capabilities: {}, clientInfo: { name: "verify", version: "1.0.0" } },
  }),
});
const initText = await init.text();
console.log("init", init.status);
const session = init.headers.get("mcp-session-id");
const h2 = { ...headers };
if (session) h2["mcp-session-id"] = session;

await fetch("http://127.0.0.1:3100/mcp", {
  method: "POST",
  headers: h2,
  body: JSON.stringify({ jsonrpc: "2.0", method: "notifications/initialized" }),
});

const listed = await fetch("http://127.0.0.1:3100/mcp", {
  method: "POST",
  headers: h2,
  body: JSON.stringify({ jsonrpc: "2.0", id: 2, method: "tools/list" }),
});
const listedJson = parseRpc(await listed.text());
const names = (listedJson.result?.tools ?? []).map((tool) => tool.name);
console.log("tool_count", names.length);
console.log("has_query", names.includes("crm_query"));
console.log("has_delete", names.includes("crm_delete"));
console.log("has_admin_smtp", names.includes("crm_get_smtp"));
console.log("has_account_360", names.includes("crm_account_360"));

async function call(name, args = {}) {
  const res = await fetch("http://127.0.0.1:3100/mcp", {
    method: "POST",
    headers: h2,
    body: JSON.stringify({ jsonrpc: "2.0", id: Date.now(), method: "tools/call", params: { name, arguments: args } }),
  });
  const json = parseRpc(await res.text());
  const text = json.result?.content?.[0]?.text ?? JSON.stringify(json.error ?? json);
  console.log("CALL", name, json.result?.isError ? "error" : "ok", String(text).slice(0, 280).replace(/\s+/g, " "));
  return json;
}

await call("crm_server_info");
await call("crm_search", { module: "Accounts", filters: { name: { like: "%24/7%" } }, limit: 3 });
await call("crm_query", {
  module: "Cases",
  fields: ["name", "status", "assigned_user_name"],
  filter: { field: "status", op: "neq", value: "Closed" },
  groupBy: ["assigned_user_name"],
  aggregate: [{ fn: "count", as: "open_cases" }],
  limit: 20,
});
await call("crm_query", { sql: "SELECT * FROM cases" });
await call("crm_create", {
  module: "Contacts",
  attributes: { first_name: "MCP", last_name: "Verify" },
  dryRun: true,
});
await call("crm_account_360", { id: "09a061a7-82a6-45ee-92aa-05ac88137e45" });
await call("crm_create", {
  module: "Contacts",
  attributes: { first_name: "MCP", last_name: "VerifyLive" },
});
