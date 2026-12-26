/**
 * Each tool needs a readable title and a unique routing description.
 * Named tools keep registerTool, title, and description on consecutive lines.
 */
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { describe, it } from "node:test";

const src = readFileSync(new URL("../src/tools.ts", import.meta.url), "utf8");

describe("tool descriptions", () => {
  it("gives each tool a distinct routing description", () => {
    assert.equal(src.includes("Admin action "), false);
    assert.equal(src.includes("Zahid"), false);
    assert.equal(src.includes('title: tool'), false);

    const named = [...src.matchAll(/registerTool\("(crm_[^"]+)", \{\r?\n\s*title: "([^"]+)",\r?\n\s*description: "([^"]+)"/g)];
    const adminBlock = src.split("const adminTools")[1]?.split("for (const")[0] ?? "";
    const admin = [...adminBlock.matchAll(/\["(crm_[^"]+)", "[^"]+", .+, "([^"]+)", "([^"]+)"\],/g)];
    const coverBlock = src.split("const coverTools")[1]?.split("for (const")[0] ?? "";
    const cover = [...coverBlock.matchAll(/\["(crm_[^"]+)", "[^"]+", .+, "([^"]+)", "([^"]+)", "(read|write|send|admin)"\],/g)];
    const rows = [...named, ...admin, ...cover];

    assert.equal(named.length, 87);
    assert.equal(admin.length, 29);
    assert.equal(cover.length, 97);
    assert.equal(rows.length, 213);

    const titles = rows.map((row) => row[2]);
    const descriptions = rows.map((row) => row[3] ?? row[2]);
    assert.equal(new Set(titles).size, titles.length);
    assert.equal(new Set(descriptions).size, descriptions.length);

    for (const row of rows) {
      const name = row[1];
      const title = row[2];
      const description = row[3] ?? row[2];
      assert.notEqual(title, name, name);
      assert.ok(!title.startsWith("crm_"), title);
      assert.ok(description.length >= 80, description);
      assert.match(description, /Call this/, description);
    }

    assert.match(src, /missing, invalid, or duplicate email/);
    assert.match(src, /custom\/suitecrm_mcp/);
    assert.match(src, /Returns module actions/);
    assert.match(src, /CSV text passed in csv/);
    assert.match(src, /crm_instance_health/);
    assert.equal(src.includes("review field-level and module access"), false);
  });
});
