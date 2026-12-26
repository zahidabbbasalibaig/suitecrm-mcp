/**
 * Default flags keep delete/admin/send off. Module allowlisting rejects
 * blocked and unknown names. SQL-looking strings are refused.
 */
import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { flags } from "../src/config.ts";
import { assertDelete, assertLink, assertModule, assertSend, rejectSql } from "../src/guards.ts";
import { rememberModules } from "../src/suitecrm.ts";

rememberModules(["Accounts", "Administration", "Zahid"]);

describe("flags and guards", () => {
  it("keeps delete and admin off by default", () => {
    assert.equal(flags.allowDelete, false);
    assert.equal(flags.allowAdmin, false);
    assert.equal(flags.allowSend, false);
    assert.equal(flags.allowRead, true);
  });

  it("discovers CRM modules and still rejects blocked or unknown names", async () => {
    await assertModule("Accounts");
    await assertModule("Zahid");
    await assert.rejects(() => assertModule("Administration"));
    await assert.rejects(() => assertModule("NotAModule"));
  });

  it("hides delete unless allowDelete", () => {
    assert.throws(() => assertDelete());
  });

  it("hides send unless allowSend", () => {
    assert.throws(() => assertSend());
  });

  it("rejects SQL-looking strings", () => {
    assert.throws(() => rejectSql("SELECT id FROM accounts WHERE 1=1;"));
    assert.doesNotThrow(() => rejectSql("%Cafe%"));
  });

  it("rejects relationship links that can change the V8 path", () => {
    assert.doesNotThrow(() => assertLink("contacts"));
    assert.throws(() => assertLink("../../../../module/Users"));
    assert.throws(() => assertLink("contacts/../accounts"));
  });
});
