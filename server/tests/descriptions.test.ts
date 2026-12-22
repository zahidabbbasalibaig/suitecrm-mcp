/**
 * Each tool description must stay unique and long enough for routing.
 * The regex expects registerTool, title, and description on consecutive
 * lines. Do not insert comments between those three lines.
 */
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { describe, it } from "node:test";

const src = readFileSync(new URL("../src/tools.ts", import.meta.url), "utf8");

describe("tool descriptions", () => {
  it("gives each tool a distinct routing description", () => {
    assert.equal(src.includes("Admin action "), false);
    const named = [...src.matchAll(/registerTool\("(crm_[^"]+)", \{\r?\n\s*title: "[^"]+",\r?\n\s*description: "([^"]+)"/g)];
    const adminBlock = src.split("const adminTools")[1]?.split("for (const")[0] ?? "";
    const admin = [...adminBlock.matchAll(/\["(crm_[^"]+)", "[^"]+", .+, "([^"]+)"\],/g)];
    const rows = [...named, ...admin];
    assert.equal(named.length, 59);
    assert.equal(admin.length, 28);
    const descriptions = rows.map((row) => row[2]);
    assert.equal(new Set(descriptions).size, descriptions.length);
    for (const text of descriptions) assert.ok(text.length >= 50, text);
  });
});
