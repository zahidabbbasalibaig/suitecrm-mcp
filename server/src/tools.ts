/**
 * MCP tool registry. Descriptions tell the client when to pick each tool.
 * Flags hide delete, admin, and send by default. Package tools stay hidden
 * until /custom/suitecrm-mcp/health succeeds. wrap() audits every call.
 */
import type { McpServer } from "@modelcontextprotocol/server";
import * as z from "zod/v4";
import { flags } from "./config.ts";
import { audit } from "./audit.ts";
import { crmUser } from "./identity.ts";
import { assertCreate, assertDelete, assertModule, assertRead, assertSend, assertUpdate, clampLimit, jsonResult, listAllowedModules, rejectSql } from "./guards.ts";
import {
  currentSeries,
  detectPackage,
  hasPackage,
  listQuery,
  packageCall,
  unwrapList,
  unwrapOne,
  v8,
} from "./suitecrm.ts";

const moduleName = z.string().min(1).max(80);
const recordId = z.string().min(1).max(36);
const dryRun = z.boolean().optional().describe("If true, preview the write and do not save.");

/** Run a tool, write an audit line, and return JSON text plus structured content. */
function wrap(name: string, fn: (args: any, ctx: any) => Promise<unknown>) {
  return async (argsOrCtx: any, maybeCtx?: any) => {
    const ctx = maybeCtx ?? argsOrCtx;
    const args = maybeCtx === undefined ? {} : (argsOrCtx ?? {});
    try {
      const data = await fn(args, ctx);
      audit(name, true);
      return jsonResult(data);
    } catch (error) {
      audit(name, false);
      throw error;
    }
  };
}

/** Shared V8 list helper used by search, count, calendar, and job tools. */
async function search(module: string, filters: Record<string, Record<string, string>>, size: number, sort?: string, signal?: AbortSignal) {
  assertRead();
  await assertModule(module);
  const payload = await v8<{ data?: any[]; meta?: any }>(listQuery({ module, filters, size, sort }), {}, signal);
  return unwrapList(payload);
}

