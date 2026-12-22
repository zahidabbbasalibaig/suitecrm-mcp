/** Live admin-save smoke. Needs allowAdmin. Reads .env. Do not print secrets. */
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
const res = await fetch(env.SUITECRM_URL + "/Api/V8/custom/suitecrm-mcp/run", {
  method: "POST",
  headers: { Authorization: "Bearer " + access, "Content-Type": "application/json" },
  body: JSON.stringify({
    action: "save_email_template",
    name: "MCP Verify Template",
    subject: "Hello",
    body: "Test",
    dryRun: false,
  }),
});
console.log(res.status, (await res.text()).slice(0, 300));
