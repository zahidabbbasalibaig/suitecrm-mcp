/** Live package smoke: health and package tools. Reads .env. Do not print secrets. */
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
const headers = { Authorization: "Bearer " + access, "Content-Type": "application/json", Accept: "application/json" };

const query = await fetch(env.SUITECRM_URL + "/Api/V8/custom/suitecrm-mcp/run", {
  method: "POST",
  headers,
  body: JSON.stringify({
    action: "query",
    module: "Cases",
    fields: ["name", "status", "assigned_user_name"],
    filter: { field: "state", op: "neq", value: "Closed" },
    groupBy: ["assigned_user_name"],
    aggregate: [{ fn: "count", as: "open_cases" }],
    limit: 20,
  }),
});
console.log("query_status", query.status);
console.log((await query.text()).slice(0, 800));

const accounts = await fetch(env.SUITECRM_URL + "/Api/V8/module/Accounts?page[size]=1", { headers });
const accountJson = await accounts.json();
console.log("account_id", accountJson.data?.[0]?.id, accountJson.data?.[0]?.attributes?.name);

const hash = await fetch(env.SUITECRM_URL + "/Api/V8/custom/suitecrm-mcp/run", {
  method: "POST",
  headers,
  body: JSON.stringify({ action: "query", module: "Users", fields: ["user_hash"] }),
});
console.log("user_hash_status", hash.status, (await hash.text()).slice(0, 300));