export function registerTools(server: McpServer): void {
  const readAnn = { readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true };
  const writeAnn = { readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: true };
  const destroyAnn = { readOnlyHint: false, destructiveHint: true, idempotentHint: true, openWorldHint: true };

  // Always listed so a client can see which flags and package tools exist.
  server.registerTool("crm_server_info", {
    title: "CRM server info",
    description: "Call first if a tool may be hidden. Returns SuiteCRM series, whether the package is installed, and which read/create/update/delete/admin/send flags are on.",
    annotations: readAnn,
  }, wrap("crm_server_info", async () => {
    await detectPackage();
    return {
      series: currentSeries(),
      user: crmUser().username,
      package: hasPackage(),
      flags: {
        allowRead: flags.allowRead,
        allowCreate: flags.allowCreate,
        allowUpdate: flags.allowUpdate,
        allowDelete: flags.allowDelete,
        allowAdmin: flags.allowAdmin,
        allowSend: flags.allowSend,
      },
      package_required_for: ["job tools", "crm_query", "convert lead", "quote to invoice", "PDF generation", "email send", "admin tools"],
    };
  }));

  if (!flags.allowRead) return;

  // V8 read tools. These work without the package.
  server.registerTool("crm_whoami", {
    title: "Who am I",
    description: "Return the SuiteCRM API user this MCP is logged in as. Use when asked who is connected or whose ACL applies.",
    annotations: readAnn,
  }, wrap("crm_whoami", async (_a, ctx) => unwrapOne(await v8("/current-user", {}, ctx.mcpReq.signal))));

  server.registerTool("crm_list_modules", {
    title: "List modules",
    description: "List SuiteCRM modules this API user can use, including custom modules such as Zahid. Call this when the module name is unclear. This is not the MCP tool list.",
    annotations: readAnn,
  }, wrap("crm_list_modules", async () => ({ modules: await listAllowedModules() })));

  server.registerTool("crm_get_fields", {
    title: "Get fields",
    description: "List every field and type on one module. Use before search, create, or update when field names are unknown. For a partial name use crm_find_fields.",
    inputSchema: z.strictObject({ module: moduleName }),
    annotations: readAnn,
  }, wrap("crm_get_fields", async ({ module }, ctx) => {
    await assertModule(module);
    return v8(`/meta/fields/${module}`, {}, ctx.mcpReq.signal);
  }));

  server.registerTool("crm_find_fields", {
    title: "Find fields",
    description: "Find field names on one module that contain a substring, such as email, status, or progress. Use when the person names a field loosely.",
    inputSchema: z.strictObject({ module: moduleName, query: z.string().min(1) }),
    annotations: readAnn,
  }, wrap("crm_find_fields", async ({ module, query }, ctx) => {
    await assertModule(module);
    const meta = await v8<{ data?: { attributes?: Record<string, unknown> } }>(`/meta/fields/${module}`, {}, ctx.mcpReq.signal);
    const attrs = meta.data?.attributes ?? {};
    const q = query.toLowerCase();
    return { fields: Object.keys(attrs).filter((name) => name.toLowerCase().includes(q)) };
  }));

  server.registerTool("crm_get_dropdowns", {
    title: "Get dropdowns",
    description: "Read allowed values for one enum field on a module, such as Opportunities.sales_stage or a custom status. Use before writing a dropdown value.",
    inputSchema: z.strictObject({ module: moduleName, field: z.string() }),
    annotations: readAnn,
  }, wrap("crm_get_dropdowns", async ({ module, field }, ctx) => {
    await assertModule(module);
    const meta = await v8<any>(`/meta/fields/${module}`, {}, ctx.mcpReq.signal);
    const def = meta.data?.attributes?.[field] ?? meta.data?.attributes?.[field];
    return { module, field, options: def?.options ?? def };
  }));

  server.registerTool("crm_list_users", {
    title: "List users",
    description: "List SuiteCRM users as id, name, and user_name. Use this to pick assigned_user_id before crm_assign. Does not create or edit users.",
    annotations: readAnn,
  }, wrap("crm_list_users", async (_a, ctx) => {
    const payload = await v8<{ data?: any[] }>(listQuery({ module: "Users", size: 100, fields: ["user_name", "first_name", "last_name"] }), {}, ctx.mcpReq.signal);
    return {
      users: (payload.data ?? []).map((row) => ({
        id: row.id,
        name: row.attributes?.name || row.attributes?.user_name,
        user_name: row.attributes?.user_name,
      })),
    };
  }));

  server.registerTool("crm_search", {
    title: "Search records",
    description: "Search one module with field filters, e.g. module=Accounts filters={name:{like:'%Cafe%'}} or a custom module with status in progress. Use crm_search_text for a free-text name across modules, crm_query for group-by or related fields, crm_get when you already have the id.",
    inputSchema: z.strictObject({
      module: moduleName,
      filters: z.record(z.string(), z.record(z.string(), z.string())).optional(),
      sort: z.string().optional(),
      limit: z.number().int().min(1).max(100).optional(),
    }),
    annotations: readAnn,
  }, wrap("crm_search", async ({ module, filters, sort, limit }, ctx) => {
    rejectSql(JSON.stringify(filters ?? {}));
    return search(module, filters ?? {}, clampLimit(limit), sort, ctx.mcpReq.signal);
  }));

  server.registerTool("crm_search_text", {
    title: "Text search",
    description: "Find records by a name fragment across modules. Matches name, or last_name on Contacts and Leads. Default modules: Accounts, Contacts, Leads, Opportunities, Cases. Use crm_search when the module and field are already known.",
    inputSchema: z.strictObject({ query: z.string().min(1), modules: z.array(moduleName).optional(), limit: z.number().optional() }),
    annotations: readAnn,
  }, wrap("crm_search_text", async ({ query, modules, limit }, ctx) => {
    rejectSql(query);
    const size = clampLimit(limit);
    const targets = modules?.length ? modules : ["Accounts", "Contacts", "Leads", "Opportunities", "Cases"];
    const out: Record<string, unknown> = {};
    for (const module of targets) {
      const field = module === "Contacts" || module === "Leads" ? "last_name" : "name";
      out[module] = await search(module, { [field]: { like: `%${query}%` } }, size, undefined, ctx.mcpReq.signal);
    }
    return out;
  }));

  server.registerTool("crm_get", {
    title: "Get record",
    description: "Fetch one record by module and id, with its fields. Use after search when the person asks for details of a known record. Use crm_get_many for several ids.",
    inputSchema: z.strictObject({ module: moduleName, id: recordId }),
    annotations: readAnn,
  }, wrap("crm_get", async ({ module, id }, ctx) => {
    await assertModule(module);
    return unwrapOne(await v8(`/module/${module}/${id}`, {}, ctx.mcpReq.signal));
  }));

  server.registerTool("crm_get_many", {
    title: "Get many",
    description: "Fetch up to 50 records from one module by id. Use when several ids are already known. Use crm_search when you need to find the ids first.",
    inputSchema: z.strictObject({ module: moduleName, ids: z.array(recordId).min(1).max(50) }),
    annotations: readAnn,
  }, wrap("crm_get_many", async ({ module, ids }, ctx) => {
    await assertModule(module);
    const records = [];
    for (const id of ids) records.push(unwrapOne(await v8(`/module/${module}/${id}`, {}, ctx.mcpReq.signal)));
    return { records };
  }));

  server.registerTool("crm_count", {
    title: "Count records",
    description: "Return how many records a module has, optionally with the same field filters as crm_search. Use for how-many questions. Use crm_query when you also need grouped totals.",
    inputSchema: z.strictObject({ module: moduleName, filters: z.record(z.string(), z.record(z.string(), z.string())).optional() }),
    annotations: readAnn,
  }, wrap("crm_count", async ({ module, filters }, ctx) => {
    const result = await search(module, filters ?? {}, 1, undefined, ctx.mcpReq.signal);
    return { module, total: result.meta["total-records"] ?? result.meta["total-pages"] ?? result.records.length, meta: result.meta };
  }));

  server.registerTool("crm_find_by_email", {
    title: "Find by email",
    description: "Find Contacts or Leads whose email1 equals this address. Use when the person gives an email. Default module is Contacts.",
    inputSchema: z.strictObject({ email: z.string().email(), module: z.enum(["Contacts", "Leads"]).default("Contacts") }),
    annotations: readAnn,
  }, wrap("crm_find_by_email", async ({ email, module }, ctx) => search(module, { email1: { eq: email } }, 20, undefined, ctx.mcpReq.signal)));

  server.registerTool("crm_get_related", {
    title: "Get related",
    description: "List records linked to one parent, such as Accounts contacts or opportunities. Needs module, parent id, and link name. Use crm_relationship_counts if only the counts are needed.",
    inputSchema: z.strictObject({ module: moduleName, id: recordId, link: z.string(), limit: z.number().optional() }),
    annotations: readAnn,
  }, wrap("crm_get_related", async ({ module, id, link, limit }, ctx) => {
    await assertModule(module);
    const payload = await v8<{ data?: any[] }>(`/module/${module}/${id}/relationships/${link}?page[size]=${clampLimit(limit)}`, {}, ctx.mcpReq.signal);
    return unwrapList(payload);
  }));

  server.registerTool("crm_relationship_counts", {
    title: "Relationship counts",
    description: "Count related records for up to 10 links on one parent, such as contacts and opportunities on an Account. Use crm_get_related when the actual related rows are needed.",
    inputSchema: z.strictObject({ module: moduleName, id: recordId, links: z.array(z.string()).min(1).max(10) }),
    annotations: readAnn,
  }, wrap("crm_relationship_counts", async ({ module, id, links }, ctx) => {
    await assertModule(module);
    const counts: Record<string, number> = {};
    for (const link of links) {
      const related = unwrapList(await v8(`/module/${module}/${id}/relationships/${link}?page[size]=1`, {}, ctx.mcpReq.signal));
      counts[link] = Number(related.meta["total-records"] ?? related.records.length);
    }
    return { id, counts };
  }));

  server.registerTool("crm_get_recent", {
    title: "Recent records",
    description: "List recently modified records in one module, newest first. Use for latest accounts, leads, or custom-module rows. Use crm_search when there is a field condition.",
    inputSchema: z.strictObject({ module: moduleName, limit: z.number().optional() }),
    annotations: readAnn,
  }, wrap("crm_get_recent", async ({ module, limit }, ctx) => search(module, {}, clampLimit(limit), "-date_modified", ctx.mcpReq.signal)));

  server.registerTool("crm_upcoming_activities", {
    title: "Upcoming activities",
    description: "List planned meetings, planned calls, and tasks that are not Completed. Use for what is coming up. Use crm_calendar for a start date, crm_record_activities for one parent record.",
    annotations: readAnn,
  }, wrap("crm_upcoming_activities", async (_a, ctx) => ({
    meetings: await search("Meetings", { status: { eq: "Planned" } }, 20, "date_start", ctx.mcpReq.signal),
    calls: await search("Calls", { status: { eq: "Planned" } }, 20, "date_start", ctx.mcpReq.signal),
    tasks: await search("Tasks", { status: { neq: "Completed" } }, 20, "date_due", ctx.mcpReq.signal),
  })));

  server.registerTool("crm_calendar", {
    title: "Calendar",
    description: "List meetings and calls whose date_start is between start and end. Pass CRM datetime strings. Use crm_upcoming_activities when no date was given.",
    inputSchema: z.strictObject({ start: z.string(), end: z.string() }),
    annotations: readAnn,
  }, wrap("crm_calendar", async ({ start, end }, ctx) => ({
    meetings: await search("Meetings", { date_start: { gte: start, lte: end } }, 50, "date_start", ctx.mcpReq.signal),
    calls: await search("Calls", { date_start: { gte: start, lte: end } }, 50, "date_start", ctx.mcpReq.signal),
  })));

  server.registerTool("crm_record_activities", {
    title: "Record activities",
    description: "List calls, meetings, tasks, and notes linked to one parent record. Use for history on an account, contact, or other parent. Use crm_upcoming_activities for the whole CRM.",
    inputSchema: z.strictObject({ module: moduleName, id: recordId }),
    annotations: readAnn,
  }, wrap("crm_record_activities", async ({ module, id }, ctx) => {
    await assertModule(module);
    const out: Record<string, unknown> = {};
    for (const link of ["calls", "meetings", "tasks", "notes"]) {
      try {
        out[link] = unwrapList(await v8(`/module/${module}/${id}/relationships/${link}?page[size]=20`, {}, ctx.mcpReq.signal));
      } catch {
        out[link] = { records: [] };
      }
    }
    return out;
  }));

  server.registerTool("crm_list_case_updates", {
    title: "Case updates",
    description: "List AOP case-update rows for one Case id. Use when asked for the case thread or updates. Use crm_add_case_update to add a note.",
    inputSchema: z.strictObject({ id: recordId }),
    annotations: readAnn,
  }, wrap("crm_list_case_updates", async ({ id }, ctx) => {
    try {
      return unwrapList(await v8(`/module/Cases/${id}/relationships/aop_case_updates?page[size]=50`, {}, ctx.mcpReq.signal));
    } catch {
      return { records: [], note: "No case-updates link on this instance." };
    }
  }));

  server.registerTool("crm_pipeline", {
    title: "Pipeline",
    description: "List opportunities whose sales_stage is not Closed Lost, highest amount first. Use for pipeline or open deals. Use crm_sales_day for pipeline plus meetings and tasks.",
    annotations: readAnn,
  }, wrap("crm_pipeline", async (_a, ctx) => search("Opportunities", { sales_stage: { neq: "Closed Lost" } }, 50, "-amount", ctx.mcpReq.signal)));

  server.registerTool("crm_open_cases", {
    title: "Open cases",
    description: "List cases whose state is not Closed, newest first. Use for open support tickets. Use crm_case_aging for cases older than N days, crm_service_day for the service queue.",
    annotations: readAnn,
  }, wrap("crm_open_cases", async (_a, ctx) => search("Cases", { state: { neq: "Closed" } }, 50, "-date_entered", ctx.mcpReq.signal)));

  server.registerTool("crm_overview", {
    title: "Overview",
    description: "Return record-count metadata for Accounts, Contacts, Leads, Opportunities, and Cases. Use for a high-level how-many snapshot. Use crm_count for one module with filters.",
    annotations: readAnn,
  }, wrap("crm_overview", async (_a, ctx) => {
    const modules = ["Accounts", "Contacts", "Leads", "Opportunities", "Cases"];
    const counts: Record<string, unknown> = {};
    for (const module of modules) counts[module] = (await search(module, {}, 1, undefined, ctx.mcpReq.signal)).meta;
    return counts;
  }));

  server.registerTool("crm_breakdown", {
    title: "Breakdown",
    description: "Count fetched rows of one module by one field, such as Accounts by account_type. Uses up to 100 rows, not a full-table SQL group. Use crm_query when you need filtered aggregations.",
    inputSchema: z.strictObject({ module: moduleName, field: z.string(), limit: z.number().optional() }),
    annotations: readAnn,
  }, wrap("crm_breakdown", async ({ module, field, limit }, ctx) => {
    const rows = (await search(module, {}, clampLimit(limit ?? 100), undefined, ctx.mcpReq.signal)).records;
    const counts: Record<string, number> = {};
    for (const row of rows) {
      const key = String((row as any)[field] ?? "");
      counts[key] = (counts[key] ?? 0) + 1;
    }
    return { module, field, counts };
  }));

  server.registerTool("crm_compare_records", {
    title: "Compare records",
    description: "Fetch two records from the same module side by side. Use when asked what differs between two ids. Use crm_find_duplicates to find matching name or email values.",
    inputSchema: z.strictObject({ module: moduleName, left: recordId, right: recordId }),
    annotations: readAnn,
  }, wrap("crm_compare_records", async ({ module, left, right }, ctx) => {
    await assertModule(module);
    return {
      left: unwrapOne(await v8(`/module/${module}/${left}`, {}, ctx.mcpReq.signal)),
      right: unwrapOne(await v8(`/module/${module}/${right}`, {}, ctx.mcpReq.signal)),
    };
  }));

  server.registerTool("crm_find_duplicates", {
    title: "Find duplicates",
    description: "Find records in one module where a field equals a value, such as the same name or email. Use before creating a possible duplicate. This is an exact match, not fuzzy.",
    inputSchema: z.strictObject({ module: moduleName, field: z.string(), value: z.string() }),
    annotations: readAnn,
  }, wrap("crm_find_duplicates", async ({ module, field, value }, ctx) => search(module, { [field]: { eq: value } }, 20, undefined, ctx.mcpReq.signal)));

  server.registerTool("crm_list_reports", {
    title: "List reports",
    description: "List saved SuiteCRM reports with ids. Use this to find a report id, then crm_run_report to execute it.",
    annotations: readAnn,
  }, wrap("crm_list_reports", async (_a, ctx) => {
    // Package listing applies report ACL. Without the package, fall back to a V8 list.
    if (hasPackage()) return packageCall({ action: "list_reports" }, ctx.mcpReq.signal);
    return search("AOR_Reports", {}, 50, "name", ctx.mcpReq.signal);
  }));

  // Package read tools: JSON query, job briefings, reports, attachments, preview.
  if (hasPackage()) {
    server.registerTool("crm_query", {
      title: "Structured query",
      description: "Read-only JSON query on one module: nested and/or filters, one relationship hop, groupBy, and aggregations. Max 100 rows. No SQL. Use when crm_search is not enough, including custom modules.",
      inputSchema: z.strictObject({
        module: moduleName,
        fields: z.array(z.string()).optional(),
        filter: z.any().optional(),
        relate: z.object({ link: z.string(), fields: z.array(z.string()).optional() }).optional(),
        groupBy: z.array(z.string()).optional(),
        aggregate: z.array(z.object({ fn: z.string(), field: z.string().optional(), as: z.string().optional() })).optional(),
        sort: z.string().optional(),
        limit: z.number().optional(),
      }),
      annotations: readAnn,
    }, wrap("crm_query", async (args, ctx) => {
      rejectSql(JSON.stringify(args));
      await assertModule(args.module);
      return packageCall({ action: "query", ...args, limit: clampLimit(args.limit) }, ctx.mcpReq.signal);
    }));

    server.registerTool("crm_account_360", {
      title: "Account 360",
      description: "For one Account id, return the account plus contacts, opportunities, cases, meetings, and tasks. Use when asked for everything about this account. Needs the Accounts id.",
      inputSchema: z.strictObject({ id: recordId }),
      annotations: readAnn,
    }, wrap("crm_account_360", async ({ id }, ctx) => ({
      account: unwrapOne(await v8(`/module/Accounts/${id}`, {}, ctx.mcpReq.signal)),
      contacts: unwrapList(await v8(`/module/Accounts/${id}/relationships/contacts?page[size]=20`, {}, ctx.mcpReq.signal)),
      opportunities: unwrapList(await v8(`/module/Accounts/${id}/relationships/opportunities?page[size]=20`, {}, ctx.mcpReq.signal)),
      cases: unwrapList(await v8(`/module/Accounts/${id}/relationships/cases?page[size]=20`, {}, ctx.mcpReq.signal)),
      activities: {
        meetings: unwrapList(await v8(`/module/Accounts/${id}/relationships/meetings?page[size]=10`, {}, ctx.mcpReq.signal)),
        tasks: unwrapList(await v8(`/module/Accounts/${id}/relationships/tasks?page[size]=10`, {}, ctx.mcpReq.signal)),
      },
    })));

    server.registerTool("crm_sales_day", {
      title: "Sales day",
      description: "Sales briefing: opportunities not Closed Lost, planned meetings, and tasks not Completed. Use for what should sales do today. Use crm_pipeline for deals only.",
      annotations: readAnn,
    }, wrap("crm_sales_day", async (_a, ctx) => ({
      pipeline: await search("Opportunities", { sales_stage: { neq: "Closed Lost" } }, 20, "-amount", ctx.mcpReq.signal),
      meetings: await search("Meetings", { status: { eq: "Planned" } }, 20, "date_start", ctx.mcpReq.signal),
      tasks: await search("Tasks", { status: { neq: "Completed" } }, 20, "date_due", ctx.mcpReq.signal),
    })));

    server.registerTool("crm_service_day", {
      title: "Service day",
      description: "List cases whose state is not Closed, oldest entered first. Use for today's support queue. Use crm_open_cases for newest-first, crm_case_aging for old open cases.",
      annotations: readAnn,
    }, wrap("crm_service_day", async (_a, ctx) => search("Cases", { state: { neq: "Closed" } }, 50, "date_entered", ctx.mcpReq.signal)));

    server.registerTool("crm_followup_queue", {
      title: "Follow-up queue",
      description: "List unconverted leads and contacts sorted by date_modified, for people who may need a call. Use crm_stale_leads when the ask is leads untouched for N days.",
      annotations: readAnn,
    }, wrap("crm_followup_queue", async (_a, ctx) => ({
      leads: await search("Leads", { status: { neq: "Converted" } }, 20, "date_modified", ctx.mcpReq.signal),
      contacts: await search("Contacts", {}, 20, "date_modified", ctx.mcpReq.signal),
    })));

    server.registerTool("crm_stale_leads", {
      title: "Stale leads",
      description: "List leads not Converted whose date_modified is older than N days. Default 14. Use when asked which leads went cold or need follow-up after no update.",
      inputSchema: z.strictObject({ days: z.number().int().min(1).max(365).default(14) }),
      annotations: readAnn,
    }, wrap("crm_stale_leads", async ({ days }, ctx) => {
      const cutoff = new Date(Date.now() - days * 86400000).toISOString().slice(0, 19).replace("T", " ");
      return search("Leads", { date_modified: { lte: cutoff }, status: { neq: "Converted" } }, 50, "date_modified", ctx.mcpReq.signal);
    }));

    server.registerTool("crm_case_aging", {
      title: "Case aging",
      description: "List cases whose state is not Closed and date_entered is older than N days. Default 7. Use for aging or overdue cases. Use crm_open_cases for all open cases.",
      inputSchema: z.strictObject({ days: z.number().int().min(1).max(365).default(7) }),
      annotations: readAnn,
    }, wrap("crm_case_aging", async ({ days }, ctx) => {
      const cutoff = new Date(Date.now() - days * 86400000).toISOString().slice(0, 10);
      return search("Cases", { date_entered: { lte: cutoff }, state: { neq: "Closed" } }, 50, "date_entered", ctx.mcpReq.signal);
    }));

    server.registerTool("crm_run_report", {
      title: "Run report",
      description: "Run one saved SuiteCRM report by id and return rows. Get the id from crm_list_reports first. Does not accept SQL.",
      inputSchema: z.strictObject({ id: recordId }),
      annotations: readAnn,
    }, wrap("crm_run_report", async ({ id }, ctx) => packageCall({ action: "run_report", id }, ctx.mcpReq.signal)));
  }

  // Create tools. dryRun returns the planned write and does not save.
  if (flags.allowCreate) {
    server.registerTool("crm_create", {
      title: "Create record",
      description: "Create a record in one module from field attributes. Use for a new account, contact, lead, or custom-module row. Pass dryRun to preview. Use the specialized create tools for calls, meetings, tasks, and notes.",
      inputSchema: z.strictObject({ module: moduleName, attributes: z.record(z.string(), z.any()), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_create", async ({ module, attributes, dryRun: preview }, ctx) => {
      assertCreate();
      await assertModule(module);
      if (preview) return { dryRun: true, would_create: { module, attributes } };
      return unwrapOne(await v8("/module", { method: "POST", body: JSON.stringify({ data: { type: module, attributes } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_log_call", {
      title: "Log call",
      description: "Create a Call marked Held, outbound, starting now. Use when the person says they called someone. Optional parent_type and parent_id link it to a record.",
      inputSchema: z.strictObject({ name: z.string(), parent_type: z.string().optional(), parent_id: z.string().optional(), description: z.string().optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_log_call", async (args, ctx) => {
      if (args.parent_type) await assertModule(args.parent_type);
      if (args.dryRun) return { dryRun: true, would_create: args };
      return unwrapOne(await v8("/module", { method: "POST", body: JSON.stringify({ data: { type: "Calls", attributes: { ...args, status: "Held", direction: "Outbound", duration_hours: 0, duration_minutes: 15, date_start: new Date().toISOString().slice(0, 19).replace("T", " ") } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_schedule_meeting", {
      title: "Schedule meeting",
      description: "Create a Meeting marked Planned. Requires name and date_start. Use when asked to book or schedule a meeting. Optional parent_type and parent_id.",
      inputSchema: z.strictObject({ name: z.string(), date_start: z.string(), duration_hours: z.number().optional(), parent_type: z.string().optional(), parent_id: z.string().optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_schedule_meeting", async (args, ctx) => {
      if (args.parent_type) await assertModule(args.parent_type);
      if (args.dryRun) return { dryRun: true, would_create: args };
      return unwrapOne(await v8("/module", { method: "POST", body: JSON.stringify({ data: { type: "Meetings", attributes: { status: "Planned", duration_hours: 1, duration_minutes: 0, ...args } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_create_task", {
      title: "Create task",
      description: "Create a Task marked Not Started. Use for a to-do or follow-up. Optional date_due, parent_type, and parent_id. Use crm_close_task to complete one.",
      inputSchema: z.strictObject({ name: z.string(), date_due: z.string().optional(), parent_type: z.string().optional(), parent_id: z.string().optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_create_task", async (args, ctx) => {
      if (args.parent_type) await assertModule(args.parent_type);
      if (args.dryRun) return { dryRun: true, would_create: args };
      return unwrapOne(await v8("/module", { method: "POST", body: JSON.stringify({ data: { type: "Tasks", attributes: { status: "Not Started", ...args } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_create_note", {
      title: "Create note",
      description: "Create a Note, optionally linked with parent_type and parent_id. Use for a comment or remark on a record. Use crm_add_case_update for a case thread note.",
      inputSchema: z.strictObject({ name: z.string(), description: z.string().optional(), parent_type: z.string().optional(), parent_id: z.string().optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_create_note", async (args, ctx) => {
      if (args.parent_type) await assertModule(args.parent_type);
      if (args.dryRun) return { dryRun: true, would_create: args };
      return unwrapOne(await v8("/module", { method: "POST", body: JSON.stringify({ data: { type: "Notes", attributes: args } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_duplicate_record", {
      title: "Duplicate record",
      description: "Copy one record in the same module, optionally with a new name. Use when asked to clone or duplicate. Does not copy related records.",
      inputSchema: z.strictObject({ module: moduleName, id: recordId, name: z.string().optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_duplicate_record", async ({ module, id, name, dryRun: preview }, ctx) => {
      await assertModule(module);
      const current = unwrapOne(await v8(`/module/${module}/${id}`, {}, ctx.mcpReq.signal)) as Record<string, unknown>;
      const attributes: Record<string, unknown> = {};
      for (const [key, value] of Object.entries(current ?? {})) {
        if (key === "id" || (value !== null && typeof value === "object")) continue;
        attributes[key] = value;
      }
      if (name) attributes.name = name;
      if (preview) return { dryRun: true, would_create: { module, attributes } };
      return unwrapOne(await v8("/module", { method: "POST", body: JSON.stringify({ data: { type: module, attributes } }) }, ctx.mcpReq.signal));
    }));
  }

  // Bulk upsert is visible if either write flag is on. Each row still checks create vs update.
  if (flags.allowCreate || flags.allowUpdate) {
    server.registerTool("crm_bulk_upsert", {
      title: "Bulk upsert",
      description: "Create or update up to 100 records in one module. Each row needs attributes, and id to update. Use dryRun first. Use crm_create or crm_update for a single record.",
      inputSchema: z.strictObject({
        module: moduleName,
        records: z.array(z.strictObject({ id: recordId.optional(), attributes: z.record(z.string(), z.any()) })).min(1).max(100),
        dryRun,
      }),
      annotations: writeAnn,
    }, wrap("crm_bulk_upsert", async ({ module, records, dryRun: preview }, ctx) => {
      await assertModule(module);
      if (preview) return { dryRun: true, would_upsert: { module, count: records.length } };
      const out = [];
      for (const row of records) {
        if (row.id) {
          assertUpdate();
          out.push(unwrapOne(await v8("/module", { method: "PATCH", body: JSON.stringify({ data: { type: module, id: row.id, attributes: row.attributes } }) }, ctx.mcpReq.signal)));
        } else {
          assertCreate();
          out.push(unwrapOne(await v8("/module", { method: "POST", body: JSON.stringify({ data: { type: module, attributes: row.attributes } }) }, ctx.mcpReq.signal)));
        }
      }
      return { records: out };
    }));
  }

  // Update tools, including package convert and quote-to-invoice.
  if (flags.allowUpdate) {
    server.registerTool("crm_update", {
      title: "Update record",
      description: "Patch fields on an existing record by module and id. Use for edit, change status, or update a custom-module row. Pass dryRun to preview. Use crm_assign to change owner only.",
      inputSchema: z.strictObject({ module: moduleName, id: recordId, attributes: z.record(z.string(), z.any()), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_update", async ({ module, id, attributes, dryRun: preview }, ctx) => {
      assertUpdate();
      await assertModule(module);
      if (preview) return { dryRun: true, would_update: { module, id, attributes } };
      return unwrapOne(await v8("/module", { method: "PATCH", body: JSON.stringify({ data: { type: module, id, attributes } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_link", {
      title: "Link records",
      description: "Relate two existing records, such as attach a contact to an account. Needs module, id, link name, related_id, and related_module. Use crm_unlink to remove the link.",
      inputSchema: z.strictObject({ module: moduleName, id: recordId, link: z.string(), related_id: recordId, related_module: moduleName, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_link", async (args, ctx) => {
      await assertModule(args.module);
      await assertModule(args.related_module);
      if (args.dryRun) return { dryRun: true, would_link: args };
      return v8(`/module/${args.module}/${args.id}/relationships/${args.link}`, {
        method: "POST",
        body: JSON.stringify({ data: { type: args.related_module, id: args.related_id } }),
      }, ctx.mcpReq.signal);
    }));

    server.registerTool("crm_unlink", {
      title: "Unlink records",
      description: "Remove a relationship between two records. Does not delete either record. Needs module, id, link, and related_id.",
      inputSchema: z.strictObject({ module: moduleName, id: recordId, link: z.string(), related_id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_unlink", async (args, ctx) => {
      await assertModule(args.module);
      if (args.dryRun) return { dryRun: true, would_unlink: args };
      return v8(`/module/${args.module}/${args.id}/relationships/${args.link}/${args.related_id}`, { method: "DELETE" }, ctx.mcpReq.signal);
    }));

    server.registerTool("crm_assign", {
      title: "Assign record",
      description: "Set assigned_user_id on one record. Get the user id from crm_list_users first. Use when asked to assign or reassign ownership.",
      inputSchema: z.strictObject({ module: moduleName, id: recordId, assigned_user_id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_assign", async ({ module, id, assigned_user_id, dryRun: preview }, ctx) => {
      await assertModule(module);
      if (preview) return { dryRun: true, would_update: { module, id, assigned_user_id } };
      return unwrapOne(await v8("/module", { method: "PATCH", body: JSON.stringify({ data: { type: module, id, attributes: { assigned_user_id } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_close_task", {
      title: "Close task",
      description: "Mark one Task Completed by id. Use when asked to close, finish, or complete a task.",
      inputSchema: z.strictObject({ id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_close_task", async ({ id, dryRun: preview }, ctx) => {
      if (preview) return { dryRun: true, would_update: { id, status: "Completed" } };
      return unwrapOne(await v8("/module", { method: "PATCH", body: JSON.stringify({ data: { type: "Tasks", id, attributes: { status: "Completed" } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_update_opportunity_stage", {
      title: "Update opportunity stage",
      description: "Set sales_stage on one Opportunity. Use when a deal moves stage, such as Qualification or Closed Won. Check allowed values with crm_get_dropdowns.",
      inputSchema: z.strictObject({ id: recordId, sales_stage: z.string(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_update_opportunity_stage", async ({ id, sales_stage, dryRun: preview }, ctx) => {
      if (preview) return { dryRun: true, would_update: { id, sales_stage } };
      return unwrapOne(await v8("/module", { method: "PATCH", body: JSON.stringify({ data: { type: "Opportunities", id, attributes: { sales_stage } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_add_case_update", {
      title: "Add case update",
      description: "Add a note on a Case as a case update. Use when support should reply or log progress on a ticket. Needs case id and note text.",
      inputSchema: z.strictObject({ id: recordId, note: z.string(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_add_case_update", async ({ id, note, dryRun: preview }, ctx) => {
      if (preview) return { dryRun: true, would_create: { parent_type: "Cases", parent_id: id, description: note } };
      return unwrapOne(await v8("/module", { method: "POST", body: JSON.stringify({ data: { type: "Notes", attributes: { name: "Case update", description: note, parent_type: "Cases", parent_id: id } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_close_case", {
      title: "Close case",
      description: "Set one Case state and status to Closed. Use when asked to close or resolve a ticket.",
      inputSchema: z.strictObject({ id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_close_case", async ({ id, dryRun: preview }, ctx) => {
      if (preview) return { dryRun: true, would_update: { id, state: "Closed", status: "Closed" } };
      return unwrapOne(await v8("/module", { method: "PATCH", body: JSON.stringify({ data: { type: "Cases", id, attributes: { state: "Closed", status: "Closed" } } }) }, ctx.mcpReq.signal));
    }));

    if (hasPackage()) {
      server.registerTool("crm_convert_lead", {
        title: "Convert lead",
        description: "Convert a Lead into an Account and Contact, and optionally an Opportunity. Use dryRun first. Use crm_update only if the lead should stay a lead.",
        inputSchema: z.strictObject({ id: recordId, createOpportunity: z.boolean().optional(), dryRun }),
        annotations: writeAnn,
      }, wrap("crm_convert_lead", async (args, ctx) => packageCall({ action: "convert_lead", ...args }, ctx.mcpReq.signal)));

      server.registerTool("crm_quote_to_invoice", {
        title: "Quote to invoice",
        description: "Convert one AOS quote into an invoice, copying line items. Use dryRun first. Needs the quote id.",
        inputSchema: z.strictObject({ id: recordId, dryRun }),
        annotations: writeAnn,
      }, wrap("crm_quote_to_invoice", async (args, ctx) => packageCall({ action: "quote_to_invoice", ...args }, ctx.mcpReq.signal)));
    }
  }

  if (hasPackage()) {
    server.registerTool("crm_get_note_attachment", {
      title: "Get note attachment",
      description: "Download the file on one Notes record as base64. Max 2MB. Use when asked for the attached file. Use crm_get for note fields only.",
      inputSchema: z.strictObject({ id: recordId }),
      annotations: readAnn,
    }, wrap("crm_get_note_attachment", async ({ id }, ctx) => packageCall({ action: "get_note_attachment", id }, ctx.mcpReq.signal)));
  }

  if (hasPackage() && flags.allowUpdate) {
    server.registerTool("crm_set_note_attachment", {
      title: "Set note attachment",
      description: "Upload a base64 file onto an existing Notes record. Max 2MB. Needs note id, filename, and file. Use dryRun first. Create the note with crm_create_note if it does not exist.",
      inputSchema: z.strictObject({ id: recordId, filename: z.string().min(1).max(255), file: z.string().min(1), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_set_note_attachment", async (args, ctx) => {
      assertUpdate();
      return packageCall({ action: "set_note_attachment", ...args }, ctx.mcpReq.signal);
    }));
  }

  if (hasPackage()) {
    server.registerTool("crm_preview_template", {
      title: "Preview email template",
      description: "Fill an email template or raw subject/body with values from an optional parent record. Does not send. Use before crm_send_email when send is enabled.",
      inputSchema: z.strictObject({
        email_template_id: recordId.optional(),
        subject: z.string().optional(),
        body: z.string().optional(),
        parent_type: moduleName.optional(),
        parent_id: recordId.optional(),
      }),
      annotations: readAnn,
    }, wrap("crm_preview_template", async (args, ctx) => {
      if (args.parent_type) await assertModule(args.parent_type);
      return packageCall({ action: "preview_template", ...args }, ctx.mcpReq.signal);
    }));
  }

  if (hasPackage() && flags.allowCreate) {
    server.registerTool("crm_generate_pdf", {
      title: "Generate PDF",
      description: "Render a PDF template for Quotes, Invoices, Contracts, Accounts, Contacts, or Leads and save a Document. Needs record id and template_id. Does not email; use crm_email_pdf to send.",
      inputSchema: z.strictObject({ module: moduleName, id: recordId, template_id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_generate_pdf", async (args, ctx) => {
      assertCreate();
      await assertModule(args.module);
      return packageCall({ action: "generate_pdf", ...args }, ctx.mcpReq.signal);
    }));
  }

  // Send stays off until allowSend. Preview does not need this flag.
  if (hasPackage() && flags.allowSend) {
    server.registerTool("crm_send_email", {
      title: "Send email",
      description: "Send email to a recipient through system SMTP, or through outbound_account_id. Can use a template, parent record, and document_id attachment. Use crm_preview_template to check merge first. Use crm_email_pdf to generate and send a PDF.",
      inputSchema: z.strictObject({
        to: z.string().min(3),
        cc: z.string().optional(),
        subject: z.string().optional(),
        body: z.string().optional(),
        email_template_id: recordId.optional(),
        parent_type: moduleName.optional(),
        parent_id: recordId.optional(),
        outbound_account_id: recordId.optional(),
        document_id: recordId.optional(),
        dryRun,
      }),
      annotations: writeAnn,
    }, wrap("crm_send_email", async (args, ctx) => {
      assertSend();
      if (args.parent_type) await assertModule(args.parent_type);
      return packageCall({ action: "send_email", ...args }, ctx.mcpReq.signal);
    }));

    if (flags.allowCreate) {
      server.registerTool("crm_email_pdf", {
        title: "Email PDF",
        description: "Generate a PDF for a supported record, save it as a Document, and email it. Use when asked to send the quote or invoice PDF. Use crm_generate_pdf if the PDF should only be saved.",
        inputSchema: z.strictObject({
          module: moduleName,
          id: recordId,
          template_id: recordId,
          to: z.string().min(3),
          cc: z.string().optional(),
          subject: z.string().optional(),
          body: z.string().optional(),
          email_template_id: recordId.optional(),
          outbound_account_id: recordId.optional(),
          dryRun,
        }),
        annotations: writeAnn,
      }, wrap("crm_email_pdf", async (args, ctx) => {
        assertSend();
        assertCreate();
        await assertModule(args.module);
        return packageCall({ action: "email_pdf", ...args }, ctx.mcpReq.signal);
      }));
    }
  }

  // Delete stays off until allowDelete.
  if (flags.allowDelete) {
    server.registerTool("crm_delete", {
      title: "Delete record",
      description: "Delete one record by module and id. Use only when asked to delete or remove a record. Pass dryRun to preview. Use crm_unlink to remove a relationship only.",
      inputSchema: z.strictObject({ module: moduleName, id: recordId, dryRun }),
      annotations: destroyAnn,
    }, wrap("crm_delete", async ({ module, id, dryRun: preview }, ctx) => {
      assertDelete();
      await assertModule(module);
      if (preview) return { dryRun: true, would_delete: { module, id } };
      return v8(`/module/${module}/${id}`, { method: "DELETE" }, ctx.mcpReq.signal);
    }));
  }

  // Admin tools need the package, allowAdmin, and an admin API user.
  if (hasPackage() && flags.allowAdmin) {
    const adminTools: Array<[string, string, z.ZodTypeAny | undefined, string]> = [
      ["crm_list_email_templates", "list_email_templates", undefined, "List email templates with ids. Use before previewing or sending with a template, or before crm_save_email_template."],
      ["crm_save_email_template", "save_email_template", z.record(z.string(), z.any()), "Create or update an email template: name, subject, body, body_html. Use when asked to add or edit a mail template. Does not send email."],
      ["crm_list_pdf_templates", "list_pdf_templates", undefined, "List PDF templates with ids and module type. Use to find template_id before crm_generate_pdf or crm_email_pdf."],
      ["crm_save_pdf_template", "save_pdf_template", z.record(z.string(), z.any()), "Create or update a PDF template for a module type. Use when asked to add or edit PDF layout. Does not generate a PDF."],
      ["crm_get_smtp", "get_smtp", undefined, "Read system outbound SMTP settings without the password. Use before changing mail server, or to see if SMTP is configured."],
      ["crm_set_smtp", "set_smtp", z.record(z.string(), z.any()), "Change system SMTP host, port, auth, from name, and from address. Also syncs the system outbound account used by send."],
      ["crm_list_inbound_mailboxes", "list_inbound_mailboxes", undefined, "List inbound email mailboxes. Use before editing mailbox settings with crm_save_inbound_mailbox."],
      ["crm_save_inbound_mailbox", "save_inbound_mailbox", z.record(z.string(), z.any()), "Create or update an inbound mailbox: server, user, port, protocol. Use when asked to set up inbound email."],
      ["crm_list_outbound_accounts", "list_outbound_accounts", undefined, "List outbound email accounts, including user SMTP accounts. Use to find outbound_account_id for crm_send_email."],
      ["crm_save_outbound_account", "save_outbound_account", z.record(z.string(), z.any()), "Create or update a user or system outbound email account and its SMTP settings. Use when mail should send from a specific account."],
      ["crm_list_dropdowns", "list_dropdowns", z.strictObject({ name: z.string().optional() }), "List dropdown lists, or one list by name. Use for admin dropdown setup. For a module field's options use crm_get_dropdowns."],
      ["crm_save_dropdown", "save_dropdown", z.strictObject({ name: z.string(), values: z.record(z.string(), z.string()), dryRun }), "Create or replace a dropdown list's values. Use when asked to add status or type options in admin."],
      ["crm_set_field_label", "set_field_label", z.strictObject({ module: moduleName, label: z.string(), value: z.string(), dryRun }), "Change a field's display label in a module language file. Needs module, label key such as LBL_NAME, and the new text."],
      ["crm_add_field", "add_field", z.strictObject({ module: moduleName, name: z.string(), label: z.string().optional(), type: z.string().optional(), dryRun }), "Add a custom field to a module. Needs module and field name; optional label and type. Use when asked to add a new field."],
      ["crm_get_layout", "get_layout", z.strictObject({ module: moduleName, view: z.enum(["list", "edit", "detail", "search"]).optional() }), "Read a module layout for list, edit, detail, or search. Use before crm_save_layout."],
      ["crm_save_layout", "save_layout", z.strictObject({ module: moduleName, view: z.string(), layout: z.any(), dryRun }), "Save a module layout for one view. Read the current layout with crm_get_layout first."],
      ["crm_rename_module", "rename_module", z.strictObject({ module: moduleName, label: z.string(), dryRun }), "Change a module's display label in the UI, such as renaming Accounts. Does not rename the module key."],
      ["crm_configure_tabs", "configure_tabs", z.strictObject({ tabs: z.array(z.string()), dryRun }), "Set which modules appear as top tabs, in order. Pass the full tab module list."],
      ["crm_list_workflows", "list_workflows", undefined, "List workflows with ids and status. Use before crm_save_workflow."],
      ["crm_save_workflow", "save_workflow", z.record(z.string(), z.any()), "Create or update a workflow: name, module, run-on, status. Use when asked to add or change a workflow."],
      ["crm_list_schedulers", "list_schedulers", undefined, "List schedulers with ids and status. Use before crm_save_scheduler."],
      ["crm_save_scheduler", "save_scheduler", z.record(z.string(), z.any()), "Update a scheduler by id, such as Active or Inactive. Use when asked to enable or pause a scheduled job."],
      ["crm_list_currencies", "list_currencies", undefined, "List currencies with ISO codes and rates. Use before crm_save_currency."],
      ["crm_save_currency", "save_currency", z.record(z.string(), z.any()), "Create or update a currency: name, ISO code, symbol, conversion rate, status."],
      ["crm_get_locale", "get_locale", undefined, "Read default language, date format, time format, and currency. Use before crm_set_locale."],
      ["crm_set_locale", "set_locale", z.record(z.string(), z.any()), "Change default language, date format, time format, or currency. Use when asked to change locale settings."],
      ["crm_get_business_hours", "get_business_hours", undefined, "Read business-hours settings. Use before crm_set_business_hours."],
      ["crm_set_business_hours", "set_business_hours", z.record(z.string(), z.any()), "Change business-hours settings. Use when asked to set working hours."],
    ];
    for (const [tool, action, schema, description] of adminTools) {
      const write = action.startsWith("save") || action.startsWith("set") || action.startsWith("add") || action.startsWith("rename") || action.startsWith("configure");
      server.registerTool(tool, {
        title: tool,
        description,
        inputSchema: schema,
        annotations: write ? writeAnn : readAnn,
      }, wrap(tool, async (args, ctx) => {
        if (args?.module) await assertModule(args.module);
        return packageCall({ action, ...(args ?? {}) }, ctx.mcpReq.signal);
      }));
    }
  }

  // Resource and prompts are optional client helpers. Tool calls still go through the same guards.
  server.registerResource("modules", "suitecrm://modules", {
    title: "Modules",
    description: "SuiteCRM modules discovered for the API user. Use crm_list_modules if a tool call is easier.",
    mimeType: "application/json",
  }, async (uri) => ({ contents: [{ uri: uri.href, mimeType: "application/json", text: JSON.stringify(await listAllowedModules()) }] }));

  server.registerPrompt("inspect_module", {
    title: "Inspect module",
    description: "Inspect one SuiteCRM module: list its fields, then search a few records.",
    argsSchema: z.object({ module: z.string() }),
  }, async ({ module }) => ({
    messages: [{ role: "user", content: { type: "text", text: `Inspect SuiteCRM module ${module}. List fields, then search a few records.` } }],
  }));

  server.registerPrompt("pipeline_review", {
    title: "Pipeline review",
    description: "Review open opportunities and what in the sales pipeline needs attention.",
  }, async () => ({
    messages: [{ role: "user", content: { type: "text", text: "Review the SuiteCRM pipeline. Call crm_sales_day or crm_pipeline and summarize what needs attention." } }],
  }));
}
