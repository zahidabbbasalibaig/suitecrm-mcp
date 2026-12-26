# Security

This document describes how the SuiteCRM MCP server is meant to be run, what it refuses, and which limits remain. Setup and tool use are in [README.md](README.md).

## Defaults

- Stdio for Cursor, VS Code, and Claude Desktop. The client starts the process. Login uses `server/.env`.
- HTTP listens on `127.0.0.1`
- Require a bearer token on every HTTP `/mcp` request
- Keep the MCP token distinct from the SuiteCRM OAuth token
- Allow read, create, and update
- Leave delete, admin, and send off
- Allow `dryRun` on writes
- Count 120 calls per MCP token per minute
- Use the MCP Express adapter host and Origin checks

A missing or unknown token gets HTTP 401. Too many calls from one token get HTTP 429.

## Trust boundaries

The MCP client, including the model, is untrusted. CRM field values are data. They are never treated as instructions.

The server enforces flags, module checks, and SQL rejection in code. SuiteCRM still applies the OAuth user's ACL on V8 calls and on package actions.

The package endpoints under `/Api/V8/custom/suitecrm-mcp/` require a SuiteCRM OAuth user. Admin actions also require that user to be an administrator. SMTP and mailbox passwords are write-only. Reads return `password_set` instead of the secret.

`crm_instance_health` is a read tool. It needs the package, `allowRead`, and a logged-in CRM user. It returns SuiteCRM version, PHP version and limits, a database ping, database type and name, hostname, OS family, writable folders, free disk, scheduler last run, and site URL. Passwords, SMTP secrets, and `config.php` stay out of the result. Logs and full admin config stay on the admin tools.

## Authentication

Stdio has no HTTP bearer token. Anyone who can start the process and read `server/.env` can use that SuiteCRM user. Keep `.env` off shared disks and out of git.

Each HTTP MCP bearer token maps to one SuiteCRM username and password. The default token comes from `server/.env`. Extra people go in gitignored `server/users.json`.

Login uses the OAuth password grant. That grant binds the SuiteCRM token to the user who logged in. Client credentials binds every call to the OAuth client's assigned user, so this server leaves that grant unused for per-user ACL.

On each request the server:

1. Matches the bearer token with a timing-safe compare
2. Runs the tool as the mapped SuiteCRM user
3. Uses that user's OAuth session and module list

Each CRM username keeps its own module cache.

`users.json` stores CRM passwords in plain text. Anyone who can read that file can log in as those CRM users. Keep the file off shared disks and out of git. This design is for a small trusted setup. Browser OAuth, OIDC, or an encrypted token vault would be the next step for a shared gateway.

## Why SQL is refused

The model is blocked from sending SQL, JDBC, or v4.1 `WHERE` strings. A free SQL fragment can be steered by text stored in the CRM, and it can skip the field and ACL checks this server applies.

Search uses V8 field filters. `crm_query` accepts JSON filters. The package compiles those filters with quoted values and an allowlist of stored fields. Operators are `eq`, `neq`, `gt`, `gte`, `lt`, `lte`, `like`, `in`, and `is_null`. Filter depth max is 3.

Package health and report code may run fixed internal queries such as a database ping. Callers still cannot send SQL.

The MCP process talks to SuiteCRM over HTTP at `SUITECRM_URL`. That URL can be a local site or a live site.

## What this server refuses

