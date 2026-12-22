/** Live write-tool smoke, including dryRun. Reads .env. Do not print secrets. */
import { readFileSync } from "node:fs";

const env = Object.fromEntries(
  readFileSync(new URL("../.env", import.meta.url), "utf8")
    .split(/\r?\n/)
    .filter(Boolean)
    .map((line) => {
      const i = line.indexOf("=");
      return [line.slice(0, i), line.slice(i + 1)];
    })
);

const body = new URLSearchParams({
  grant_type: "password",
  client_id: env.SUITECRM_CLIENT_ID,
  client_secret: env.SUITECRM_CLIENT_SECRET,
  username: env.SUITECRM_USERNAME,
  password: env.SUITECRM_PASSWORD,
});
const tok = await fetch(env.SUITECRM_URL + "/Api/access_token", {
  method: "POST",
  headers: { "Content-Type": "application/x-www-form-urlencoded" },
  body,
});
const access = (await tok.json()).access_token;
const headers = { Authorization: "Bearer " + access, "Content-Type": "application/json" };

const updated = await fetch(env.SUITECRM_URL + "/Api/V8/module", {
  method: "PATCH",
  headers,
  body: JSON.stringify({
    data: { type: "Contacts", id: "f84950b4-4f6a-4059-966d-616ae2ce67fa", attributes: { title: "MCP Verify" } },
  }),
});
console.log("contact_update", updated.status, (await updated.text()).slice(0, 200).replace(/\s+/g, " "));

async function run(payload) {
  const res = await fetch(env.SUITECRM_URL + "/Api/V8/custom/suitecrm-mcp/run", {
    method: "POST",
    headers,
    body: JSON.stringify(payload),
  });
  console.log(payload.action, res.status, (await res.text()).slice(0, 280).replace(/\s+/g, " "));
}

await run({ action: "convert_lead", id: "033aeb2d-cbe7-4094-9d9b-ad993208cf91", dryRun: false });
await run({ action: "save_dropdown", name: "mcp_verify_dom", values: { "": "", yes: "Yes" }, dryRun: true });
await run({ action: "set_field_label", module: "Contacts", label: "LBL_MCP_VERIFY", value: "MCP Verify", dryRun: true });
await run({ action: "add_field", module: "Contacts", name: "mcp_verify_c", label: "MCP Verify", type: "varchar", dryRun: true });
await run({ action: "get_layout", module: "Contacts", view: "detail" });
await run({ action: "save_workflow", name: "MCP Verify Flow", status: "Inactive", flow_module: "Contacts", dryRun: true });
