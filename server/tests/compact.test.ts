/**
 * Compact list rows drop empty stubs and decode stored apostrophes.
 * One check is enough: if this fails, search payloads go back to being unreadable.
 */
import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { compactRecord } from "../src/suitecrm.ts";

describe("compact records", () => {
  it("keeps useful fields and decodes names", () => {
    const row = compactRecord({
      id: "1",
      name: "TJ O&#039;Rourke Inc",
      description: "",
      contacts: "",
      assigned_user_link: "",
      billing_address_city: "Austin",
    });
    assert.equal(row.name, "TJ O'Rourke Inc");
    assert.equal(row.billing_address_city, "Austin");
    assert.equal("description" in row, false);
    assert.equal("contacts" in row, false);
  });
});
