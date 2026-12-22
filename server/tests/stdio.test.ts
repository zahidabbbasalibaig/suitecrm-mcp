/**
 * Stdio entry: a client can initialize and list tools even when cwd is not
 * the server folder. Login happens on the first CRM call, so this check
 * does not need SuiteCRM to be up. Secrets stay out of the assertion text.
 */
import assert from "node:assert/strict";
import { spawn } from "node:child_process";
import { mkdtempSync } from "node:fs";
import { tmpdir } from "node:os";
import { dirname, join } from "node:path";
import { describe, it } from "node:test";
import { fileURLToPath } from "node:url";
import { createInterface } from "node:readline";

const serverRoot = join(dirname(fileURLToPath(import.meta.url)), "..");

function rpc(id: number, method: string, params: Record<string, unknown> = {}) {
  return JSON.stringify({ jsonrpc: "2.0", id, method, params }) + "\n";
}

describe("stdio MCP", () => {
  it("initializes and lists tools from a foreign cwd", async () => {
    const child = spawn(process.execPath, [join(serverRoot, "start.mjs")], {
      cwd: mkdtempSync(join(tmpdir(), "suitecrm-mcp-stdio-")),
      stdio: ["pipe", "pipe", "pipe"],
      env: process.env,
    });
    const lines = createInterface({ input: child.stdout });
    const pending = new Map<number, (msg: any) => void>();
    lines.on("line", (line) => {
      if (!line.trim()) return;
      const msg = JSON.parse(line);
      if (typeof msg.id === "number") pending.get(msg.id)?.(msg);
    });
    const wait = (id: number) =>
      new Promise<any>((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error(`stdio timeout waiting for id ${id}`)), 20000);
        pending.set(id, (msg) => {
          clearTimeout(timer);
          resolve(msg);
        });
      });
    const stderr: string[] = [];
    child.stderr.on("data", (chunk) => stderr.push(String(chunk)));
    try {
      child.stdin.write(
        rpc(1, "initialize", {
          protocolVersion: "2024-11-05",
          capabilities: {},
          clientInfo: { name: "stdio-test", version: "1.0.0" },
        }),
      );
      const init = await wait(1);
      assert.equal(init.result?.serverInfo?.name, "suitecrm-mcp-server", stderr.join(""));
      child.stdin.write(JSON.stringify({ jsonrpc: "2.0", method: "notifications/initialized" }) + "\n");
      child.stdin.write(rpc(2, "tools/list"));
      const listed = await wait(2);
      const names = (listed.result?.tools ?? []).map((tool: { name: string }) => tool.name);
      assert.ok(names.includes("crm_whoami"), names.join(","));
      assert.ok(names.includes("crm_server_info"), names.join(","));
    } finally {
      child.kill();
      lines.close();
    }
  });
});
