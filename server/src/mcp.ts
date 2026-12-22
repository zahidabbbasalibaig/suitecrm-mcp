/**
 * Shared MCP server factory. HTTP and stdio both register the same tools.
 */
import { McpServer } from "@modelcontextprotocol/server";
import { registerTools } from "./tools.ts";

/** Fresh MCP server. Tools honor the current flags and package health. */
export function createServer(): McpServer {
  const server = new McpServer({ name: "suitecrm-mcp-server", version: "1.0.0" });
  registerTools(server);
  return server;
}
