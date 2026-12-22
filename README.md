# SuiteCRM MCP

Repository: [https://github.com/zahidabbbasalibaig/suitecrm-mcp](https://github.com/zahidabbbasalibaig/suitecrm-mcp)

This project lets an MCP client such as Cursor, Claude Desktop, or Claude Code work with a SuiteCRM instance. A person asks in ordinary language. The client picks a named tool. The MCP server talks to SuiteCRM over REST V8. SuiteCRM still applies that user's ACL.

The MCP server lives outside SuiteCRM core. Job tools, structured queries, PDF, mail, attachments, and admin setup need the Module Loader package in `packages/`. Queries use field filters and JSON. SQL strings are rejected.

Read [SECURITY.md](SECURITY.md) before pointing this at real users or a bind other than localhost.

## Purpose

A SuiteCRM site already has modules, fields, roles, and ACL. This MCP is the controlled door into that site:

- The model sees tools with names and descriptions, so it can pick search, update, PDF, or a sales-day briefing.
- The server enforces flags, module checks, and SQL rejection in code.
- SuiteCRM still applies the logged-in user's ACL.
- Custom modules show up after they are deployed and visible to that user.

Default flags allow read, create, and update. Delete, admin, and send stay off until an operator turns them on.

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
  auth -->|Yes| map --> info --> ask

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
| Find the account named Cafe and show its contacts | `crm_search`, then `crm_get_related` or `crm_account_360` | Account row plus linked contacts |
| What should sales do today? | `crm_sales_day` | Open deals, planned meetings, open tasks |
| Which support cases are waiting? | `crm_service_day` or `crm_open_cases` | Open cases, oldest or newest first |
| Create a follow-up task for this lead due Friday | `crm_create_task` with `dryRun`, then save | Task linked to the lead |
| Convert this lead and create an opportunity | `crm_convert_lead` | Account, contact, and optional opportunity |
| Generate the quote PDF | `crm_list_pdf_templates` if admin is on, then `crm_generate_pdf` | PDF saved as a Document |
| Email that PDF | `crm_preview_template`, then `crm_email_pdf` when `allowSend` is on | PDF generated and mailed |
| Show Zahid records whose status is in progress | `crm_list_modules`, `crm_find_fields`, `crm_search` or `crm_query` | Matching custom-module rows |

Package tools such as `crm_sales_day`, `crm_convert_lead`, and `crm_generate_pdf` stay hidden until the Module Loader package is installed. Delete, send, and admin tools stay hidden until their flags are on.

## What you need

- SuiteCRM 7 with REST V8 enabled, or SuiteCRM 8 with the legacy API available
- PHP 8.2 or newer for the setup script and the package
- Node.js 20.3 or newer
- An OAuth2 password-grant client in SuiteCRM
- A dedicated SuiteCRM API user

The MCP talks to SuiteCRM over HTTP. `SUITECRM_URL` can be a local site or a live site. The SuiteCRM 7 package has been run against a 7.15.3 instance. The SuiteCRM 8 package is in this repo and has not had the same live tool suite yet.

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
| Module allowlist | Discovers modules from V8 `/meta/modules` for the current API user. Unknown and blocked admin modules are refused. |
| Sensitive field drop | Hides password, hash, secret, token, and SMTP-looking fields from tool results. |
| Package health check | Detects `/Api/V8/custom/suitecrm-mcp/health`. Package tools stay hidden until that succeeds. |
| Localhost bind | Default host is `127.0.0.1`. Change it only after a separate security review. |
| SuiteCRM 7 and 8 | Series `auto` tries SuiteCRM 7, then SuiteCRM 8 legacy API. |

### Flags

`server/config.json` and matching environment variables:

| Flag | Default | Purpose |
|---|---|---|
| `allowRead` | true | Search, get, reports, calendar, whoami, and other read tools |
| `allowCreate` | true | Create, activities, bulk create, PDF generate |
| `allowUpdate` | true | Update, link, assign, convert, attachment upload |
| `allowDelete` | false | `crm_delete` |
| `allowAdmin` | false | SMTP, layouts, workflows, schedulers, and the other admin tools |
| `allowSend` | false | `crm_send_email` and `crm_email_pdf` |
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
| Custom V8 routes `/Api/V8/custom/suitecrm-mcp/` | Health check plus authenticated `run` actions for query, jobs, PDF, mail, files, and admin |
| `scripts/setup-local.php` | Creates OAuth keys if needed, a password-grant client named `SuiteCRM MCP`, user `mcp_api`, and `server/.env` |
| `npm run pack-packages` | Builds the two Module Loader zips from `packages/` |
| `npm test` | Checks tool descriptions, query shape, guards, identity, stdio, and register |
| `npm run register` | Writes this clone's paths into Cursor, VS Code, and Claude Desktop MCP configs |
| Resource `suitecrm://modules` | Returns the module list for clients that read MCP resources |
| Prompt `inspect_module` | Asks the client to list fields on one module, then search a few records |
| Prompt `pipeline_review` | Asks the client to review open opportunities and what needs attention |

Without the package, V8 record tools still work: search, get, create, update, activities, pipeline. These stay hidden until the package is installed: job tools, `crm_query`, convert lead, quote to invoice, PDF, note attachments, email preview and send, and admin tools.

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
| `crm_calendar` | Lists meetings and calls whose `date_start` falls between `start` and `end`. |
| `crm_record_activities` | Lists calls, meetings, tasks, and notes linked to one parent record. |
| `crm_list_case_updates` | Lists AOP case-update rows for one Case id. |
| `crm_pipeline` | Lists opportunities whose `sales_stage` is not Closed Lost, highest amount first. |
| `crm_open_cases` | Lists cases whose state is not Closed, newest first. |
| `crm_overview` | Returns record-count metadata for Accounts, Contacts, Leads, Opportunities, and Cases. |
| `crm_breakdown` | Counts fetched rows of one module by one field. Uses up to 100 rows. |
| `crm_compare_records` | Fetches two records from the same module side by side. |
| `crm_find_duplicates` | Finds records in one module where a field equals a value. Exact match. |
| `crm_list_reports` | Lists saved SuiteCRM reports with ids. With the package, listing applies report ACL. |

### Package read tools

These need the package and `allowRead`.

| Tool | Purpose |
|---|---|
| `crm_query` | Read-only JSON query on one module: nested `and` / `or` filters, one relationship hop, `groupBy`, and aggregations. Max 100 rows. |
| `crm_account_360` | For one Account id, returns the account plus contacts, opportunities, cases, meetings, and tasks. |
| `crm_sales_day` | Sales briefing: opportunities not Closed Lost, planned meetings, and tasks not Completed. |
| `crm_service_day` | Lists cases whose state is not Closed, oldest entered first. |
| `crm_followup_queue` | Lists unconverted leads and contacts sorted by `date_modified`, for people who may need a call. |
| `crm_stale_leads` | Lists leads not Converted whose `date_modified` is older than N days. Default 14. |
| `crm_case_aging` | Lists cases whose state is not Closed and `date_entered` is older than N days. Default 7. |
| `crm_run_report` | Runs one saved SuiteCRM report by id and returns rows. Get the id from `crm_list_reports` first. |
| `crm_get_note_attachment` | Downloads the file on one Notes record as base64. Max 2 MB. |
| `crm_preview_template` | Fills an email template or raw subject and body with values from an optional parent record. Does not send. |

### Create tools, default on

| Tool | Purpose |
|---|---|
| `crm_create` | Creates a record in one module from field attributes. |
| `crm_log_call` | Creates a Call marked Held, outbound, starting now. Optional parent link. |
| `crm_schedule_meeting` | Creates a Meeting marked Planned. Requires name and `date_start`. |
| `crm_create_task` | Creates a Task marked Not Started, for a to-do or follow-up. |
| `crm_create_note` | Creates a Note, optionally linked to a parent record. |
| `crm_duplicate_record` | Copies one record in the same module. Does not copy related records. |
| `crm_bulk_upsert` | Creates or updates up to 100 records in one module. Visible if create or update is on. |
| `crm_generate_pdf` | Renders a PDF template for Quotes, Invoices, Contracts, Accounts, Contacts, or Leads and saves a Document. Needs the package. Does not email. |

### Update tools, default on

| Tool | Purpose |
|---|---|
| `crm_update` | Patches fields on an existing record by module and id. |
| `crm_link` | Relates two existing records, such as attaching a contact to an account. |
| `crm_unlink` | Removes a relationship between two records. Does not delete either record. |
| `crm_assign` | Sets `assigned_user_id` on one record. Get the user id from `crm_list_users` first. |
| `crm_close_task` | Marks one Task Completed by id. |
| `crm_update_opportunity_stage` | Sets `sales_stage` on one Opportunity. |
| `crm_add_case_update` | Adds a note on a Case as a case update. |
| `crm_close_case` | Sets one Case state and status to Closed. |
| `crm_convert_lead` | Converts a Lead into an Account and Contact, and optionally an Opportunity. Needs the package. |
| `crm_quote_to_invoice` | Converts one AOS quote into an invoice, copying line items. Needs the package. |
| `crm_set_note_attachment` | Uploads a base64 file onto an existing Notes record. Max 2 MB. Needs the package. |

### Off until the matching flag is on

| Tool | Flag | Purpose |
|---|---|---|
| `crm_delete` | `allowDelete` | Deletes one record by module and id. |
| `crm_send_email` | `allowSend` | Sends email through system SMTP or `outbound_account_id`. Can use a template, parent record, and document attachment. Needs the package. |
| `crm_email_pdf` | `allowSend` and `allowCreate` | Generates a PDF, saves it as a Document, and emails it. Needs the package. |

### Admin tools

These need the package, `allowAdmin`, and an admin API user.

| Tool | Purpose |
|---|---|
| `crm_list_email_templates` | Lists email templates with ids. |
| `crm_save_email_template` | Creates or updates an email template: name, subject, body, body_html. Does not send. |
| `crm_list_pdf_templates` | Lists PDF templates with ids and module type, to find `template_id` before PDF generate or email. |
| `crm_save_pdf_template` | Creates or updates a PDF template for a module type. Does not generate a PDF. |
| `crm_get_smtp` | Reads system outbound SMTP settings without the password. |
| `crm_set_smtp` | Changes system SMTP host, port, auth, from name, and from address. Also syncs the system outbound account used by send. |
| `crm_list_inbound_mailboxes` | Lists inbound email mailboxes. |
| `crm_save_inbound_mailbox` | Creates or updates an inbound mailbox: server, user, port, protocol. |
| `crm_list_outbound_accounts` | Lists outbound email accounts, including user SMTP accounts, to find `outbound_account_id`. |
| `crm_save_outbound_account` | Creates or updates a user or system outbound email account and its SMTP settings. |
| `crm_list_dropdowns` | Lists dropdown lists, or one list by name, for admin dropdown setup. |
| `crm_save_dropdown` | Creates or replaces a dropdown list's values. |
| `crm_set_field_label` | Changes a field's display label in a module language file. |
| `crm_add_field` | Adds a custom field to a module. |
| `crm_get_layout` | Reads a module layout for list, edit, detail, or search. |
| `crm_save_layout` | Saves a module layout for one view. |
| `crm_rename_module` | Changes a module's display label in the UI. Does not rename the module key. |
| `crm_configure_tabs` | Sets which modules appear as top tabs, in order. |
| `crm_list_workflows` | Lists workflows with ids and status. |
| `crm_save_workflow` | Creates or updates a workflow: name, module, run-on, status. |
| `crm_list_schedulers` | Lists schedulers with ids and status. |
| `crm_save_scheduler` | Updates a scheduler by id, such as Active or Inactive. |
| `crm_list_currencies` | Lists currencies with ISO codes and rates. |
| `crm_save_currency` | Creates or updates a currency: name, ISO code, symbol, conversion rate, status. |
| `crm_get_locale` | Reads default language, date format, time format, and currency. |
| `crm_set_locale` | Changes default language, date format, time format, or currency. |
| `crm_get_business_hours` | Reads business-hours settings. |
| `crm_set_business_hours` | Changes business-hours settings. |

With default flags and the package installed, 56 tools are visible. Delete, send, and the 28 admin tools stay hidden until their flags are on.

## Install

Clone the repo. Local CRM and live CRM use the same MCP. Only `SUITECRM_URL` changes.

```
git clone https://github.com/zahidabbbasalibaig/suitecrm-mcp.git
cd suitecrm-mcp
```

Do not copy `server/.env` from another machine into git. Create it locally.

### 1. Create the API login

The MCP needs a password-grant OAuth client and a SuiteCRM API user on the target CRM, local or live.

On a local SuiteCRM tree you can run the helper. Pass the CRM folder if this clone is not beside it:

```
php suitecrm-mcp/scripts/setup-local.php /path/to/SuiteCRM
```

Check `php -v` first. The helper needs PHP 8.2 or newer.

The script creates OAuth keys if needed, a password-grant client named `SuiteCRM MCP`, user `mcp_api`, and `server/.env`. New `mcp_api` users are not administrators. If `mcp_api` already exists, the script leaves its admin flag as it is. It also resets that user's password, so re-run it only when you intend to replace `server/.env`.

On a live CRM, create the OAuth client and API user in SuiteCRM Admin, then copy `server/.env.example` to `server/.env` and fill in the values. Set `SUITECRM_URL` to the live site URL. Create a password-grant client. Client credentials binds every call to one assigned CRM user, so this server leaves that grant unused.

Give the API user only the module access the assistant needs. Turn on admin for that user only when `allowAdmin` will be true.

Do not commit `.env` or `server/users.json`.

### 2. Install the package

A GitHub clone does not include the zip files. Build them:

```
cd suitecrm-mcp/server
npm install
npm run pack-packages
```

Then in SuiteCRM: Admin, Module Loader, upload `packages/suitecrm7.zip` or `packages/suitecrm8.zip`. On SuiteCRM 8, install into the legacy Module Loader.

If `custom/application/Ext/Api/V8/Config/routes.php` already exists, install keeps those routes and appends the MCP include.

On a local tree you can also run `php suitecrm-mcp/scripts/install-local-package.php /path/to/SuiteCRM`.

### 3. Install dependencies

```
cd suitecrm-mcp/server
npm install
```

Cursor, VS Code, and Claude Desktop spawn the stdio server themselves. You do not need `npm start` for that path.

To run the optional HTTP gateway:

```
cd suitecrm-mcp/server
npm start
```

The HTTP server listens on `http://127.0.0.1:3100/mcp`. Restart it after you change `server/config.json` or the allow flags in `.env`.

## Connect a client

Cursor, VS Code, and Claude Desktop start this server the same way as other local MCP servers: a `command` and `args` block. The transport is stdio. You do not start HTTP, and you do not paste a bearer token.

SuiteCRM still needs `server/.env`. Do not put CRM passwords in the MCP JSON.

### Before you start

1. Install Node.js 20.3 or newer. Check with `node --version`.
2. Create `server/.env` as in Install. Set `SUITECRM_URL` to the local or live CRM.
3. From the clone:

```
cd suitecrm-mcp/server
npm install
npm run register
```

`npm run register` writes this clone's path into the client configs. The clone can live in any folder.

Optional check: `npm run stdio` sits idle with no output. That is normal for a stdio MCP. Press Ctrl+C to stop.

### Cursor

1. Open Cursor Settings, then MCP, or edit the config file:
   - Windows: `%USERPROFILE%\.cursor\mcp.json`
   - macOS / Linux: `~/.cursor/mcp.json`
   - Project: `.cursor/mcp.json` in this repo
2. If you did not run `npm run register`, merge this block. Replace `/path/to/suitecrm-mcp` with the clone folder:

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
4. Check: `suitecrm` is enabled. Tools include `crm_whoami`, `crm_search`, and `crm_server_info`.

If this repo is the opened folder, `.cursor/mcp.json` can use `${workspaceFolder}/server/start.mjs`.

### VS Code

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

### Claude Desktop

Edit `claude_desktop_config.json`:

- Windows: `%APPDATA%\Claude\claude_desktop_config.json`
- macOS: `~/Library/Application Support/Claude/claude_desktop_config.json`

Use the same `mcpServers` block as Cursor. Restart Claude Desktop after saving.

If `node` is not found, set `command` to the full path from `where node` or `which node`.

### Verify it works

Reload MCP, then ask:

```
List the tools from the suitecrm MCP.
```

Or:

```
Call crm_whoami and crm_server_info.
```

You should see `crm_whoami`, `crm_search`, and `crm_server_info`. Package tools stay hidden until the Module Loader package is installed.

### Optional HTTP client

Use this when a client cannot spawn a process, or when several people share one HTTP gateway with per-user bearer tokens:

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

Start the HTTP server with `npm start` first. Paste `MCP_BEARER_TOKEN` from `server/.env`. SuiteCRM OAuth uses a separate access token that stays on the MCP server.

A request with no token, or the wrong token, gets HTTP 401.

## Who the CRM sees

Stdio logs in to SuiteCRM with password grant as `SUITECRM_USERNAME` from `server/.env`.

The default HTTP MCP token uses that same SuiteCRM user.

To let another person use their own SuiteCRM ACL:

1. Copy `server/users.json.example` to `server/users.json`.
2. Give that person a separate MCP bearer token.
3. Map the token to their SuiteCRM username and password.

Each MCP token maps to one SuiteCRM login. The server keeps a separate OAuth session and module list per CRM username. `users.json` is read on each request.

`users.json` stores CRM passwords in plain text. That is workable for a small trusted setup. A company-wide gateway needs a stronger login design. See [SECURITY.md](SECURITY.md).

## How to use it

Ask in plain language. The client should call `crm_server_info` when a tool might be hidden, then use the matching tool.

Useful starting tools:

| Ask | Tool |
|---|---|
| What is connected, which flags are on | `crm_server_info` |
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

The MCP discovers modules from SuiteCRM V8 `/meta/modules` for the current API user. A custom module appears after it is deployed and that user can see it. `crm_list_modules` shows the current list.

These names stay blocked for generic record tools: Administration, ACL, ACLActions, ACLRoles, Configurator, OAuth2Clients, OAuth2Tokens, OAuthKeys, OAuthTokens, UpgradeWizard, ModuleBuilder, Studio, Dropdown, DynamicFields, SchedulersJobs, Trackers, UserPreferences, EAPM, Users, Employees.

`crm_list_users` can still return id, name, and user_name so a record can be assigned.

## Querying without SQL

Use `crm_search`, job tools, saved reports, or `crm_query` with JSON filters.

`crm_search` filters look like:

```json
{ "name": { "like": "%Cafe%" }, "account_type": { "eq": "Customer" } }
```

`crm_query` accepts a module, fields, nested `and` / `or` filters, one relationship hop, `groupBy`, and aggregations (`count`, `sum`, `avg`, `min`, `max`). It is read-only, honors ACL, keeps `deleted = 0`, drops sensitive fields, and caps results at 100 rows. Filter depth max is 3.

SQL, JDBC, and v4.1 `WHERE` strings are rejected. That is deliberate. See [SECURITY.md](SECURITY.md).

## Calendar and attachments

`crm_calendar` needs `start` and `end` datetime strings. It returns meetings and calls whose `date_start` falls in that window.

Note attachments need the package. Download and upload are capped at 2 MB. Upload uses base64 and rejects extensions listed in SuiteCRM `upload_badext`.

## MCP Registry

Listed on the [official MCP Registry](https://registry.modelcontextprotocol.io/) as `io.github.zahidabbbasalibaig/suitecrm-mcp`.

The registry entry points at the GitHub release `.mcpb` bundle. Clone install with `npm run register` still works.

## Tests

```
cd suitecrm-mcp/server
npm test
```

Run that after changing tools, auth, flags, the stdio entry, or register. The stdio test starts `start.mjs` from a temporary folder and checks `initialize` plus `tools/list`.

## Limits

- SuiteCRM 8 package install and the full live tool suite are still unproven.
- `users.json` stores CRM passwords in plain text.
- Sessions and rate-limit counters live in process memory. A restart clears them.
- Stdio uses the `.env` SuiteCRM user. Per-user `users.json` mapping is for the HTTP gateway.
- The default HTTP bind is localhost.
- Have a developer review auth before real users, real data, or a public bind.
