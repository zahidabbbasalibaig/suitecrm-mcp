/** Live job-tool smoke. Reads .env. Do not print secrets. */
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

async function v8(path) {
  const res = await fetch(env.SUITECRM_URL + "/Api/V8" + path, { headers });
  return res.json();
}
async function run(payload) {
  const res = await fetch(env.SUITECRM_URL + "/Api/V8/custom/suitecrm-mcp/run", {
    method: "POST",
    headers,
    body: JSON.stringify(payload),
  });
  const text = await res.text();
  console.log(payload.action, res.status, text.slice(0, 350).replace(/\s+/g, " "));
  return text;
}

const leads = await v8("/module/Leads?page[size]=1&filter[status][neq]=Converted");
const leadId = leads.data?.[0]?.id;
console.log("lead", leadId, leads.data?.[0]?.attributes?.last_name);
if (leadId) await run({ action: "convert_lead", id: leadId, dryRun: true });

const created = await fetch(env.SUITECRM_URL + "/Api/V8/module", {
  method: "POST",
  headers,
  body: JSON.stringify({
    data: {
      type: "AOS_Quotes",
      attributes: { name: "MCP Verify Quote", billing_account_id: "", stage: "Draft", total_amount: 10 },
    },
  }),
});
const quoteJson = await created.json();
const quoteId = quoteJson.data?.id;
console.log("quote_create", created.status, quoteId || JSON.stringify(quoteJson).slice(0, 250));
if (quoteId) {
  await run({ action: "quote_to_invoice", id: quoteId, dryRun: true });
  await run({ action: "quote_to_invoice", id: quoteId, dryRun: false });
}

await run({ action: "save_email_template", name: "MCP Verify Template", subject: "Hello", body: "Test", dryRun: true });
await run({ action: "get_smtp" });
await run({ action: "list_schedulers" });
