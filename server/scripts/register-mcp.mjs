/**
 * Register this clone with Cursor, VS Code, and Claude Desktop.
 * Paths come from this file's location, so a GitHub clone can live anywhere.
 * CRM passwords stay in server/.env and are never written into MCP JSON.
 */
import { existsSync, mkdirSync, readFileSync, writeFileSync } from "node:fs";
import { homedir } from "node:os";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const serverRoot = join(dirname(fileURLToPath(import.meta.url)), "..");
const repoRoot = join(serverRoot, "..");
const startMjs = join(serverRoot, "start.mjs");
const tsxCli = join(serverRoot, "node_modules", "tsx", "dist", "cli.mjs");
const stdioTs = join(serverRoot, "src", "stdio.ts");

export function serverEntry() {
  return {
    command: "node",
    args: [startMjs],
  };
}

export function vscodeEntry() {
  return { type: "stdio", ...serverEntry() };
}

/** Drop a leftover comma when this server is the last item in the object. */
function stripCommaBeforeCloser(raw, fromIndex) {
  const slice = raw.slice(fromIndex);
  const match = slice.match(/^(\s*),(\s*[}\]])/);
  if (!match) return raw;
  return raw.slice(0, fromIndex) + match[1] + match[2] + slice.slice(match[0].length);
}

/** Replace or insert one mcpServers/servers object without dropping the other servers. */
export function upsertServer(raw, collectionKey, name, entry) {
  const block = JSON.stringify(entry, null, 2)
    .split("\n")
    .map((line, i) => (i === 0 ? line : "    " + line))
    .join("\n");
  const named = new RegExp(`"${name}"\\s*:\\s*\\{`);
  const found = named.exec(raw);
  if (found) {
    const start = found.index;
    const brace = raw.indexOf("{", start);
    let depth = 0;
    for (let i = brace; i < raw.length; i++) {
      if (raw[i] === "{") depth++;
      else if (raw[i] === "}") {
        depth--;
        if (depth === 0) {
          const next = raw.slice(0, start) + `"${name}": ${block}` + raw.slice(i + 1);
          return stripCommaBeforeCloser(next, start + `"${name}": ${block}`.length);
        }
      }
    }
    throw new Error(`Could not replace ${name} in MCP config`);
  }
  const keyAt = raw.indexOf(`"${collectionKey}"`);
  if (keyAt < 0) {
    return JSON.stringify({ [collectionKey]: { [name]: entry } }, null, 2) + "\n";
  }
  const brace = raw.indexOf("{", keyAt);
  const rest = raw.slice(brace + 1);
  const comma = rest.trimStart().startsWith("}") ? "" : ",";
  return raw.slice(0, brace + 1) + `\n    "${name}": ${block}${comma}` + rest;
}

function readOrEmpty(file, collectionKey) {
  if (!existsSync(file)) return `{\n  "${collectionKey}": {\n  }\n}\n`;
  return readFileSync(file, "utf8");
}

function writeConfig(file, collectionKey, name, entry) {
  mkdirSync(dirname(file), { recursive: true });
  const next = upsertServer(readOrEmpty(file, collectionKey), collectionKey, name, entry);
  writeFileSync(file, next.endsWith("\n") ? next : next + "\n");
  return file;
}

export function registerAll(opts = {}) {
  if (!existsSync(tsxCli) || !existsSync(stdioTs) || !existsSync(startMjs)) {
    throw new Error("Run npm install in suitecrm-mcp/server first.");
  }
  const home = opts.home ?? homedir();
  const appData = opts.appData ?? process.env.APPDATA ?? join(home, "AppData", "Roaming");
  const written = [];
  written.push(writeConfig(join(repoRoot, ".cursor", "mcp.json"), "mcpServers", "suitecrm", {
    command: "node",
    args: ["${workspaceFolder}/server/start.mjs"],
  }));
  written.push(writeConfig(join(repoRoot, ".vscode", "mcp.json"), "servers", "suitecrm", {
    type: "stdio",
    command: "node",
    args: ["${workspaceFolder}/server/start.mjs"],
  }));
  written.push(writeConfig(join(home, ".cursor", "mcp.json"), "mcpServers", "suitecrm", serverEntry()));
  const claude = process.platform === "darwin"
    ? join(home, "Library", "Application Support", "Claude", "claude_desktop_config.json")
    : join(appData, "Claude", "claude_desktop_config.json");
  written.push(writeConfig(claude, "mcpServers", "suitecrm", serverEntry()));
  return written;
}

const isMain = Boolean(process.argv[1]?.includes("register-mcp"));
if (isMain) {
  try {
    for (const file of registerAll()) console.error(`registered ${file}`);
    console.error("Reload MCP in Cursor, VS Code, or Claude Desktop. Credentials stay in server/.env.");
  } catch (error) {
    console.error(error instanceof Error ? error.message : error);
    process.exit(1);
  }
}
