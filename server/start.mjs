#!/usr/bin/env node
/**
 * Stdio launcher. Cursor, VS Code, and Claude Desktop run this file.
 * Paths are resolved from this file, so the clone can live anywhere.
 */
import { spawn } from "node:child_process";
import { existsSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const root = dirname(fileURLToPath(import.meta.url));
const tsxCli = join(root, "node_modules", "tsx", "dist", "cli.mjs");
const stdioTs = join(root, "src", "stdio.ts");

if (!existsSync(tsxCli)) {
  console.error("Run npm install in suitecrm-mcp/server first.");
  process.exit(1);
}

const child = spawn(process.execPath, [tsxCli, stdioTs], { stdio: "inherit" });
child.on("exit", (code, signal) => {
  if (signal) process.kill(process.pid, signal);
  process.exit(code ?? 1);
});
