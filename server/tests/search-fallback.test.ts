/**
 * crm_search filters must map onto the package query filter when V8 hides a module.
 */
import assert from "node:assert/strict";
import { describe, it } from "node:test";

function queryFilter(filters: Record<string, Record<string, string>>): Record<string, unknown> | undefined {
  const parts: Array<Record<string, unknown>> = [];
  for (const [field, expr] of Object.entries(filters)) {
    for (const [op, value] of Object.entries(expr)) parts.push({ field, op, value });
  }
  if (parts.length === 0) return undefined;
  if (parts.length === 1) return parts[0];
  return { and: parts };
}

describe("package search fallback filters", () => {
  it("returns undefined for an empty filter", () => {
    assert.equal(queryFilter({}), undefined);
  });

  it("keeps a single field filter flat", () => {
    assert.deepEqual(queryFilter({ name: { like: "%Cafe%" } }), { field: "name", op: "like", value: "%Cafe%" });
  });

  it("joins two fields with and", () => {
    assert.deepEqual(queryFilter({ name: { like: "%A%" }, status: { eq: "Open" } }), {
      and: [
        { field: "name", op: "like", value: "%A%" },
        { field: "status", op: "eq", value: "Open" },
      ],
    });
  });
});