- Raw SQL and SQL-looking tool arguments
- Unknown modules, relationship links, and names that fail the character check
- Generic CRUD on blocked admin modules: Administration, ACL, ACLActions, ACLRoles, Configurator, OAuth2Clients, OAuth2Tokens, OAuthKeys, OAuthTokens, UpgradeWizard, ModuleBuilder, Studio, Dropdown, DynamicFields, SchedulersJobs, Trackers, UserPreferences, EAPM, Users, Employees
- Sensitive field names that match password, hash, secret, token, or SMTP, and fields marked sensitive in vardefs
- Module creation through Module Builder
- User password changes, role edits, OAuth keys, repair, backups, Module Loader, and Upgrade Wizard through generic CRUD. Dedicated admin tools can save users and roles, run repair, and zip the `custom` folder when `allowAdmin` is on. OAuth keys, Upgrade Wizard, and Module Loader stay blocked.
- Delete through `crm_delete`, unless `allowDelete` is true. `crm_merge_records` still deletes the duplicate ids when `allowUpdate` is on and the user has delete ACL.
- Admin tools, unless the package is installed and `allowAdmin` is true
- Email send, campaign queue, and invite send, unless the package is installed and `allowSend` is true
- Note attachments and Documents larger than 2 MB, and upload extensions listed in SuiteCRM `upload_badext`
- CSV import from a file path. `crm_import` accepts CSV text only, create-only, max 100 rows

`crm_list_users` is the narrow Users read: id, name, and user_name only. `crm_save_user` can set a password when admin is on. The password is not returned.

## Flags

Flags live in `server/config.json` and can be overridden by environment variables. The server checks them when it registers tools and again when a write tool runs. Hidden tools are also rejected if a client still calls them.

The package also reads `custom/suitecrm_mcp/flags.json`. Direct `POST /run` calls honor the same delete, admin, and send flags. Missing `flags.json` keeps delete, admin, and send off. After changing MCP flags, copy the same values into that file.

Restart the MCP after changing flags. `users.json` is re-read on each request. Flag files are not.

Admin tools need an admin API user. Leave `mcp_api` as a normal user unless you intend to turn `allowAdmin` on.

`crm_repair_rebuild` stays in preview unless `execute` is true and `dryRun` is false. `crm_save_logic_hook` writes PHP under `custom/` and rebuilds extensions. `crm_create_backup` zips the `custom` folder. Database dump and restore stay outside this MCP. `crm_read_logs` redacts password, SMTP, token, and secret-looking fragments.

## Package

Install `packages/suitecrm7.zip` or `packages/suitecrm8.zip` through Module Loader. The package adds custom V8 routes and a route include needed to load those endpoints. SuiteCRM core stays in place.

Package actions check the current user, and they check ACL on the records they touch. Query results skip records the user cannot view.

The package `/health` route returns package and SuiteCRM version only. It skips the package user bind. SuiteCRM 8 V8 still requires an OAuth `Authorization` header on `/Api/V8/custom/*`, so an unauthenticated GET returns HTTP 401 there. The MCP detects the package after login. Instance health details go through authenticated `crm_instance_health`.

## Audit and rate limit

Each tool call appends one JSON line to `server/logs/audit.log`: time, tool name, CRM username, and whether the call succeeded. The log stores time, tool name, CRM username, and success only.

Rate limiting is per MCP token, in process memory. A restart clears the counters and the in-memory OAuth sessions. The next call logs in again.

## Secrets

Do not commit:

- `server/.env`
- `server/users.json`
- OAuth private keys
- bearer tokens
- CRM passwords
- SuiteCRM `config.php`

`.gitignore` already excludes `.env`, `users.json`, and `server/logs/`.

## Remaining limits

- SuiteCRM 8 V8 requires OAuth on `/Api/V8/custom/*`, including package `/health`. The MCP detects the package after login.
- Per-user login has been checked with a second local user. Two different ACLs seeing different records has not been fully proven.
- There is no browser login, OIDC, Redis session store, or encrypted password file.
- Binding other than localhost needs a separate review of TLS, token handling, and who can reach the port.
- Admin tools can change users, roles, layouts, hooks, and schedulers. Leave `allowAdmin` off until that work is intended.
- `crm_merge_records` deletes duplicate records while `allowUpdate` is on.
- Health output includes hostname, database name, and site URL. Treat that as instance metadata for a trusted client.

## Review

Have a developer review auth, the API user's roles, and the flags before real users, real data, or a non-localhost bind.

If you find a security issue, do not open a public issue with tokens, passwords, or CRM data. Contact the maintainer privately and include the SuiteCRM version, package version, and the tool name.
