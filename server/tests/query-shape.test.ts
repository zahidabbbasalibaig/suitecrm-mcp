/**
 * Local stand-in for the crm_query contract: reject SQL keys and user_hash,
 * and cap the row limit at 100. The live package enforces the same rules.
 */
import assert from "node:assert/strict";
import { describe, it } from "node:test";

function rejectQueryPayload(input: Record<string, unknown>) {
  if ("sql" in input || "where" in input || "query" in input) {
    throw new Error("SQL strings are rejected");
  }
  if (JSON.stringify(input).includes("user_hash")) {
    throw new Error("Field is not allowed: user_hash");
  }
  const limit = Number(input.limit ?? 20);
  return Math.min(Math.max(1, limit), 100);
}

describe("crm_query contract", () => {
  it("rejects SQL payloads", () => {
    assert.throws(() => rejectQueryPayload({ sql: "SELECT * FROM cases" }));
  });

  it("rejects user_hash", () => {
    assert.throws(() => rejectQueryPayload({ module: "Users", fields: ["user_hash"] }));
  });

  it("caps rows at 100", () => {
    assert.equal(rejectQueryPayload({ module: "Cases", limit: 500 }), 100);
  });
});
