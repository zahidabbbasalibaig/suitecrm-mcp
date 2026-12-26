# SuiteCRM MCP

Repository: [https://github.com/zahidabbbasalibaig/suitecrm-mcp](https://github.com/zahidabbbasalibaig/suitecrm-mcp)

This project lets an MCP client such as Cursor, Claude Desktop, or Claude Code work with a SuiteCRM instance. A person asks in ordinary language. The client picks a named tool. The MCP server talks to SuiteCRM over REST V8. SuiteCRM still applies that user's ACL.

The MCP server lives outside SuiteCRM core. Job tools, structured queries, PDF, mail, attachments, health, import/export, and admin setup need the Module Loader package in `packages/`. Queries use field filters and JSON. SQL strings are rejected.

Read [SECURITY.md](SECURITY.md) before pointing this at real users or a bind other than localhost.

Administrators: follow [Admin setup](#admin-setup) to install the package, create the API login, and connect a client.

## Purpose

A SuiteCRM site already has modules, fields, roles, and ACL. This MCP is the controlled door into that site:

- The model sees tools with names and descriptions, so it can pick search, update, PDF, health, or a sales-day briefing.
- The server enforces flags, module checks, and SQL rejection in code.
- SuiteCRM still applies the logged-in user's ACL.
- Custom modules show up after they are deployed and visible to that user.

Default flags allow read, create, and update. Delete, admin, and send stay off until an operator turns them on.

The code registers 213 tools when every flag is on and the package is installed. With default flags and the package installed, 130 tools are visible.

## Real-world usage

A sales or support person talks to the assistant. The assistant calls MCP tools. The MCP server logs in as the mapped SuiteCRM user and returns CRM data. Writes can be previewed with `dryRun` before they save.

```mermaid
flowchart TD
  person[Person asks in Cursor or Claude]
  client[Cursor or Claude starts stdio, or calls HTTP /mcp]
  auth{Stdio process, or HTTP token valid and under rate limit?}
  deny[HTTP 401 or 429]
  map[Use the .env CRM user, or map the HTTP token]
  info[crm_server_info: flags and package]
  health[crm_instance_health: CRM and host health]
  ask{What did they ask?}

  find[Find a record: crm_search or crm_search_text]
  sales[Sales day: crm_sales_day]
  service[Support queue: crm_service_day]
  follow[Follow-up: crm_create_task or crm_log_call]
  convert[Convert lead: crm_convert_lead]
  pdf[Quote PDF: crm_generate_pdf]
  sendq{allowSend on?}
  preview[crm_preview_template]
  send[crm_send_email or crm_email_pdf]
  hidden[Tool stays hidden]

  acl[SuiteCRM applies that user's ACL]
  answer[Assistant answers in plain language]

  person --> client --> auth
  auth -->|No| deny
  auth -->|Yes| map --> info --> health --> ask

  ask -->|Find Cafe and its contacts| find
  ask -->|What should sales do today?| sales
  ask -->|Which cases are open?| service
  ask -->|Create a follow-up due Friday| follow
  ask -->|Convert this lead| convert
  ask -->|Generate the quote PDF| pdf
  ask -->|Email the quote| sendq

  sendq -->|No| hidden
  sendq -->|Yes| preview --> send

  find --> acl
  sales --> acl
  service --> acl
  follow --> acl
  convert --> acl
  pdf --> acl
  send --> acl
  acl --> answer
```

Typical daily paths:

| Person asks | Tools the client should use | Result |
|---|---|---|
| Is this CRM healthy? | `crm_instance_health` | Version, PHP, DB ping, disk, scheduler, ok/warning/fail |
| Find the account named Cafe and show its contacts | `crm_search`, then `crm_get_related` or `crm_account_360` | Account row plus linked contacts |
| What should sales do today? | `crm_sales_day` | Open deals, planned meetings, open tasks |
| Which support cases are waiting? | `crm_service_day` or `crm_open_cases` | Open cases, oldest or newest first |
| Create a follow-up task for this lead due Friday | `crm_create_task` with `dryRun`, then save | Task linked to the lead |
| Convert this lead and create an opportunity | `crm_convert_lead` | Account, contact, and optional opportunity |
| Generate the quote PDF | `crm_list_pdf_templates`, then `crm_generate_pdf` | PDF saved as a Document |
| Email that PDF | `crm_preview_template`, then `crm_email_pdf` when `allowSend` is on | PDF generated and mailed |
| Import a CSV the agent already has as text | `crm_import` with `dryRun`, then save | Up to 100 new records |
| Show custom-module rows whose status is in progress | `crm_list_modules`, `crm_find_fields`, `crm_search` or `crm_query` | Matching custom-module rows |

Package tools such as `crm_instance_health`, `crm_sales_day`, `crm_convert_lead`, and `crm_generate_pdf` stay hidden until the Module Loader package is installed. Delete, send, and admin tools stay hidden until their flags are on.

## Layout

```
suitecrm-mcp/
  README.md
  SECURITY.md
  server/                 MCP server
  packages/suitecrm7/     Module Loader package for SuiteCRM 7
  packages/suitecrm8/     Module Loader package for SuiteCRM 8
  packages/php/           Shared package PHP
  scripts/setup-local.php Local OAuth and mcp_api helper
```

`scripts/setup-local.php` is a local helper. Pass the SuiteCRM folder if this clone is not beside the CRM. A live CRM does not need that script.

## Admin setup

Follow these steps in order. Local CRM and live CRM use the same MCP server. `SUITECRM_URL` is the site the MCP calls.

The SuiteCRM 7 package has been run against a 7.15.3 instance. The SuiteCRM 8 package has been run against an 8.10.2 instance.

Checklist:

1. Check prerequisites and clone the repo
2. Run `npm install` in `server/`
3. Create the OAuth client, API user, and `server/.env`
4. Install the Module Loader package
5. Register the MCP with Cursor, VS Code, or Claude Desktop
6. Verify with `crm_whoami` and `crm_server_info`
7. Start the HTTP gateway when a client needs it
8. Turn flags on later, and add extra HTTP users if needed

### 1. Check prerequisites

- SuiteCRM 7 with REST V8, or SuiteCRM 8 with the legacy API
- PHP 8.2 or newer. Check with `php -v`
- Node.js 20.3 or newer. Check with `node --version`
- A SuiteCRM administrator login
- Access to the machine that will run Cursor, VS Code, Claude Desktop, or the HTTP gateway

```
git clone https://github.com/zahidabbbasalibaig/suitecrm-mcp.git
cd suitecrm-mcp
```

Create `server/.env` on this machine. Keep `server/.env` and `server/users.json` out of git.

### 2. Install Node packages

```
cd server
npm install
cd ..
```

Cursor, VS Code, and Claude Desktop start the stdio server themselves. `npm start` is for the optional HTTP gateway in step 7.

### 3. Create the API login

The MCP logs in with a password-grant OAuth2 client and a dedicated SuiteCRM user. Password grant logs in as that user, so SuiteCRM can apply that user's ACL.

Give the API user the module access the assistant needs. Turn Administrator on for that user when `allowAdmin` will be true.

#### Local CRM

On a local SuiteCRM tree, run the helper. Pass the CRM folder if this clone is not beside it:

```
php scripts/setup-local.php /path/to/SuiteCRM
```

On Windows, a typical SuiteCRM 7 path is `C:\wamp64\www\SuiteCRM-7.15.3\SuiteCRM`. On SuiteCRM 8, pass the project root or `public/legacy`. The helper writes `SUITECRM_SERIES=8` and appends `/public` to `site_url` when needed.

The helper creates V8 OAuth keys if needed, a password-grant client named `SuiteCRM MCP`, user `mcp_api`, and `server/.env`. New `mcp_api` users are regular users. If `mcp_api` already exists, the helper keeps its current admin flag and resets that user's password. Re-run the helper when you intend to replace `server/.env`.

#### Live CRM

These Admin screens are for SuiteCRM 7. On SuiteCRM 8, create a password-grant client and API user in the 8 admin UI, then fill `server/.env` the same way.

1. Open the CRM in a browser and note the site URL. REST V8 lives under `/Api`. SuiteCRM creates `Api/V8/OAuth2/private.key` and `public.key` on the first token request if those files are missing. Use OAuth2 Clients and Tokens for this setup. The Admin page named OAuth Keys is for OAuth 1 consumer keys.
2. Open Admin, then OAuth2 Clients and Tokens, then New Password Client.
3. Name the client `SuiteCRM MCP`. Enter a secret and copy it now. SuiteCRM stores a hash and shows the secret only on this form. Mark the client confidential. Save. Copy the client id from the detail view.
4. Create a dedicated user, for example `mcp_api`. Set a password. Assign roles for the modules the assistant should use.
5. Copy the example env file, then fill in the values:

Windows:

```
copy server\.env.example server\.env
```

macOS / Linux:

```
cp server/.env.example server/.env
```

```
SUITECRM_URL=https://crm.example.com
SUITECRM_SERIES=auto
SUITECRM_CLIENT_ID=
SUITECRM_CLIENT_SECRET=
SUITECRM_USERNAME=mcp_api
SUITECRM_PASSWORD=
MCP_BEARER_TOKEN=
```

Use the site URL with no trailing slash. `SUITECRM_SERIES` can be `7`, `8`, or `auto`. Put a long random value in `MCP_BEARER_TOKEN` when you will use the HTTP gateway. Stdio clients use `server/.env` and skip that token.

### 4. Install the Module Loader package

Job tools, `crm_query`, PDF, mail, attachments, health, import/export, and admin tools need this package. Search, get, create, and update still work over V8 without it.

A GitHub clone does not include the zip files. Build them, or download `suitecrm7.zip` or `suitecrm8.zip` from the [v1.2.1 release](https://github.com/zahidabbbasalibaig/suitecrm-mcp/releases/tag/v1.2.1):

```
cd server
npm run pack-packages
cd ..
```

In SuiteCRM: Admin, Module Loader, upload `packages/suitecrm7.zip` or `packages/suitecrm8.zip`. On SuiteCRM 8, install into the legacy Module Loader.

If `custom/application/Ext/Api/V8/Config/routes.php` already exists, install keeps those routes and appends the MCP include.

On a local tree you can also run:

```
php scripts/install-local-package.php /path/to/SuiteCRM
```

Confirm the package is loaded by opening:

```
https://crm.example.com/Api/V8/custom/suitecrm-mcp/health
```

That URL should return the package and SuiteCRM version. SuiteCRM 8 V8 requires an OAuth token on that path, so a browser GET can return HTTP 401 even when the package is installed. Prefer `crm_server_info` after the MCP logs in. If the route is missing, run Repair and Rebuild.

### 5. Connect Cursor, VS Code, or Claude Desktop

Stdio is the usual path. The client starts this server with `command` and `args`. SuiteCRM credentials stay in `server/.env`. Keep CRM passwords out of the MCP JSON.

From the clone:

```
cd server
npm run register
```

`npm run register` writes this clone's path into Cursor, VS Code, and Claude Desktop configs. The clone can live in any folder.

Optional check: `npm run stdio` sits idle with no output. A stdio MCP waits for the client on stdin. Press Ctrl+C to stop.

#### Cursor

1. Open Cursor Settings, then MCP, or edit the config file:
   - Windows: `%USERPROFILE%\.cursor\mcp.json`
   - macOS / Linux: `~/.cursor/mcp.json`
   - Project: `.cursor/mcp.json` in this repo
2. If you skipped `npm run register`, merge this block. Replace `/path/to/suitecrm-mcp` with the clone folder:

```json
{
  "mcpServers": {
    "suitecrm": {
      "command": "node",
      "args": ["/path/to/suitecrm-mcp/server/start.mjs"]
    }
  }
}
```

3. Save and reload MCP.
4. Check that `suitecrm` is enabled. Tools include `crm_whoami`, `crm_search`, and `crm_server_info`.

If this repo is the opened folder, `.cursor/mcp.json` can use `${workspaceFolder}/server/start.mjs`.

To turn on delete, admin, or send for a local Cursor session, add them under `env` in that MCP block, then reload. Also copy the matching values into `custom/suitecrm_mcp/flags.json` on the CRM, as in step 8.

#### VS Code

VS Code uses `servers` and `"type": "stdio"` in `.vscode/mcp.json`:

```json
{
  "servers": {
    "suitecrm": {
      "type": "stdio",
      "command": "node",
      "args": ["/path/to/suitecrm-mcp/server/start.mjs"]
    }
  }
}
```

#### Claude Desktop

Edit `claude_desktop_config.json`:

- Windows: `%APPDATA%\Claude\claude_desktop_config.json`
- macOS: `~/Library/Application Support/Claude/claude_desktop_config.json`

Use the same `mcpServers` block as Cursor. Restart Claude Desktop after saving.

If `node` is not found, set `command` to the full path from `where node` or `which node`.

### 6. Verify the connection

Reload MCP, then ask:

```
Call crm_whoami, crm_server_info, and crm_instance_health.
```

You should see the SuiteCRM user from `server/.env`, the current flags, and whether the package is installed. `crm_instance_health` needs the package.

If the client reports that required SuiteCRM values are missing, fill in `server/.env`. If login fails, check `SUITECRM_URL`, the password-grant client, and the API user password.

### 7. Optional HTTP gateway

Use this when a client cannot spawn a process, or when several people share one HTTP gateway with per-user bearer tokens.

```
cd server
npm start
```

The HTTP server listens on `http://127.0.0.1:3100/mcp`. Restart it after you change `server/config.json` or the allow flags in `.env`.

Point the client at that URL and send the bearer token:

```json
{
  "mcpServers": {
    "suitecrm": {
      "url": "http://127.0.0.1:3100/mcp",
      "headers": {
        "Authorization": "Bearer YOUR_MCP_BEARER_TOKEN"
      }
    }
  }
}
```

Paste `MCP_BEARER_TOKEN` from `server/.env`. The SuiteCRM OAuth access token stays on the MCP server. A request with a missing or wrong token gets HTTP 401.

Leave the bind on `127.0.0.1`. A public bind needs a separate security review. See [SECURITY.md](SECURITY.md).

### 8. Flags, extra users, and later changes

Default flags allow read, create, and update. Turn delete, admin, and send on in `server/config.json`, or with `ALLOW_DELETE`, `ALLOW_ADMIN`, and `ALLOW_SEND`.

The package also reads `custom/suitecrm_mcp/flags.json` on the CRM. After you change MCP flags, copy the same read, create, update, delete, admin, and send values into that file. Restart the MCP after a flag change.

Admin tools need `allowAdmin`, the package, and an administrator API user. Send tools need `allowSend`, the package, and working SuiteCRM mail.

Stdio logs in as `SUITECRM_USERNAME` from `server/.env`. The default HTTP token uses that same user.

To let another person use their own SuiteCRM ACL on the HTTP gateway:

1. Copy `server/users.json.example` to `server/users.json`.
2. Give that person a separate MCP bearer token.
3. Map the token to their SuiteCRM username and password.

Each MCP token maps to one SuiteCRM login. `users.json` is read on each request. It stores CRM passwords in plain text, which fits a small trusted setup. See [SECURITY.md](SECURITY.md).
## Features

Every feature below is in this repo. Each row names the feature and the job it does.

### Server and access

| Feature | Purpose |
|---|---|
| Stdio MCP | Lets Cursor, VS Code, and Claude Desktop spawn the server with `command` and `args`, the same way as other local MCP servers. |
| `npm run register` | Writes this clone's stdio paths into Cursor, VS Code, and Claude Desktop configs. |
| Streamable HTTP MCP on `/mcp` | Optional shared gateway. Default bind is `http://127.0.0.1:3100/mcp`. |
| Bearer token | Every HTTP `/mcp` request must send `Authorization: Bearer ...`. A missing or wrong token gets HTTP 401. Stdio does not use this header. |
| Password-grant OAuth | The MCP server logs in to SuiteCRM as the mapped CRM user. The SuiteCRM access token stays on the MCP server. |
| Per-user identity (`users.json`) | Maps extra MCP tokens to other SuiteCRM usernames so each person uses their own ACL. |
| Per-user OAuth session and module cache | Keeps one CRM user's token and module list from leaking into another user's calls. |
| Rate limit | Caps calls per MCP token per minute. Default is 120. Over the cap returns HTTP 429. |
| Audit log | Appends one JSON line per tool call to `server/logs/audit.log`: time, tool, CRM username, success. Arguments and field values stay out of the log. |
| `dryRun` on writes | Returns the planned create, update, delete, link, or send and does not save. |
| SQL rejection | Rejects SQL, JDBC, and v4.1 `WHERE` strings. Search and `crm_query` take field filters. |
| Module allowlist | Discovers modules from V8 `/meta/modules` and, with the package, from modules hidden from V8 tabs. Unknown and blocked admin modules are refused. |
| Sensitive field drop | Hides password, hash, secret, token, and SMTP-looking fields from tool results. |
| Package health check | Detects `/Api/V8/custom/suitecrm-mcp/health`. Package tools stay hidden until that succeeds. |
| Instance health | `crm_instance_health` pings the database and returns SuiteCRM version, PHP limits, writable folders, free disk, and scheduler last run. |
| Localhost bind | Default host is `127.0.0.1`. Change it only after a separate security review. |
| SuiteCRM 7 and 8 | Series `auto` tries SuiteCRM 7, then SuiteCRM 8 legacy API. |

### Flags

`server/config.json` and matching environment variables:

| Flag | Default | Purpose |
|---|---|---|
| `allowRead` | true | Search, get, reports, calendar, health, whoami, and other read tools |
| `allowCreate` | true | Create, activities, bulk create, import, PDF generate |
| `allowUpdate` | true | Update, link, assign, convert, attachment upload |
| `allowDelete` | false | `crm_delete` |
| `allowAdmin` | false | SMTP, layouts, workflows, schedulers, users, roles, repair, backups, and the other admin tools |
| `allowSend` | false | `crm_send_email`, `crm_email_pdf`, `crm_send_invites`, and `crm_queue_campaign` |
| `rateLimitPerMinute` | 120 | Calls per MCP token per minute |
| `pageSize` | 20 | Default list size when a tool omits `limit` |
| `maxPageSize` | 100 | Hard cap on list size |
| `host` / `port` | `127.0.0.1` / `3100` | Where the MCP HTTP server listens |

Environment overrides: `ALLOW_READ`, `ALLOW_CREATE`, `ALLOW_UPDATE`, `ALLOW_DELETE`, `ALLOW_ADMIN`, `ALLOW_SEND`, `MCP_RATE_LIMIT`, `MCP_HOST`, `MCP_PORT`.

Admin tools also need the package installed and an admin API user. Send tools need the package and working SuiteCRM mail. Restart the MCP after changing flags.

### Package, scripts, and client helpers

| Feature | Purpose |
|---|---|
| `packages/suitecrm7.zip` | Module Loader package that adds custom V8 routes on SuiteCRM 7 |
| `packages/suitecrm8.zip` | Same package for SuiteCRM 8 legacy Module Loader |
| Custom V8 routes `/Api/V8/custom/suitecrm-mcp/` | Health check plus authenticated `run` actions for query, jobs, PDF, mail, files, health, and admin |
| `scripts/setup-local.php` | Creates OAuth keys if needed, a password-grant client named `SuiteCRM MCP`, user `mcp_api`, and `server/.env` |
| `npm run pack-packages` | Builds the two Module Loader zips from `packages/` |
| `npm test` | Checks tool descriptions, query shape, guards, identity, stdio, and register |
| `npm run register` | Writes this clone's paths into Cursor, VS Code, and Claude Desktop MCP configs |
| Resource `suitecrm://modules` | Returns the module list for clients that read MCP resources |
| Prompt `inspect_module` | Asks the client to list fields on one module, then search a few records |
| Prompt `pipeline_review` | Asks the client to review open opportunities and what needs attention |

Without the package, V8 record tools still work: search, get, create, update, activities, pipeline. These stay hidden until the package is installed: job tools, `crm_query`, `crm_instance_health`, convert lead, quote to invoice, PDF, note attachments, email preview and send, import/export, and admin tools.

### Read tools, always when `allowRead` is on

These work without the package.

| Tool | Purpose |
|---|---|
| `crm_server_info` | Call first if a tool may be hidden. Returns SuiteCRM series, whether the package is installed, and which flags are on. |
| `crm_whoami` | Returns the SuiteCRM API user this MCP is logged in as, so the client knows whose ACL applies. |
| `crm_list_modules` | Lists SuiteCRM modules this API user can use, including custom modules. Call this when the module name is unclear. |
| `crm_get_fields` | Lists every field and type on one module before search, create, or update. |
| `crm_find_fields` | Finds field names on one module that contain a substring, such as `email` or `status`. |
| `crm_get_dropdowns` | Reads allowed values for one enum field, such as `Opportunities.sales_stage`, before writing a dropdown value. |
| `crm_list_users` | Lists SuiteCRM users as id, name, and user_name so a record can be assigned. Does not create or edit users. |
| `crm_search` | Searches one module with field filters, for example Accounts named like Cafe. |
| `crm_search_text` | Finds records by a name fragment across modules. Default modules: Accounts, Contacts, Leads, Opportunities, Cases. |
| `crm_get` | Fetches one record by module and id. |
| `crm_get_many` | Fetches up to 50 records from one module when the ids are already known. |
| `crm_count` | Returns how many records a module has, optionally with the same filters as `crm_search`. |
| `crm_find_by_email` | Finds Contacts or Leads whose `email1` equals an address. |
| `crm_get_related` | Lists records linked to one parent, such as an Account's contacts. |
| `crm_relationship_counts` | Counts related records for up to 10 links on one parent. |
| `crm_get_recent` | Lists recently modified records in one module, newest first. |
| `crm_upcoming_activities` | Lists planned meetings, planned calls, and tasks that are not Completed. |
| `crm_calendar` | Lists meetings, calls, and tasks whose dates fall between `start` and `end`. |
| `crm_record_activities` | Lists calls, meetings, tasks, and notes linked to one parent record. |
| `crm_list_case_updates` | Lists AOP case-update rows for one Case id. |
| `crm_pipeline` | Lists opportunities whose `sales_stage` is not Closed Lost, highest amount first. |
| `crm_open_cases` | Lists cases whose state is not Closed, newest first. |
| `crm_overview` | Returns record counts for Accounts, Contacts, Leads, Opportunities, and Cases. |
| `crm_breakdown` | Counts fetched rows of one module by one field. Uses up to 100 rows. |
| `crm_compare_records` | Fetches two records from the same module side by side. |
| `crm_find_duplicates` | Finds records in one module where a field equals a value. Exact match. |
| `crm_list_reports` | Lists saved SuiteCRM reports with ids. With the package, listing applies report ACL. |

### Package read tools

These need the package and `allowRead`.

| Tool | Purpose |
|---|---|
| `crm_instance_health` | SuiteCRM version, PHP limits, database ping, writable folders, free disk, scheduler last run, and ok/warning/fail. |
| `crm_query` | Read-only JSON query on one module: nested `and` / `or` filters, one relationship hop, `groupBy`, and aggregations. Max 100 rows. |
| `crm_account_360` | For one Account id, returns the account plus contacts, opportunities, cases, meetings, and tasks. |
| `crm_sales_day` | Sales briefing: opportunities not Closed Lost, planned meetings, and tasks not Completed. |
| `crm_service_day` | Lists cases whose state is not Closed, oldest entered first. |
| `crm_followup_queue` | Lists unconverted leads and contacts sorted by `date_modified`. |
| `crm_stale_leads` | Lists leads not Converted whose `date_modified` is older than N days. Default 14. |
| `crm_case_aging` | Lists cases whose state is not Closed and `date_entered` is older than N days. Default 7. |
| `crm_run_report` | Runs one saved SuiteCRM report by id and returns rows. |
| `crm_get_note_attachment` | Downloads the file on one Notes record as base64. Max 2 MB. |
| `crm_preview_template` | Fills an email template or raw subject and body. Does not send. |
| `crm_list_relationships` | Lists link names on one module. |
| `crm_list_email_templates` | Lists email templates with ids and subjects. |
| `crm_list_pdf_templates` | Lists PDF templates with ids and module type. |
| `crm_list_line_items` | Lists product lines on a Quote, Invoice, or Contract. |
| `crm_get_document` | Downloads a Documents file as base64. Max 2 MB. |
| `crm_export` | Exports up to 100 rows of one module as CSV text. |
| `crm_list_invitees` | Lists users, contacts, and leads invited to a Meeting or Call. |
| `crm_list_emails` | Lists recent Emails, optionally for one parent record. |
| `crm_list_alerts` | Lists SuiteCRM alerts for the logged-in user. |
| `crm_list_favorites` | Lists records the logged-in user has starred. |
| `crm_list_security_groups` | Lists Security Suite groups with ids. |
| `crm_list_campaign_log` | Lists campaign log rows for one Campaign id. |
| `crm_audit_history` | Reads field-level change history for one record. |
| `crm_record_footprint` | Returns one record plus related records across its links. |
| `crm_list_saved_searches` / `crm_get_saved_search` / `crm_run_saved_search` | List, read, or run the current user's saved searches. |
| `crm_fuzzy_duplicates` | Finds likely duplicates by normalized name, email, or phone. |
| `crm_user_calendar` / `crm_team_availability` | One user's calendar, or busy times for several users. |
| `crm_list_document_revisions` | Lists revisions for one Documents record. |
| `crm_list_surveys` / `crm_get_survey` / `crm_list_survey_responses` | Survey setup and answers. |
| `crm_sla_breaches` | Open Cases older than N hours. Default 24. |
| `crm_overdue_invoices` | Unpaid invoices whose due date is before today. |
| `crm_contract_renewals` | Contracts ending within N days. Default 30. |
| `crm_stalled_deals` / `crm_lost_deals` / `crm_forecast_changes` | Stalled deals, Closed Lost deals, and recent forecast field changes. |
| `crm_deal_briefing` / `crm_meeting_briefing` | One opportunity or meeting with related records. |
| `crm_missing_correspondence` / `crm_activity_coverage` | Records with no recent email, call, meeting, note, or other activity. |
| `crm_incomplete_records` / `crm_validate_emails` / `crm_orphan_records` / `crm_quality_scorecard` | Missing fields, bad emails, orphan links, and a quality score. |
| `crm_support_workload` | Open Cases counted by assigned user. |
| `crm_project_progress` / `crm_project_portfolio` | One project's tasks, or the project list. |
| `crm_campaign_response` / `crm_campaign_readiness` | Campaign log activity, and whether a campaign can launch. |
| `crm_event_attendance` | Contacts, leads, and prospects linked to one FP event. |
| `crm_export_report` | Runs a saved report and returns CSV text. |
| `crm_list_drafts` | Email drafts this user can see. |
| `crm_kb_search` | Knowledge Base articles matching text. |
| `crm_product_margins` | Products with price, cost, and margin. |
| `crm_reconcile_list` | Matches an external list of values against one CRM field. |

### Create tools, default on

| Tool | Purpose |
|---|---|
| `crm_create` | Creates a record in one module from field attributes. |
| `crm_log_call` | Creates a Call marked Held, outbound, starting now. Optional parent link. |
| `crm_schedule_meeting` | Creates a Meeting marked Planned. Requires name and `date_start`. |
| `crm_create_task` | Creates a Task marked Not Started. |
| `crm_create_note` | Creates a Note, optionally linked to a parent record. |
| `crm_duplicate_record` | Copies one record in the same module. Does not copy related records. |
| `crm_bulk_upsert` | Creates or updates up to 100 records in one module. Visible if create or update is on. |
| `crm_generate_pdf` | Renders a PDF for Quotes, Invoices, Contracts, Accounts, Contacts, or Leads and saves a Document. Needs the package. |
| `crm_import` | Creates up to 100 records from CSV text. First row must be SuiteCRM field names. Needs the package. |
| `crm_save_report` | Creates or updates a saved report. Needs the package. |

### Update tools, default on

| Tool | Purpose |
|---|---|
| `crm_update` | Patches fields on an existing record by module and id. |
| `crm_link` / `crm_unlink` | Relates or unrelates two existing records. |
| `crm_assign` | Sets `assigned_user_id` on one record. |
| `crm_close_task` | Marks one Task Completed by id. |
| `crm_update_opportunity_stage` | Sets `sales_stage` on one Opportunity. |
| `crm_add_case_update` / `crm_close_case` | Adds a case note, or closes the case. |
| `crm_convert_lead` | Converts a Lead into an Account and Contact, and optionally an Opportunity. Needs the package. |
| `crm_quote_to_invoice` / `crm_quote_to_contract` | Converts one AOS quote into an invoice or contract. Needs the package. |
| `crm_set_note_attachment` | Uploads a base64 file onto an existing Notes record. Max 2 MB. |
| `crm_save_line_items` | Replaces product lines on a Quote, Invoice, or Contract. |
| `crm_set_document` | Uploads a base64 file as a Document. Max 2 MB. |
| `crm_mass_update` | Sets the same fields on up to 100 records. |
| `crm_merge_records` | Merges duplicates into a primary id and deletes the others. |
| `crm_convert_target` | Converts a Prospect into a Contact. |
| `crm_add_to_target_list` / `crm_add_campaign_list` / `crm_add_report_to_target_list` | Campaign list membership. |
| `crm_add_invitee` / `crm_reschedule` | Meeting or call invitees, or a new start time. |
| `crm_mark_alert_read` / `crm_set_favorite` | Marks an alert read, or stars a record. |
| `crm_add_to_security_group` | Adds one record to a Security Suite group. |
| `crm_save_saved_search` | Creates or updates a saved search. |
| `crm_save_survey` / `crm_save_survey_question` | Creates or updates a survey or question. |
| `crm_archive_records` | Sets an archive or inactive field. Does not delete. |
| `crm_create_recurring_tasks` | Creates a series of Tasks spaced by `interval_days`. |
| `crm_restore_links` | Fills a missing relate id from an existing relationship. |
| `crm_share_document` | Links a Document to a related record. Does not email the file. |
| `crm_propose_cleanup` | Proposes or applies phone, email, or name cleanup. |

### Off until the matching flag is on

| Tool | Flag | Purpose |
|---|---|---|
| `crm_delete` | `allowDelete` | Deletes one record by module and id. |
| `crm_send_email` | `allowSend` | Sends email through system SMTP or `outbound_account_id`. Needs the package. |
| `crm_email_pdf` | `allowSend` and `allowCreate` | Generates a PDF, saves it as a Document, and emails it. Needs the package. |
| `crm_send_invites` | `allowSend` | Sends meeting or call invitations. Needs the package. |
| `crm_queue_campaign` | `allowSend` | Queues a campaign's marketing emails for scheduler delivery. Needs the package. |

### Admin tools

These need the package, `allowAdmin`, and an admin API user. There are 78 admin tools.

| Tool | Purpose |
|---|---|
| `crm_save_email_template` / `crm_save_pdf_template` | Create or update email or PDF templates. |
| `crm_save_user` | Create or update a SuiteCRM user. Password is write-only. |
| `crm_list_roles` / `crm_save_role` / `crm_assign_role` | List, create, or assign ACL roles. |
| `crm_get_role_permissions` / `crm_save_role_permissions` | Read or set module action access on a role. |
| `crm_get_smtp` / `crm_set_smtp` | Read or change system SMTP. Password is write-only. |
| `crm_list_inbound_mailboxes` / `crm_save_inbound_mailbox` | Inbound mailbox setup. |
| `crm_list_outbound_accounts` / `crm_save_outbound_account` | Outbound email accounts. |
| `crm_list_dropdowns` / `crm_save_dropdown` / `crm_save_dependent_dropdown` | Dropdown lists and parent-child maps. |
| `crm_set_field_label` / `crm_add_field` / `crm_update_field` | Field labels, new custom fields, and field flags. |
| `crm_get_layout` / `crm_save_layout` | List, edit, detail, or search layouts. |
| `crm_get_subpanel` / `crm_save_subpanel` | Subpanel setup. |
| `crm_rename_module` / `crm_configure_tabs` | Module display label and top tabs. Does not create a module. |
| `crm_save_relationship` | Relate two existing modules. Does not create modules. |
| `crm_save_detail_button` | Add a Detail View button. |
| `crm_list_workflows` / `crm_get_workflow` / `crm_save_workflow` / `crm_save_workflow_full` | Workflows, including conditions and actions. |
| `crm_list_schedulers` / `crm_save_scheduler` / `crm_create_scheduler` / `crm_list_scheduler_jobs` | Scheduler jobs and recent `job_queue` rows. |
| `crm_list_currencies` / `crm_save_currency` | Currencies and rates. |
| `crm_get_locale` / `crm_set_locale` | Language, date format, time format, currency. |
| `crm_get_business_hours` / `crm_set_business_hours` | Business hours. |
| `crm_studio_impact` / `crm_field_dependencies` | Custom fields, files, hooks, and field dependencies. |
| `crm_list_logic_hooks` / `crm_save_logic_hook` / `crm_remove_logic_hook` / `crm_troubleshoot_logic_hook` / `crm_package_logic_hook` | Logic Hook list, deploy, remove, and check. Saving a hook writes PHP. |
| `crm_get_password_settings` / `crm_set_password_settings` | Password policy. |
| `crm_save_security_group` / `crm_add_user_to_security_group` / `crm_visibility_audit` | Security groups and record visibility. |
| `crm_get_system_settings` / `crm_set_system_settings` | Theme, language, list page size. |
| `crm_get_calendar_sync` / `crm_set_calendar_sync` | Calendar sync preferences. |
| `crm_list_connectors` / `crm_list_oauth_clients` | Connector sources and OAuth2 clients without secrets. |
| `crm_list_user_status` | Users with status, admin flag, and last tracker activity. |
| `crm_scheduler_health` / `crm_read_logs` / `crm_incident_summary` | Scheduler health, redacted logs, and a combined incident summary. |
| `crm_app_config` / `crm_upgrade_assessment` / `crm_storage_usage` | Version, PHP, DB name, writable folders, upgrade checks, folder sizes. |
| `crm_list_extensions` / `crm_custom_code_registry` / `crm_config_snapshot` | Installed packages, custom PHP, and a config snapshot. |
| `crm_repair_rebuild` | Preview or run Repair and Rebuild. Needs `execute` true after the preview. |
| `crm_list_backups` / `crm_create_backup` | Custom-folder backup zips. Does not dump the database. |
| `crm_deployment_plan` | Custom code, snapshot, backups, and deploy steps. |
| `crm_list_dashlets` / `crm_save_dashboard` / `crm_add_dashlet` | Home dashlets. |
| `crm_schedule_report` | Scheduled report email job. |

## How to use it

Ask in plain language. The client should call `crm_server_info` when a tool might be hidden, `crm_instance_health` when the CRM or host may be unhealthy, then use the matching tool.

Useful starting tools:

| Ask | Tool |
|---|---|
| What is connected, which flags are on | `crm_server_info` |
| Is SuiteCRM, PHP, the database, disk, or scheduler healthy | `crm_instance_health` |
| Which CRM user is this | `crm_whoami` |
| Which modules exist | `crm_list_modules` |
| Field names on a module | `crm_get_fields` or `crm_find_fields` |
| Search one module | `crm_search` |
| Search by name across modules | `crm_search_text` |
| Totals, group by, one related hop | `crm_query` |
| One record | `crm_get` |
| Pipeline or open cases | `crm_pipeline`, `crm_open_cases` |
| Sales or service briefing | `crm_sales_day`, `crm_service_day` |

## Modules

The MCP discovers modules from SuiteCRM V8 `/meta/modules` for the current API user. With the package installed, it also adds modules that V8 tabs hide, if that user can list or view them. A custom module appears after it is deployed and that user can see it. `crm_list_modules` shows the current list.

These names stay blocked for generic record tools: Administration, ACL, ACLActions, ACLRoles, Configurator, OAuth2Clients, OAuth2Tokens, OAuthKeys, OAuthTokens, UpgradeWizard, ModuleBuilder, Studio, Dropdown, DynamicFields, SchedulersJobs, Trackers, UserPreferences, EAPM, Users, Employees.

`crm_list_users` can still return id, name, and user_name so a record can be assigned. User create and edit go through `crm_save_user` when admin is on.

Module Builder stays blocked. Deploy a custom module first, then use it through the discovered module list.

## Querying without SQL

Use `crm_search`, job tools, saved reports, or `crm_query` with JSON filters.

`crm_search` filters look like:

```json
{ "name": { "like": "%Cafe%" }, "account_type": { "eq": "Customer" } }
```

`crm_query` accepts a module, fields, nested `and` / `or` filters, one relationship hop, `groupBy`, and aggregations (`count`, `sum`, `avg`, `min`, `max`). It is read-only, honors ACL, keeps `deleted = 0`, drops sensitive fields, and caps results at 100 rows. Filter depth max is 3.

SQL, JDBC, and v4.1 `WHERE` strings are rejected. See [SECURITY.md](SECURITY.md).

## Import, export, calendar, and attachments

`crm_import` takes CSV text in `csv`. The first row must be SuiteCRM field names such as `name,email1`. File paths are rejected. Import creates up to 100 records and ignores an `id` column.

`crm_export` returns up to 100 rows as CSV text.

`crm_calendar` needs `start` and `end` datetime strings. It returns meetings, calls, and tasks in that window.

Note attachments and Documents need the package. Download and upload are capped at 2 MB. Upload uses base64 and rejects extensions listed in SuiteCRM `upload_badext`.

## Campaigns

Campaign setup uses several tools. Create the Campaign and ProspectLists with `crm_create`, add members with `crm_add_to_target_list`, attach the list with `crm_add_campaign_list`, check `crm_campaign_readiness`, then `crm_queue_campaign` when send is on.

## MCP Registry

Listed on the [official MCP Registry](https://registry.modelcontextprotocol.io/) as `io.github.zahidabbbasalibaig/suitecrm-mcp`.

The registry entry points at the GitHub release `.mcpb` bundle for version 1.2.1. Clone install with `npm run register` still works. The same release also carries `suitecrm7.zip` and `suitecrm8.zip`.

## Tests

```
cd suitecrm-mcp/server
npm test
```

Run that after changing tools, auth, flags, the stdio entry, or register. The description test checks that every tool has a unique routing description of at least 80 characters. The stdio test starts `start.mjs` from a temporary folder and checks `initialize` plus `tools/list`.

## Limits

- SuiteCRM 8 V8 hides some modules such as ProjectTask. With the package installed, search, get, and field tools fall back to package reads.
- Module Builder stays blocked. Use modules that already exist on the CRM.
- Import and export are capped at 100 rows. Import is create-only CSV text.
- PDF generation covers Quotes, Invoices, Contracts, Accounts, Contacts, and Leads.
- Backup zips the `custom` folder. Database dump and restore stay outside this MCP.
- `users.json` stores CRM passwords in plain text.
- Sessions and rate-limit counters live in process memory. A restart clears them.
- Stdio uses the `.env` SuiteCRM user. Per-user `users.json` mapping is for the HTTP gateway.
- The default HTTP bind is localhost.
- Have a developer review auth before real users, real data, or a public bind.
