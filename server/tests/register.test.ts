/**
 * Register writes this clone's stdio paths and keeps other MCP servers.
 */
import assert from "node:assert/strict";
import { mkdtempSync, readFileSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { describe, it } from "node:test";
import { pathToFileURL } from "node:url";

const register = await import(pathToFileURL(join(process.cwd(), "scripts/register-mcp.mjs")).href);

describe("MCP register", () => {
  it("builds a node + start.mjs command from this clone", () => {
    const entry = register.serverEntry();
    assert.equal(entry.command, "node");
    assert.equal(entry.args.length, 1);
    assert.match(entry.args[0], /start\.mjs$/);
  });

  it("inserts suitecrm and keeps an existing server", () => {
    const raw = '{\n  "mcpServers": {\n    "other": { "command": "echo" }\n  }\n}\n';
    const next = register.upsertServer(raw, "mcpServers", "suitecrm", { command: "node", args: ["a", "b"] });
    assert.match(next, /"other"/);
    assert.match(next, /"suitecrm"/);
    assert.match(next, /"node"/);
  });

  it("replaces an old suitecrm path", () => {
    const raw = '{\n  "mcpServers": {\n    "suitecrm": { "command": "npx", "args": ["old"] }\n  }\n}\n';
    const next = register.upsertServer(raw, "mcpServers", "suitecrm", { command: "node", args: ["new"] });
    assert.equal(next.includes("old"), false);
    assert.match(next, /"new"/);
  });

  it("writes a temp Cursor config", () => {
    const dir = mkdtempSync(join(tmpdir(), "suitecrm-mcp-register-"));
    const file = join(dir, "mcp.json");
    writeFileSync(file, '{\n  "mcpServers": {}\n}\n');
    const next = register.upsertServer(readFileSync(file, "utf8"), "mcpServers", "suitecrm", register.serverEntry());
    writeFileSync(file, next);
    const saved = readFileSync(file, "utf8");
    assert.match(saved, /start\.mjs/);
    JSON.parse(saved);
  });

  it("strips a trailing comma after replacing the last server", () => {
    const raw = '{\n  "mcpServers": {\n    "suitecrm": { "command": "npx", "args": ["old"] },\n  }\n}\n';
    const next = register.upsertServer(raw, "mcpServers", "suitecrm", { command: "node", args: ["start.mjs"] });
    JSON.parse(next);
    assert.equal(next.includes("old"), false);
  });
});
