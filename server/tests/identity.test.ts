/**
 * Per-user login: the default MCP bearer maps to the .env CRM user, and
 * runAs() switches crmUser() for the current call.
 */
import assert from "node:assert/strict";
import { describe, it } from "node:test";
import { identityForHeader, loadIdentities, runAs, crmUser } from "../src/identity.ts";
import { mcpToken } from "../src/config.ts";

describe("per-user identity", () => {
  it("maps the default bearer token to the env CRM user", () => {
    const identities = loadIdentities();
    assert.ok(identities.length >= 1);
    const got = identityForHeader("Bearer " + mcpToken);
    assert.equal(got?.username, identities[0].username);
    assert.equal(identityForHeader("Bearer wrong-token"), null);
  });

  it("runs CRM calls as the mapped user", () => {
    const name = runAs({ username: "jane", password: "x" }, () => crmUser().username);
    assert.equal(name, "jane");
  });
});
