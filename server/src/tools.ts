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
import { assertCreate, assertDelete, assertLink, assertModule, assertRead, assertSend, assertUpdate, clampLimit, jsonResult, listAllowedModules, rejectSql } from "./guards.ts";
import {
  compactRecord,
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

/** True when V8 hides a module that the package can still read, such as ProjectTask. */
function v8ModuleHidden(error: unknown): boolean {
  return /does not have access to this module/i.test(String(error));
}

/** Convert crm_search field filters into the package query filter shape. */
function queryFilter(filters: Record<string, Record<string, string>>): Record<string, unknown> | undefined {
  const parts: Array<Record<string, unknown>> = [];
  for (const [field, expr] of Object.entries(filters)) {
    for (const [op, value] of Object.entries(expr)) parts.push({ field, op, value });
  }
  if (parts.length === 0) return undefined;
  if (parts.length === 1) return parts[0];
  return { and: parts };
}

/** Shared V8 list helper used by search, count, calendar, and job tools. */
async function search(module: string, filters: Record<string, Record<string, string>>, size: number, sort?: string, signal?: AbortSignal, page?: number, fields?: string[]) {
  assertRead();
  await assertModule(module);
  try {
    const payload = await v8<{ data?: any[]; meta?: any }>(listQuery({ module, filters, size, sort, page, fields }), {}, signal);
    return unwrapList(payload, fields);
  } catch (error) {
    if (!hasPackage() || !v8ModuleHidden(error)) throw error;
    // ponytail: package query has no page cursor; fallback returns the first page only
    const queried = await packageCall<{ rows?: Array<Record<string, unknown>>; count?: number }>({
      action: "query",
      module,
      fields: fields?.length ? fields : ["name"],
      filter: queryFilter(filters),
      sort,
      limit: size,
    }, signal);
    return { records: queried.rows ?? [], meta: { "records-on-this-page": queried.count ?? (queried.rows ?? []).length } };
  }
}

/** V8 field metadata, or package field_defs when V8 hides the module. */
async function moduleFields(module: string, signal?: AbortSignal) {
  try {
    return await v8<{ data?: { attributes?: Record<string, unknown> } }>(`/meta/fields/${module}`, {}, signal);
  } catch (error) {
    if (!hasPackage() || !v8ModuleHidden(error)) throw error;
    return packageCall<{ data?: { attributes?: Record<string, unknown> } }>({ action: "get_fields", module }, signal);
  }
}

/** One V8 record, or a package row when V8 hides the module. */
async function moduleRecord(module: string, id: string, signal?: AbortSignal) {
  try {
    return unwrapOne(await v8(`/module/${module}/${id}`, {}, signal));
  } catch (error) {
    if (!hasPackage() || !v8ModuleHidden(error)) throw error;
    return packageCall<Record<string, unknown>>({ action: "get_record", module, id }, signal);
  }
}

export function registerTools(server: McpServer): void {
  const readAnn = { readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: true };
  const writeAnn = { readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: true };
  const destroyAnn = { readOnlyHint: false, destructiveHint: true, idempotentHint: true, openWorldHint: true };

  // Always listed so a client can see which flags and package tools exist.
  server.registerTool("crm_server_info", {
    title: "CRM server info",
    description: "Call this first when a needed tool is missing from the list. Returns SuiteCRM series, whether the package is installed, and which read/create/update/delete/admin/send flags are on. For SuiteCRM, PHP, database, disk, and scheduler health use crm_instance_health.",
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
    description: "Return the SuiteCRM API user this MCP is logged in as. Call this when asked who is connected or whose ACL applies. For other users and assignment ids use crm_list_users.",
    annotations: readAnn,
  }, wrap("crm_whoami", async (_a, ctx) => {
    const me = unwrapOne(await v8("/current-user", {}, ctx.mcpReq.signal)) as Record<string, unknown> | null;
    if (!me) return null;
    return compactRecord(me, ["id", "user_name", "full_name", "name", "first_name", "last_name", "is_admin", "status"]);
  }));

  server.registerTool("crm_list_modules", {
    title: "List modules",
    description: "List SuiteCRM modules this API user can use, including deployed custom modules. Call this when the module name is unclear. For field names use crm_get_fields. This is not the MCP tool list.",
    annotations: readAnn,
  }, wrap("crm_list_modules", async () => ({ modules: await listAllowedModules() })));

  server.registerTool("crm_get_fields", {
    title: "Get fields",
    description: "List every field and type on one module. Call this before search, create, or update when field names are unknown. For a partial field name use crm_find_fields.",
    inputSchema: z.strictObject({ module: moduleName }),
    annotations: readAnn,
  }, wrap("crm_get_fields", async ({ module }, ctx) => {
    await assertModule(module);
    return moduleFields(module, ctx.mcpReq.signal);
  }));

  server.registerTool("crm_find_fields", {
    title: "Find fields",
    description: "Find field names on one module that contain a substring, such as email, status, or progress. Call this when the person names a field loosely. For every field use crm_get_fields.",
    inputSchema: z.strictObject({ module: moduleName, query: z.string().min(1) }),
    annotations: readAnn,
  }, wrap("crm_find_fields", async ({ module, query }, ctx) => {
    await assertModule(module);
    const meta = await moduleFields(module, ctx.mcpReq.signal);
    const attrs = meta.data?.attributes ?? {};
    const q = query.toLowerCase();
    return { fields: Object.keys(attrs).filter((name) => name.toLowerCase().includes(q)) };
  }));

  server.registerTool("crm_get_dropdowns", {
    title: "Get dropdowns",
    description: "Read allowed values for one enum field on a module, such as Opportunities.sales_stage or a custom status. Call this before writing a dropdown value. For the raw dropdown list use crm_list_dropdowns.",
    inputSchema: z.strictObject({ module: moduleName, field: z.string() }),
    annotations: readAnn,
  }, wrap("crm_get_dropdowns", async ({ module, field }, ctx) => {
    await assertModule(module);
    if (hasPackage()) return packageCall({ action: "get_dropdowns", module, field }, ctx.mcpReq.signal);
    const meta = await v8<any>(`/meta/fields/${module}`, {}, ctx.mcpReq.signal);
    const def = meta.data?.attributes?.[field];
    return { module, field, options: def?.options ?? {} };
  }));

  server.registerTool("crm_list_users", {
    title: "List users",
    description: "List SuiteCRM users as id, name, and user_name. Call this to pick assigned_user_id before crm_assign. For the logged-in API user use crm_whoami. To create or edit a user use crm_save_user.",
    inputSchema: z.strictObject({ include_inactive: z.boolean().optional() }),
    annotations: readAnn,
  }, wrap("crm_list_users", async (args, ctx) => {
    if (hasPackage()) return packageCall({ action: "list_users", include_inactive: args?.include_inactive }, ctx.mcpReq.signal);
    const payload = await v8<{ data?: any[] }>(listQuery({ module: "Users", size: 100 }), {}, ctx.mcpReq.signal);
    return {
      users: (payload.data ?? []).map((row) => ({
        id: row.id,
        name: row.attributes?.name || [row.attributes?.first_name, row.attributes?.last_name].filter(Boolean).join(" ") || row.attributes?.user_name,
        user_name: row.attributes?.user_name,
      })),
    };
  }));

  server.registerTool("crm_search", {
    title: "Search records",
    description: "Search one module with field filters, e.g. module=Accounts filters={name:{like:'%Cafe%'}}. Pass page to walk past the first page. Call this when the module and field are known. For a name fragment across modules use crm_search_text, for group-by or related fields use crm_query, and for a known id use crm_get.",
    inputSchema: z.strictObject({
      module: moduleName,
      filters: z.record(z.string(), z.record(z.string(), z.string())).optional(),
      sort: z.string().optional(),
      limit: z.number().int().min(1).max(100).optional(),
      page: z.number().int().min(1).optional(),
      fields: z.array(z.string()).optional(),
    }),
    annotations: readAnn,
  }, wrap("crm_search", async ({ module, filters, sort, limit, page, fields }, ctx) => {
    rejectSql(JSON.stringify(filters ?? {}));
    return search(module, filters ?? {}, clampLimit(limit), sort, ctx.mcpReq.signal, page, fields);
  }));

  server.registerTool("crm_search_text", {
    title: "Text search",
    description: "Find records by a name, email, or phone fragment across modules. Default modules: Accounts, Contacts, Leads, Opportunities, Cases. Call this when the person gives a name and the module is unclear. For a known module and field use crm_search. For an exact email use crm_find_by_email.",
    inputSchema: z.strictObject({ query: z.string().min(1), modules: z.array(moduleName).optional(), limit: z.number().optional() }),
    annotations: readAnn,
  }, wrap("crm_search_text", async ({ query, modules, limit }, ctx) => {
    rejectSql(query);
    if (hasPackage()) return packageCall({ action: "global_search", query, modules, limit: clampLimit(limit) }, ctx.mcpReq.signal);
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
    description: "Fetch one record by module and id, with its fields. Call this after search when the person asks for details of a known record. For several ids use crm_get_many. For linked records use crm_get_related or crm_account_360.",
    inputSchema: z.strictObject({ module: moduleName, id: recordId }),
    annotations: readAnn,
  }, wrap("crm_get", async ({ module, id }, ctx) => {
    await assertModule(module);
    return moduleRecord(module, id, ctx.mcpReq.signal);
  }));

  server.registerTool("crm_get_many", {
    title: "Get many",
    description: "Fetch up to 50 records from one module by id. Call this when several ids are already known. Use crm_search when the ids must be found first. For one id use crm_get.",
    inputSchema: z.strictObject({ module: moduleName, ids: z.array(recordId).min(1).max(50) }),
    annotations: readAnn,
  }, wrap("crm_get_many", async ({ module, ids }, ctx) => {
    await assertModule(module);
    const records = [];
    for (const id of ids) records.push(await moduleRecord(module, id, ctx.mcpReq.signal));
    return { records };
  }));

  server.registerTool("crm_count", {
    title: "Count records",
    description: "Return how many records a module has, optionally with the same field filters as crm_search. Call this for how-many questions on one module. For counts on Accounts, Contacts, Leads, Opportunities, and Cases use crm_overview. For grouped totals use crm_query.",
    inputSchema: z.strictObject({ module: moduleName, filters: z.record(z.string(), z.record(z.string(), z.string())).optional() }),
    annotations: readAnn,
  }, wrap("crm_count", async ({ module, filters }, ctx) => {
    if (hasPackage() && !filters) {
      const counted = await packageCall<{ rows?: Array<{ total?: number }> }>({ action: "query", module, fields: ["name"], aggregate: [{ fn: "count", as: "total" }] }, ctx.mcpReq.signal);
      return { module, total: counted.rows?.[0]?.total ?? 0 };
    }
    const result = await search(module, filters ?? {}, 1, undefined, ctx.mcpReq.signal);
    const pages = Number(result.meta["total-pages"] ?? 0);
    return { module, total: result.meta["total-records"] ?? (pages || result.records.length), meta: result.meta };
  }));

  server.registerTool("crm_find_by_email", {
    title: "Find by email",
    description: "Find Contacts or Leads whose email1 equals this address. Call this when the person gives an exact email. Default module is Contacts. For a name or email fragment use crm_search_text.",
    inputSchema: z.strictObject({ email: z.string().email(), module: z.enum(["Contacts", "Leads"]).default("Contacts") }),
    annotations: readAnn,
  }, wrap("crm_find_by_email", async ({ email, module }, ctx) => search(module, { email1: { eq: email } }, 20, undefined, ctx.mcpReq.signal)));

  server.registerTool("crm_get_related", {
    title: "Get related",
    description: "List records linked to one parent, such as Accounts contacts or opportunities. Needs module, parent id, and link name. Call this when the actual related rows are needed. If the link name is unknown use crm_list_relationships. For counts only use crm_relationship_counts.",
    inputSchema: z.strictObject({ module: moduleName, id: recordId, link: z.string(), limit: z.number().optional() }),
    annotations: readAnn,
  }, wrap("crm_get_related", async ({ module, id, link, limit }, ctx) => {
    await assertModule(module);
    assertLink(link);
    const payload = await v8<{ data?: any[] }>(`/module/${module}/${id}/relationships/${encodeURIComponent(link)}?page[size]=${clampLimit(limit)}`, {}, ctx.mcpReq.signal);
    return unwrapList(payload);
  }));

  server.registerTool("crm_relationship_counts", {
    title: "Relationship counts",
    description: "Count related records for up to 10 links on one parent, such as contacts and opportunities on an Account. Call this when only the related counts are needed. Use crm_get_related when the actual related rows are needed.",
    inputSchema: z.strictObject({ module: moduleName, id: recordId, links: z.array(z.string()).min(1).max(10) }),
    annotations: readAnn,
  }, wrap("crm_relationship_counts", async ({ module, id, links }, ctx) => {
    await assertModule(module);
    const counts: Record<string, number> = {};
    for (const link of links) {
      assertLink(link);
      const related = unwrapList(await v8(`/module/${module}/${id}/relationships/${encodeURIComponent(link)}?page[size]=1`, {}, ctx.mcpReq.signal));
      counts[link] = Number(related.meta["total-records"] ?? related.records.length);
    }
    return { id, counts };
  }));

  server.registerTool("crm_get_recent", {
    title: "Recent records",
    description: "List recently modified records in one module, newest first. Call this for latest accounts, leads, or custom-module rows. Use crm_search when there is a field condition.",
    inputSchema: z.strictObject({ module: moduleName, limit: z.number().optional() }),
    annotations: readAnn,
  }, wrap("crm_get_recent", async ({ module, limit }, ctx) => search(module, {}, clampLimit(limit), "-date_modified", ctx.mcpReq.signal)));

  server.registerTool("crm_upcoming_activities", {
    title: "Upcoming activities",
    description: "List planned meetings, planned calls, and tasks that are not Completed. Call this for what is coming up with no date range. For a start and end date use crm_calendar. For history on one parent record use crm_record_activities.",
    inputSchema: z.strictObject({ assigned_user_id: recordId.optional() }),
    annotations: readAnn,
  }, wrap("crm_upcoming_activities", async ({ assigned_user_id }, ctx) => {
    const owner = assigned_user_id ? { assigned_user_id: { eq: assigned_user_id } } : {};
    return {
      meetings: await search("Meetings", { status: { eq: "Planned" }, ...owner }, 20, "date_start", ctx.mcpReq.signal),
      calls: await search("Calls", { status: { eq: "Planned" }, ...owner }, 20, "date_start", ctx.mcpReq.signal),
      tasks: await search("Tasks", { status: { neq: "Completed" }, ...owner }, 20, "date_due", ctx.mcpReq.signal),
    };
  }));

  server.registerTool("crm_calendar", {
    title: "Calendar",
    description: "List meetings, calls, and tasks whose dates fall between start and end. Pass CRM datetime strings. Call this when a date range was given. Use crm_upcoming_activities when no date was given. For one user's calendar use crm_user_calendar.",
    inputSchema: z.strictObject({ start: z.string(), end: z.string(), assigned_user_id: recordId.optional() }),
    annotations: readAnn,
  }, wrap("crm_calendar", async ({ start, end, assigned_user_id }, ctx) => {
    const owner = assigned_user_id ? { assigned_user_id: { eq: assigned_user_id } } : {};
    return {
      meetings: await search("Meetings", { date_start: { gte: start, lte: end }, ...owner }, 50, "date_start", ctx.mcpReq.signal),
      calls: await search("Calls", { date_start: { gte: start, lte: end }, ...owner }, 50, "date_start", ctx.mcpReq.signal),
      tasks: await search("Tasks", { date_due: { gte: start, lte: end }, ...owner }, 50, "date_due", ctx.mcpReq.signal),
    };
  }));

  server.registerTool("crm_record_activities", {
    title: "Record activities",
    description: "List calls, meetings, tasks, and notes linked to one parent record. Call this for activity history on an account, contact, or other parent. For the whole CRM use crm_upcoming_activities. For every related link use crm_record_footprint.",
    inputSchema: z.strictObject({ module: moduleName, id: recordId }),
    annotations: readAnn,
  }, wrap("crm_record_activities", async ({ module, id }, ctx) => {
    await assertModule(module);
    const links = ["calls", "meetings", "tasks", "notes"];
    if (hasPackage()) {
      const footprint = await packageCall<{ links?: Record<string, unknown> }>({ action: "record_footprint", module, id, links }, ctx.mcpReq.signal);
      const found = footprint.links ?? {};
      return Object.fromEntries(links.map((link) => [link, found[link] ?? []]));
    }
    const out: Record<string, unknown> = {};
    for (const link of links) {
      try {
        out[link] = unwrapList(await v8(`/module/${module}/${id}/relationships/${encodeURIComponent(link)}?page[size]=20`, {}, ctx.mcpReq.signal));
      } catch {
        out[link] = { records: [] };
      }
    }
    return out;
  }));

  server.registerTool("crm_list_case_updates", {
    title: "Case updates",
    description: "List AOP case-update rows for one Case id. Call this when asked for the case thread or updates. To add a note use crm_add_case_update. For the case fields use crm_get.",
    inputSchema: z.strictObject({ id: recordId }),
    annotations: readAnn,
  }, wrap("crm_list_case_updates", async ({ id }, ctx) => {
    if (hasPackage()) return packageCall({ action: "list_case_updates", id }, ctx.mcpReq.signal);
    try {
      return unwrapList(await v8(`/module/Cases/${id}/relationships/aop_case_updates?page[size]=50`, {}, ctx.mcpReq.signal));
    } catch {
      return { records: [], note: "No case-updates link on this instance." };
    }
  }));

  server.registerTool("crm_pipeline", {
    title: "Pipeline",
    description: "List opportunities whose sales_stage is not Closed Lost, highest amount first. Call this for pipeline or open deals. For deals plus meetings and tasks use crm_sales_day. For deals not modified in N days use crm_stalled_deals.",
    annotations: readAnn,
  }, wrap("crm_pipeline", async (_a, ctx) => search("Opportunities", { sales_stage: { neq: "Closed Lost" } }, 50, "-amount", ctx.mcpReq.signal)));

  server.registerTool("crm_open_cases", {
    title: "Open cases",
    description: "List cases whose state is not Closed, newest first. Call this for open support tickets. For oldest-first today's queue use crm_service_day. For cases older than N days use crm_case_aging. For hour-based SLA breaches use crm_sla_breaches.",
    annotations: readAnn,
  }, wrap("crm_open_cases", async (_a, ctx) => search("Cases", { state: { neq: "Closed" } }, 50, "-date_entered", ctx.mcpReq.signal)));

  server.registerTool("crm_overview", {
    title: "Overview",
    description: "Return record counts for Accounts, Contacts, Leads, Opportunities, and Cases. Call this for a high-level how-many snapshot of those five modules. For one module, with optional filters, use crm_count.",
    annotations: readAnn,
  }, wrap("crm_overview", async (_a, ctx) => {
    const modules = ["Accounts", "Contacts", "Leads", "Opportunities", "Cases"];
    const counts: Record<string, unknown> = {};
    for (const module of modules) {
      if (hasPackage()) {
        const counted = await packageCall<{ rows?: Array<{ total?: number }> }>({ action: "query", module, fields: ["name"], aggregate: [{ fn: "count", as: "total" }] }, ctx.mcpReq.signal);
        counts[module] = counted.rows?.[0]?.total ?? 0;
      } else {
        const result = await search(module, {}, 1, undefined, ctx.mcpReq.signal);
        counts[module] = result.meta["total-records"] ?? result.meta["total-pages"] ?? result.records.length;
      }
    }
    return counts;
  }));

  server.registerTool("crm_breakdown", {
    title: "Breakdown",
    description: "Count fetched rows of one module by one field, such as Accounts by account_type. Uses up to 100 rows. Call this for a quick split of recent rows. For filtered group-by and aggregations use crm_query.",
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
    description: "Fetch two records from the same module side by side. Call this when asked what differs between two known ids. To find records that share a name or email use crm_find_duplicates.",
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
    description: "Find records in one module where a field equals a value, such as the same name or email. Call this before creating a possible duplicate when the match is exact. For similar name, email, or phone use crm_fuzzy_duplicates.",
    inputSchema: z.strictObject({ module: moduleName, field: z.string(), value: z.string() }),
    annotations: readAnn,
  }, wrap("crm_find_duplicates", async ({ module, field, value }, ctx) => search(module, { [field]: { eq: value } }, 20, undefined, ctx.mcpReq.signal)));

  server.registerTool("crm_list_reports", {
    title: "List reports",
    description: "List saved SuiteCRM reports with ids. Call this to find a report id, then crm_run_report to execute it. To export report rows as CSV use crm_export_report. To create a report use crm_save_report.",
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
      description: "Read-only JSON query on one module: nested and/or filters, one relationship hop, groupBy, and aggregations. Max 100 rows. No SQL. Call this when crm_search filters are not enough, including custom modules. For a plain field filter use crm_search.",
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
      description: "For one Account id, return the account plus contacts, opportunities, cases, meetings, and tasks. Call this when asked for everything about this account. Needs the Accounts id. For another module's related records use crm_record_footprint.",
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
      description: "Sales briefing: opportunities not Closed Lost, planned meetings, and tasks not Completed. Call this when asked what sales should do today. For deals only use crm_pipeline. For one deal use crm_deal_briefing.",
      annotations: readAnn,
    }, wrap("crm_sales_day", async (_a, ctx) => ({
      pipeline: await search("Opportunities", { sales_stage: { neq: "Closed Lost" } }, 20, "-amount", ctx.mcpReq.signal),
      meetings: await search("Meetings", { status: { eq: "Planned" } }, 20, "date_start", ctx.mcpReq.signal),
      tasks: await search("Tasks", { status: { neq: "Completed" } }, 20, "date_due", ctx.mcpReq.signal),
    })));

    server.registerTool("crm_service_day", {
      title: "Service day",
      description: "List cases whose state is not Closed, oldest entered first. Call this for today's support queue. For newest-first open tickets use crm_open_cases. For cases older than N days use crm_case_aging. For workload by assignee use crm_support_workload.",
      annotations: readAnn,
    }, wrap("crm_service_day", async (_a, ctx) => search("Cases", { state: { neq: "Closed" } }, 50, "date_entered", ctx.mcpReq.signal)));

    server.registerTool("crm_followup_queue", {
      title: "Follow-up queue",
      description: "List unconverted leads and contacts sorted by date_modified, for people who may need a call. Call this for a follow-up list. Use crm_stale_leads when the ask is leads untouched for N days.",
      annotations: readAnn,
    }, wrap("crm_followup_queue", async (_a, ctx) => ({
      leads: await search("Leads", { status: { neq: "Converted" } }, 20, "date_modified", ctx.mcpReq.signal),
      contacts: await search("Contacts", {}, 20, "date_modified", ctx.mcpReq.signal),
    })));

    server.registerTool("crm_stale_leads", {
      title: "Stale leads",
      description: "List leads not Converted whose date_modified is older than N days. Default 14. Call this when asked which leads went cold. For a broader follow-up list of leads and contacts use crm_followup_queue.",
      inputSchema: z.strictObject({ days: z.number().int().min(1).max(365).default(14) }),
      annotations: readAnn,
    }, wrap("crm_stale_leads", async ({ days }, ctx) => {
      const cutoff = new Date(Date.now() - days * 86400000).toISOString().slice(0, 19).replace("T", " ");
      return search("Leads", { date_modified: { lte: cutoff }, status: { neq: "Converted" } }, 50, "date_modified", ctx.mcpReq.signal);
    }));

    server.registerTool("crm_case_aging", {
      title: "Case aging",
      description: "List cases whose state is not Closed and date_entered is older than N days. Default 7. Call this for aging or overdue cases. For all open cases use crm_open_cases. For cases older than N hours use crm_sla_breaches.",
      inputSchema: z.strictObject({ days: z.number().int().min(1).max(365).default(7) }),
      annotations: readAnn,
    }, wrap("crm_case_aging", async ({ days }, ctx) => {
      const cutoff = new Date(Date.now() - days * 86400000).toISOString().slice(0, 10);
      return search("Cases", { date_entered: { lte: cutoff }, state: { neq: "Closed" } }, 50, "date_entered", ctx.mcpReq.signal);
    }));

    server.registerTool("crm_run_report", {
      title: "Run report",
      description: "Run one saved SuiteCRM report by id and return rows. Get the id from crm_list_reports first. Call this when asked to run or show a saved report. For CSV output use crm_export_report. Does not accept SQL.",
      inputSchema: z.strictObject({ id: recordId }),
      annotations: readAnn,
    }, wrap("crm_run_report", async ({ id }, ctx) => packageCall({ action: "run_report", id }, ctx.mcpReq.signal)));
  }

  // Create tools. dryRun returns the planned write and does not save.
  if (flags.allowCreate) {
    server.registerTool("crm_create", {
      title: "Create record",
      description: "Create a record in one module from field attributes. Call this for a new account, contact, lead, campaign, target list, or custom-module row. Pass dryRun to preview. For calls, meetings, tasks, and notes use crm_log_call, crm_schedule_meeting, crm_create_task, or crm_create_note. For CSV rows use crm_import.",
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
      description: "Create a Call marked Held, outbound, starting now. Call this when the person says they called someone. Optional parent_type and parent_id link it to a record. To book a future meeting use crm_schedule_meeting.",
      inputSchema: z.strictObject({ name: z.string(), parent_type: z.string().optional(), parent_id: z.string().optional(), description: z.string().optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_log_call", async (args, ctx) => {
      if (args.parent_type) await assertModule(args.parent_type);
      if (args.dryRun) return { dryRun: true, would_create: args };
      return unwrapOne(await v8("/module", { method: "POST", body: JSON.stringify({ data: { type: "Calls", attributes: { ...args, status: "Held", direction: "Outbound", duration_hours: 0, duration_minutes: 15, date_start: new Date().toISOString().slice(0, 19).replace("T", " ") } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_schedule_meeting", {
      title: "Schedule meeting",
      description: "Create a Meeting marked Planned. Requires name and date_start. Call this when asked to book or schedule a meeting. Optional parent_type and parent_id. To invite people use crm_add_invitee. To move an existing meeting use crm_reschedule.",
      inputSchema: z.strictObject({ name: z.string(), date_start: z.string(), duration_hours: z.number().optional(), parent_type: z.string().optional(), parent_id: z.string().optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_schedule_meeting", async (args, ctx) => {
      if (args.parent_type) await assertModule(args.parent_type);
      if (args.dryRun) return { dryRun: true, would_create: args };
      return unwrapOne(await v8("/module", { method: "POST", body: JSON.stringify({ data: { type: "Meetings", attributes: { status: "Planned", duration_hours: 1, duration_minutes: 0, ...args } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_create_task", {
      title: "Create task",
      description: "Create a Task marked Not Started. Call this for a to-do or follow-up. Optional date_due, parent_type, and parent_id. For a repeating series use crm_create_recurring_tasks. To complete a task use crm_close_task.",
      inputSchema: z.strictObject({ name: z.string(), date_due: z.string().optional(), parent_type: z.string().optional(), parent_id: z.string().optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_create_task", async (args, ctx) => {
      if (args.parent_type) await assertModule(args.parent_type);
      if (args.dryRun) return { dryRun: true, would_create: args };
      return unwrapOne(await v8("/module", { method: "POST", body: JSON.stringify({ data: { type: "Tasks", attributes: { status: "Not Started", ...args } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_create_note", {
      title: "Create note",
      description: "Create a Note, optionally linked with parent_type and parent_id. Call this for a comment or remark on a record. For a case thread note use crm_add_case_update. To attach a file after the note exists use crm_set_note_attachment.",
      inputSchema: z.strictObject({ name: z.string(), description: z.string().optional(), parent_type: z.string().optional(), parent_id: z.string().optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_create_note", async (args, ctx) => {
      if (args.parent_type) await assertModule(args.parent_type);
      if (args.dryRun) return { dryRun: true, would_create: args };
      return unwrapOne(await v8("/module", { method: "POST", body: JSON.stringify({ data: { type: "Notes", attributes: args } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_duplicate_record", {
      title: "Duplicate record",
      description: "Copy one record in the same module, optionally with a new name. Call this when asked to clone or duplicate a record. Does not copy related records. To merge duplicates instead use crm_merge_records.",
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
      description: "Create or update up to 100 records in one module. Each row needs attributes, and id to update. Pass dryRun to preview. Call this for a list of JSON records. For CSV text use crm_import. For a single record use crm_create or crm_update.",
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
      description: "Patch fields on an existing record by module and id. Call this to edit fields, change status, or update a custom-module row. Pass dryRun to preview. To change owner only use crm_assign. To set the same fields on many ids use crm_mass_update.",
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
      description: "Relate two existing records, such as attach a contact to an account. Needs module, id, link name, related_id, and related_module. Call this when both records already exist. If the link name is unknown use crm_list_relationships. To remove the link use crm_unlink.",
      inputSchema: z.strictObject({ module: moduleName, id: recordId, link: z.string(), related_id: recordId, related_module: moduleName, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_link", async (args, ctx) => {
      await assertModule(args.module);
      await assertModule(args.related_module);
      assertLink(args.link);
      if (args.dryRun) return { dryRun: true, would_link: args };
      return v8(`/module/${args.module}/${args.id}/relationships/${encodeURIComponent(args.link)}`, {
        method: "POST",
        body: JSON.stringify({ data: { type: args.related_module, id: args.related_id } }),
      }, ctx.mcpReq.signal);
    }));

    server.registerTool("crm_unlink", {
      title: "Unlink records",
      description: "Remove a relationship between two records. Does not delete either record. Needs module, id, link, and related_id. Call this when asked to detach or unlink records. To delete a record use crm_delete.",
      inputSchema: z.strictObject({ module: moduleName, id: recordId, link: z.string(), related_id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_unlink", async (args, ctx) => {
      await assertModule(args.module);
      assertLink(args.link);
      if (args.dryRun) return { dryRun: true, would_unlink: args };
      return v8(`/module/${args.module}/${args.id}/relationships/${encodeURIComponent(args.link)}/${args.related_id}`, { method: "DELETE" }, ctx.mcpReq.signal);
    }));

    server.registerTool("crm_assign", {
      title: "Assign record",
      description: "Set assigned_user_id on one record. Get the user id from crm_list_users first. Call this when asked to assign or reassign ownership. To add a Security Suite group instead use crm_add_to_security_group.",
      inputSchema: z.strictObject({ module: moduleName, id: recordId, assigned_user_id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_assign", async ({ module, id, assigned_user_id, dryRun: preview }, ctx) => {
      await assertModule(module);
      if (preview) return { dryRun: true, would_update: { module, id, assigned_user_id } };
      return unwrapOne(await v8("/module", { method: "PATCH", body: JSON.stringify({ data: { type: module, id, attributes: { assigned_user_id } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_close_task", {
      title: "Close task",
      description: "Mark one Task Completed by id. Call this when asked to close, finish, or complete a task. To create a task use crm_create_task.",
      inputSchema: z.strictObject({ id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_close_task", async ({ id, dryRun: preview }, ctx) => {
      if (preview) return { dryRun: true, would_update: { id, status: "Completed" } };
      return unwrapOne(await v8("/module", { method: "PATCH", body: JSON.stringify({ data: { type: "Tasks", id, attributes: { status: "Completed" } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_update_opportunity_stage", {
      title: "Update opportunity stage",
      description: "Set sales_stage on one Opportunity. Call this when a deal moves stage, such as Qualification or Closed Won. Check allowed values with crm_get_dropdowns. For other opportunity fields use crm_update.",
      inputSchema: z.strictObject({ id: recordId, sales_stage: z.string(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_update_opportunity_stage", async ({ id, sales_stage, dryRun: preview }, ctx) => {
      if (preview) return { dryRun: true, would_update: { id, sales_stage } };
      return unwrapOne(await v8("/module", { method: "PATCH", body: JSON.stringify({ data: { type: "Opportunities", id, attributes: { sales_stage } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_add_case_update", {
      title: "Add case update",
      description: "Add a note on a Case as a case update. Call this when support should reply or log progress on a ticket. Needs case id and note text. To read the thread use crm_list_case_updates. To close the ticket use crm_close_case.",
      inputSchema: z.strictObject({ id: recordId, note: z.string(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_add_case_update", async ({ id, note, dryRun: preview }, ctx) => {
      if (preview) return { dryRun: true, would_create: { parent_type: "Cases", parent_id: id, description: note } };
      return unwrapOne(await v8("/module", { method: "POST", body: JSON.stringify({ data: { type: "Notes", attributes: { name: "Case update", description: note, parent_type: "Cases", parent_id: id } } }) }, ctx.mcpReq.signal));
    }));

    server.registerTool("crm_close_case", {
      title: "Close case",
      description: "Set one Case state and status to Closed. Call this when asked to close or resolve a ticket. To add a closing note first use crm_add_case_update.",
      inputSchema: z.strictObject({ id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_close_case", async ({ id, dryRun: preview }, ctx) => {
      if (preview) return { dryRun: true, would_update: { id, state: "Closed", status: "Closed" } };
      return unwrapOne(await v8("/module", { method: "PATCH", body: JSON.stringify({ data: { type: "Cases", id, attributes: { state: "Closed", status: "Closed" } } }) }, ctx.mcpReq.signal));
    }));

    if (hasPackage()) {
      server.registerTool("crm_convert_lead", {
        title: "Convert lead",
        description: "Convert a Lead into an Account and Contact, and optionally an Opportunity. Pass account_id or contact_id to reuse existing records. Pass dryRun to preview. Call this when asked to convert a lead. For a Prospect/Target use crm_convert_target.",
        inputSchema: z.strictObject({ id: recordId, createOpportunity: z.boolean().optional(), account_id: recordId.optional(), contact_id: recordId.optional(), dryRun }),
        annotations: writeAnn,
      }, wrap("crm_convert_lead", async (args, ctx) => packageCall({ action: "convert_lead", ...args }, ctx.mcpReq.signal)));

      server.registerTool("crm_quote_to_invoice", {
        title: "Quote to invoice",
        description: "Convert one AOS quote into an invoice, copying line items. Pass dryRun to preview. Needs the quote id. Call this when asked to invoice a quote. To make a contract instead use crm_quote_to_contract.",
        inputSchema: z.strictObject({ id: recordId, dryRun }),
        annotations: writeAnn,
      }, wrap("crm_quote_to_invoice", async (args, ctx) => packageCall({ action: "quote_to_invoice", ...args }, ctx.mcpReq.signal)));
    }
  }

  if (hasPackage()) {
    server.registerTool("crm_get_note_attachment", {
      title: "Get note attachment",
      description: "Download the file on one Notes record as base64. Max 2MB. Call this when asked for a note attachment. For note fields only use crm_get. For a Documents file use crm_get_document.",
      inputSchema: z.strictObject({ id: recordId }),
      annotations: readAnn,
    }, wrap("crm_get_note_attachment", async ({ id }, ctx) => packageCall({ action: "get_note_attachment", id }, ctx.mcpReq.signal)));
  }

  if (hasPackage() && flags.allowUpdate) {
    server.registerTool("crm_set_note_attachment", {
      title: "Set note attachment",
      description: "Upload a base64 file onto an existing Notes record. Max 2MB. Needs note id, filename, and file. Pass dryRun to preview. Call this to attach a file to a note. Create the note with crm_create_note if it does not exist. To store a Documents file use crm_set_document.",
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
      description: "Fill an email template or raw subject/body with values from an optional parent record. Does not send. Call this to preview merge fields. Find template ids with crm_list_email_templates. To send the mail use crm_send_email when send is enabled.",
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
      description: "Render a PDF template for Quotes, Invoices, Contracts, Accounts, Contacts, or Leads and save a Document. Needs module, record id, and template_id from crm_list_pdf_templates. Call this when asked to generate or save a PDF. To generate and email it use crm_email_pdf.",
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
      description: "Send email to a recipient through system SMTP, or through outbound_account_id. Needs to, and subject/body or email_template_id. Can attach document_id. Call this when asked to send a one-off email. Preview merge with crm_preview_template. To generate and email a PDF use crm_email_pdf.",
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
        description: "Generate a PDF for a supported record, save it as a Document, and email it. Needs module, id, template_id, and to. Subject and body default if omitted. Call this when asked to send the quote or invoice PDF. If the PDF should only be saved use crm_generate_pdf.",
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
      description: "Delete one record by module and id. Call this only when asked to delete or remove a record. Pass dryRun to preview. To remove a relationship and keep both records use crm_unlink.",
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
    const adminTools: Array<[string, string, z.ZodTypeAny | undefined, string, string]> = [
      ["crm_save_email_template", "save_email_template", z.record(z.string(), z.any()), "Save email template", "Create or update an email template. Pass name, subject, and body or body_html; pass id to edit. Call this when asked to add or edit a mail template. Does not send. To list templates use crm_list_email_templates."],
      ["crm_save_pdf_template", "save_pdf_template", z.record(z.string(), z.any()), "Save PDF template", "Create or update a PDF template. Pass name and type such as AOS_Quotes; pass id to edit. Call this when asked to add or edit a PDF layout. Does not generate a PDF. To list templates use crm_list_pdf_templates."],
      ["crm_save_user", "save_user", z.record(z.string(), z.any()), "Save user", "Create or update a SuiteCRM user. Pass user_name, first_name, last_name, status, email1, and optional password; pass id to edit. Call this when asked to add or edit a user. Password is not returned. To list users use crm_list_users."],
      ["crm_list_roles", "list_roles", undefined, "List roles", "List ACL roles with ids. Call this before crm_assign_role or crm_save_role_permissions when a role id is needed. To create a role use crm_save_role."],
      ["crm_assign_role", "assign_role", z.strictObject({ user_id: recordId, role_id: recordId, dryRun }), "Assign role", "Assign an ACL role to a SuiteCRM user. Needs user_id and role_id from crm_list_users and crm_list_roles. Call this when a user needs a role. To change module access on the role use crm_save_role_permissions."],
      ["crm_get_smtp", "get_smtp", undefined, "Get SMTP", "Read system outbound SMTP settings without the password. Call this before changing mail server, or to see if SMTP is configured. To change settings use crm_set_smtp."],
      ["crm_set_smtp", "set_smtp", z.record(z.string(), z.any()), "Set SMTP", "Change system SMTP host, port, auth, password, from name, and from address. Also syncs the system outbound account used by send. Call this when asked to configure the mail server. Read current settings with crm_get_smtp first."],
      ["crm_list_inbound_mailboxes", "list_inbound_mailboxes", undefined, "List inbound mailboxes", "List inbound email mailboxes. Call this before editing mailbox settings, or when asked which inbound mailboxes exist. To edit one use crm_save_inbound_mailbox."],
      ["crm_save_inbound_mailbox", "save_inbound_mailbox", z.record(z.string(), z.any()), "Save inbound mailbox", "Create or update an inbound mailbox. Pass name, server_url, email_user, port, and protocol; pass id to edit. Call this when asked to set up inbound email. To list mailboxes use crm_list_inbound_mailboxes."],
      ["crm_list_outbound_accounts", "list_outbound_accounts", undefined, "List outbound accounts", "List outbound email accounts, including user SMTP accounts. Call this to find outbound_account_id for crm_send_email. To edit an account use crm_save_outbound_account."],
      ["crm_save_outbound_account", "save_outbound_account", z.record(z.string(), z.any()), "Save outbound account", "Create or update a user or system outbound email account and its SMTP settings. Pass name and mail_smtpserver; pass id to edit. Call this when mail should send from a specific account."],
      ["crm_list_dropdowns", "list_dropdowns", z.strictObject({ name: z.string().optional() }), "List dropdowns", "List dropdown lists, or one list by name. Call this for admin dropdown setup. For one module field's allowed values use crm_get_dropdowns. To replace values use crm_save_dropdown."],
      ["crm_save_dropdown", "save_dropdown", z.strictObject({ name: z.string(), values: z.record(z.string(), z.string()), dryRun }), "Save dropdown", "Create or replace a dropdown list's values. Needs name and values. Call this when asked to add status or type options. For dependent parent-child lists use crm_save_dependent_dropdown."],
      ["crm_set_field_label", "set_field_label", z.strictObject({ module: moduleName, label: z.string(), value: z.string(), dryRun }), "Set field label", "Change a field's display label in a module language file. Needs module, label key such as LBL_NAME, and the new text. Call this when asked to rename a field label. To change required or audited flags use crm_update_field."],
      ["crm_add_field", "add_field", z.strictObject({ module: moduleName, name: z.string(), label: z.string().optional(), type: z.string().optional(), dryRun }), "Add field", "Add a custom field to an existing module. Needs module and lowercase field name; optional label and type. Call this when asked to add a new field. Does not create a module. To change an existing field use crm_update_field."],
      ["crm_get_layout", "get_layout", z.strictObject({ module: moduleName, view: z.enum(["list", "edit", "detail", "search"]).optional() }), "Get layout", "Read a module layout for list, edit, detail, or search. Call this before crm_save_layout. For subpanels use crm_get_subpanel."],
      ["crm_save_layout", "save_layout", z.strictObject({ module: moduleName, view: z.string(), layout: z.any(), dryRun }), "Save layout", "Save a module layout for one view. Needs module, view, and layout object. Call this when asked to change list, edit, detail, or search fields. Read the current layout with crm_get_layout first."],
      ["crm_rename_module", "rename_module", z.strictObject({ module: moduleName, label: z.string(), dryRun }), "Rename module label", "Change a module's display label in the UI, such as renaming Accounts. Needs module and label. Call this when asked to rename a module in the menu. Does not rename the module key or create a module."],
      ["crm_configure_tabs", "configure_tabs", z.strictObject({ tabs: z.array(z.string()), dryRun }), "Configure tabs", "Set which modules appear as top tabs, in order. Pass the full tab module list. Call this when asked to show, hide, or reorder module tabs."],
      ["crm_list_workflows", "list_workflows", undefined, "List workflows", "List workflows with ids and status. Call this before editing a workflow. For one workflow's conditions and actions use crm_get_workflow. To save a simple workflow use crm_save_workflow."],
      ["crm_save_workflow", "save_workflow", z.record(z.string(), z.any()), "Save workflow", "Create or update a workflow header: name, flow_module, flow_run_on, status. Pass id to edit. Call this for a simple workflow with no conditions. For conditions and actions use crm_save_workflow_full."],
      ["crm_list_schedulers", "list_schedulers", undefined, "List schedulers", "List schedulers with ids and status. Call this before pausing a job. To enable or pause one use crm_save_scheduler. To create a job use crm_create_scheduler. For recent job_queue rows use crm_list_scheduler_jobs."],
      ["crm_save_scheduler", "save_scheduler", z.record(z.string(), z.any()), "Save scheduler", "Update an existing scheduler by id, such as status Active or Inactive, or job_interval. Call this when asked to enable or pause a scheduled job. To create a new job use crm_create_scheduler."],
      ["crm_list_currencies", "list_currencies", undefined, "List currencies", "List currencies with ISO codes and rates. Call this before crm_save_currency, or when asked which currencies exist."],
      ["crm_save_currency", "save_currency", z.record(z.string(), z.any()), "Save currency", "Create or update a currency. Pass name, iso4217, symbol, conversion_rate, and status; pass id to edit. Call this when asked to add or change a currency."],
      ["crm_get_locale", "get_locale", undefined, "Get locale", "Read default language, date format, time format, and currency. Call this before crm_set_locale, or when asked for locale settings."],
      ["crm_set_locale", "set_locale", z.record(z.string(), z.any()), "Set locale", "Change default_language, datef, timef, or default_currency_iso4217. Call this when asked to change locale settings. Read current values with crm_get_locale first."],
      ["crm_get_business_hours", "get_business_hours", undefined, "Get business hours", "Read business-hours settings. Call this before crm_set_business_hours, or when asked for working hours."],
      ["crm_set_business_hours", "set_business_hours", z.record(z.string(), z.any()), "Set business hours", "Change business-hours fields on the current business-hours record. Call this when asked to set working hours. Read current values with crm_get_business_hours first."],
    ];
    for (const [tool, action, schema, title, description] of adminTools) {
      const write = action.startsWith("save") || action.startsWith("set") || action.startsWith("add") || action.startsWith("rename") || action.startsWith("configure") || action.startsWith("assign");
      server.registerTool(tool, {
        title,
        description,
        inputSchema: schema,
        annotations: write ? writeAnn : readAnn,
      }, wrap(tool, async (args, ctx) => {
        if (args?.module) await assertModule(args.module);
        return packageCall({ action, ...(args ?? {}) }, ctx.mcpReq.signal);
      }));
    }
  }

  if (hasPackage()) {
    server.registerTool("crm_instance_health", {
      title: "Instance health",
      description: "Read SuiteCRM version, PHP limits, database ping, writable folders, free disk, and scheduler last run. Call this first when asked if the CRM or host is healthy. Returns ok, warning, or fail. For logs or full admin config use crm_read_logs or crm_app_config when admin is on.",
      annotations: readAnn,
    }, wrap("crm_instance_health", async (_a, ctx) => packageCall({ action: "instance_health" }, ctx.mcpReq.signal)));

    server.registerTool("crm_list_relationships", {
      title: "List relationships",
      description: "List link names on one module, such as contacts on Accounts. Call this before crm_get_related or crm_link when the relationship name is unknown. For one Account's contacts, deals, and cases use crm_account_360.",
      inputSchema: z.strictObject({ module: moduleName }),
      annotations: readAnn,
    }, wrap("crm_list_relationships", async ({ module }, ctx) => {
      await assertModule(module);
      return packageCall({ action: "list_relationships", module }, ctx.mcpReq.signal);
    }));

    server.registerTool("crm_list_email_templates", {
      title: "List email templates",
      description: "List email templates with ids and subjects. Call this to find email_template_id before crm_preview_template or crm_send_email. To create or edit a template use crm_save_email_template.",
      annotations: readAnn,
    }, wrap("crm_list_email_templates", async (_a, ctx) => packageCall({ action: "list_email_templates" }, ctx.mcpReq.signal)));

    server.registerTool("crm_list_pdf_templates", {
      title: "List PDF templates",
      description: "List PDF templates with ids and module type. Call this to find template_id before crm_generate_pdf or crm_email_pdf. To create or edit a template use crm_save_pdf_template.",
      annotations: readAnn,
    }, wrap("crm_list_pdf_templates", async (_a, ctx) => packageCall({ action: "list_pdf_templates" }, ctx.mcpReq.signal)));

    server.registerTool("crm_list_line_items", {
      title: "List line items",
      description: "List product and service lines on a Quote, Invoice, or Contract. Needs module and record id. Call this when asked for quote or invoice lines. To replace the lines use crm_save_line_items.",
      inputSchema: z.strictObject({ module: z.enum(["AOS_Quotes", "AOS_Invoices", "AOS_Contracts"]), id: recordId }),
      annotations: readAnn,
    }, wrap("crm_list_line_items", async (args, ctx) => packageCall({ action: "list_line_items", ...args }, ctx.mcpReq.signal)));

    server.registerTool("crm_get_document", {
      title: "Get document",
      description: "Download a Documents file as base64. Max 2MB. Call this after crm_generate_pdf or when asked for the stored PDF or Documents attachment. For a Notes file use crm_get_note_attachment. For revision history use crm_list_document_revisions.",
      inputSchema: z.strictObject({ id: recordId }),
      annotations: readAnn,
    }, wrap("crm_get_document", async ({ id }, ctx) => packageCall({ action: "get_document", id }, ctx.mcpReq.signal)));

    server.registerTool("crm_export", {
      title: "Export records",
      description: "Export up to 100 rows of one module as CSV text in the response. Optional fields default to name; optional filter uses the same JSON filter as crm_query. Call this when asked to export records or a spreadsheet extract. To import CSV use crm_import. For a saved report as CSV use crm_export_report.",
      inputSchema: z.strictObject({ module: moduleName, fields: z.array(z.string()).optional(), filter: z.any().optional() }),
      annotations: readAnn,
    }, wrap("crm_export", async (args, ctx) => {
      await assertModule(args.module);
      return packageCall({ action: "export", ...args }, ctx.mcpReq.signal);
    }));

    server.registerTool("crm_list_invitees", {
      title: "List invitees",
      description: "List users, contacts, and leads invited to one Meeting or Call. Needs module Meetings or Calls and the activity id. Call this when asked who is invited. To add someone use crm_add_invitee. To email invitations use crm_send_invites.",
      inputSchema: z.strictObject({ module: z.enum(["Meetings", "Calls"]), id: recordId }),
      annotations: readAnn,
    }, wrap("crm_list_invitees", async (args, ctx) => packageCall({ action: "list_invitees", ...args }, ctx.mcpReq.signal)));

    server.registerTool("crm_list_emails", {
      title: "List emails",
      description: "List recent Emails, optionally for one parent record. Call this for inbox or email history. For drafts use crm_list_drafts. To send mail use crm_send_email when send is enabled.",
      inputSchema: z.strictObject({ parent_type: moduleName.optional(), parent_id: recordId.optional(), limit: z.number().optional() }),
      annotations: readAnn,
    }, wrap("crm_list_emails", async (args, ctx) => packageCall({ action: "list_emails", ...args }, ctx.mcpReq.signal)));

    server.registerTool("crm_list_alerts", {
      title: "List alerts",
      description: "List SuiteCRM alerts for the logged-in user. Call this when asked about notifications or reminders. To mark one read use crm_mark_alert_read.",
      inputSchema: z.strictObject({ limit: z.number().optional() }),
      annotations: readAnn,
    }, wrap("crm_list_alerts", async (args, ctx) => packageCall({ action: "list_alerts", ...args }, ctx.mcpReq.signal)));

    server.registerTool("crm_list_favorites", {
      title: "List favorites",
      description: "List records the logged-in user has starred. Call this when asked for favorites or pinned records. To star or unstar use crm_set_favorite.",
      annotations: readAnn,
    }, wrap("crm_list_favorites", async (_a, ctx) => packageCall({ action: "list_favorites" }, ctx.mcpReq.signal)));

    server.registerTool("crm_list_security_groups", {
      title: "List security groups",
      description: "List Security Suite groups with ids. Call this before crm_add_to_security_group when a record must join a group. To create a group use crm_save_security_group. To add a user to a group use crm_add_user_to_security_group.",
      annotations: readAnn,
    }, wrap("crm_list_security_groups", async (_a, ctx) => packageCall({ action: "list_security_groups" }, ctx.mcpReq.signal)));

    server.registerTool("crm_list_campaign_log", {
      title: "Campaign log",
      description: "List campaign log rows for one Campaign id. Call this for sends, views, and other campaign activity. For the same log with response analysis use crm_campaign_response. For campaign fields use crm_get. To check if a campaign can launch use crm_campaign_readiness.",
      inputSchema: z.strictObject({ id: recordId }),
      annotations: readAnn,
    }, wrap("crm_list_campaign_log", async ({ id }, ctx) => packageCall({ action: "list_campaign_log", id }, ctx.mcpReq.signal)));
  }

  if (hasPackage() && flags.allowCreate) {
    server.registerTool("crm_import", {
      title: "Import CSV",
      description: "Create up to 100 records in one module from CSV text passed in csv. First row must be SuiteCRM field names such as name,email1, not a file path and not display labels. The id column is ignored. Unknown headers are skipped. Pass dryRun to preview. Call this when the person or agent supplies CSV content. For one record use crm_create. For JSON rows use crm_bulk_upsert.",
      inputSchema: z.strictObject({ module: moduleName, csv: z.string().min(1), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_import", async (args, ctx) => {
      assertCreate();
      await assertModule(args.module);
      return packageCall({ action: "import", ...args }, ctx.mcpReq.signal);
    }));

    server.registerTool("crm_save_report", {
      title: "Save report",
      description: "Create or update a saved report for one module and field list. Pass related_link and related_fields for a cross-module report; pass id to edit. Call this when asked to build a report. Does not run it. To run a report use crm_run_report. To list reports use crm_list_reports.",
      inputSchema: z.strictObject({ name: z.string(), module: moduleName, fields: z.array(z.string()).optional(), related_link: z.string().optional(), related_fields: z.array(z.string()).optional(), id: recordId.optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_save_report", async (args, ctx) => {
      await assertModule(args.module);
      return packageCall({ action: "save_report", ...args }, ctx.mcpReq.signal);
    }));
  }

  if (hasPackage() && flags.allowUpdate) {
    server.registerTool("crm_save_line_items", {
      title: "Save line items",
      description: "Replace product lines on a Quote, Invoice, or Contract. Each item needs name, qty, and unit price. Pass dryRun to preview. Call this when asked to set quote or invoice lines. To read current lines use crm_list_line_items.",
      inputSchema: z.strictObject({
        module: z.enum(["AOS_Quotes", "AOS_Invoices", "AOS_Contracts"]),
        id: recordId,
        items: z.array(z.record(z.string(), z.any())).min(1),
        dryRun,
      }),
      annotations: writeAnn,
    }, wrap("crm_save_line_items", async (args, ctx) => packageCall({ action: "save_line_items", ...args }, ctx.mcpReq.signal)));

    server.registerTool("crm_set_document", {
      title: "Set document",
      description: "Upload a base64 file as a Document, optionally linked to a parent record. Max 2MB. Pass dryRun to preview. Call this when asked to store a file in Documents. To download use crm_get_document. To link an existing Document use crm_share_document.",
      inputSchema: z.strictObject({ filename: z.string().min(1), file: z.string().min(1), name: z.string().optional(), id: recordId.optional(), parent_type: moduleName.optional(), parent_id: recordId.optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_set_document", async (args, ctx) => {
      if (args.parent_type) await assertModule(args.parent_type);
      return packageCall({ action: "set_document", ...args }, ctx.mcpReq.signal);
    }));

    server.registerTool("crm_mass_update", {
      title: "Mass update",
      description: "Set the same fields on up to 100 records in one module. Needs ids and attributes. Pass dryRun to preview. Call this for a bulk status or field change. For one record use crm_update. For different values per row use crm_bulk_upsert.",
      inputSchema: z.strictObject({ module: moduleName, ids: z.array(recordId).min(1).max(100), attributes: z.record(z.string(), z.any()), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_mass_update", async (args, ctx) => {
      await assertModule(args.module);
      return packageCall({ action: "mass_update", ...args }, ctx.mcpReq.signal);
    }));

    server.registerTool("crm_merge_records", {
      title: "Merge records",
      description: "Merge duplicate records into a primary id and delete the others. Empty primary fields take values from the duplicates. Pass dryRun to preview. Call this when asked to merge duplicates. To find exact matches first use crm_find_duplicates. To clone a record use crm_duplicate_record.",
      inputSchema: z.strictObject({ module: moduleName, primary_id: recordId, merge_ids: z.array(recordId).min(1), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_merge_records", async (args, ctx) => {
      await assertModule(args.module);
      return packageCall({ action: "merge_records", ...args }, ctx.mcpReq.signal);
    }));

    server.registerTool("crm_quote_to_contract", {
      title: "Quote to contract",
      description: "Convert one AOS quote into a contract and copy line items. Pass dryRun to preview. Needs the quote id. Call this when asked to turn a quote into a contract. For an invoice use crm_quote_to_invoice.",
      inputSchema: z.strictObject({ id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_quote_to_contract", async (args, ctx) => packageCall({ action: "quote_to_contract", ...args }, ctx.mcpReq.signal)));

    server.registerTool("crm_convert_target", {
      title: "Convert target",
      description: "Convert a Prospect or Target into a Contact, optionally creating an Account. Pass dryRun to preview. Call this when asked to convert a target. For a Lead use crm_convert_lead.",
      inputSchema: z.strictObject({ id: recordId, createAccount: z.boolean().optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_convert_target", async (args, ctx) => packageCall({ action: "convert_target", ...args }, ctx.mcpReq.signal)));

    server.registerTool("crm_add_to_target_list", {
      title: "Add to target list",
      description: "Add a Contact, Lead, Prospect, or Account to a ProspectLists target list. Needs list_id, module, and record id. Call this when putting one record on a campaign list. To add every row from a report use crm_add_report_to_target_list. Then attach the list with crm_add_campaign_list.",
      inputSchema: z.strictObject({ list_id: recordId, module: z.enum(["Contacts", "Leads", "Prospects", "Accounts"]), id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_add_to_target_list", async (args, ctx) => packageCall({ action: "add_to_target_list", ...args }, ctx.mcpReq.signal)));

    server.registerTool("crm_add_campaign_list", {
      title: "Add campaign list",
      description: "Attach a target list to a Campaign. Needs campaign_id and list_id. Call this after creating the campaign and list and adding members. Then check crm_campaign_readiness before crm_queue_campaign. Create the campaign with crm_create module Campaigns.",
      inputSchema: z.strictObject({ campaign_id: recordId, list_id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_add_campaign_list", async (args, ctx) => packageCall({ action: "add_campaign_list", ...args }, ctx.mcpReq.signal)));

    server.registerTool("crm_add_invitee", {
      title: "Add invitee",
      description: "Invite a User, Contact, or Lead to a Meeting or Call. Needs activity module and id, plus related_module and related_id. Call this when adding an invitee. To list invitees use crm_list_invitees. To email the invitations use crm_send_invites.",
      inputSchema: z.strictObject({ module: z.enum(["Meetings", "Calls"]), id: recordId, related_module: z.enum(["Users", "Contacts", "Leads"]), related_id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_add_invitee", async (args, ctx) => packageCall({ action: "add_invitee", ...args }, ctx.mcpReq.signal)));

    server.registerTool("crm_reschedule", {
      title: "Reschedule activity",
      description: "Move a Meeting or Call to a new date_start. Optional duration_hours and duration_minutes. Pass dryRun to preview. Call this when asked to reschedule. To create a meeting use crm_schedule_meeting.",
      inputSchema: z.strictObject({ module: z.enum(["Meetings", "Calls"]), id: recordId, date_start: z.string(), duration_hours: z.number().optional(), duration_minutes: z.number().optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_reschedule", async (args, ctx) => packageCall({ action: "reschedule", ...args }, ctx.mcpReq.signal)));

    server.registerTool("crm_mark_alert_read", {
      title: "Mark alert read",
      description: "Mark one SuiteCRM alert as read for the logged-in user. Get the id from crm_list_alerts first. Call this when asked to clear or dismiss a notification.",
      inputSchema: z.strictObject({ id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_mark_alert_read", async (args, ctx) => packageCall({ action: "mark_alert_read", ...args }, ctx.mcpReq.signal)));

    server.registerTool("crm_set_favorite", {
      title: "Set favorite",
      description: "Star or unstar one record for the logged-in user. Pass favorite false to remove the star. Call this when asked to favorite or pin a record. To list starred records use crm_list_favorites.",
      inputSchema: z.strictObject({ module: moduleName, id: recordId, favorite: z.boolean().optional(), dryRun }),
      annotations: writeAnn,
    }, wrap("crm_set_favorite", async (args, ctx) => {
      await assertModule(args.module);
      return packageCall({ action: "set_favorite", ...args }, ctx.mcpReq.signal);
    }));

    server.registerTool("crm_add_to_security_group", {
      title: "Add to security group",
      description: "Add one record to a Security Suite group. Get group_id from crm_list_security_groups. Call this when a record must join a security group. Does not change assigned user. To assign an owner use crm_assign. To add a user to a group use crm_add_user_to_security_group.",
      inputSchema: z.strictObject({ module: moduleName, id: recordId, group_id: recordId, dryRun }),
      annotations: writeAnn,
    }, wrap("crm_add_to_security_group", async (args, ctx) => {
      await assertModule(args.module);
      return packageCall({ action: "add_to_security_group", ...args }, ctx.mcpReq.signal);
    }));
  }

  // Remaining use-case tools. Reads and writes need the package. Send and admin stay behind their flags.
  if (hasPackage()) {
    const anyArgs = z.record(z.string(), z.any());
    const coverTools: Array<[string, string, z.ZodTypeAny | undefined, string, string, "read" | "write" | "send" | "admin"]> = [
      ["crm_audit_history", "audit_history", z.strictObject({ module: moduleName, id: recordId, limit: z.number().int().min(1).max(100).optional() }), "Audit history", "Read field-level change history for one record from its audit table. Call this when asked who changed a field or to review record history. For current field values use crm_get.", "read"],
      ["crm_record_footprint", "record_footprint", z.strictObject({ module: moduleName, id: recordId, links: z.array(z.string()).optional() }), "Record footprint", "Return one record plus related records across its links. Call this when asked for a customer's complete CRM footprint on any module. Pass links to limit the scan. For an Account-only summary use crm_account_360. For calls, meetings, tasks, and notes only use crm_record_activities.", "read"],
      ["crm_list_saved_searches", "list_saved_searches", z.strictObject({ module: moduleName.optional() }), "List saved searches", "List the current user's saved searches, optionally for one module. Call this before running or editing a saved search. To run one use crm_run_saved_search. To create one use crm_save_saved_search.", "read"],
      ["crm_get_saved_search", "get_saved_search", z.strictObject({ id: recordId }), "Get saved search", "Read one saved search and its stored filter contents. Call this after crm_list_saved_searches when the id is known. To execute the filter use crm_run_saved_search.", "read"],
      ["crm_run_saved_search", "run_saved_search", z.strictObject({ id: recordId, limit: z.number().int().min(1).max(100).optional() }), "Run saved search", "Run a saved search and return matching records. Call this when asked to apply a saved filter or list view. Get the id from crm_list_saved_searches. For a one-off field filter use crm_search.", "read"],
      ["crm_save_saved_search", "save_saved_search", anyArgs, "Save saved search", "Create or update a saved search. Needs name, module, and a contents object of filters; pass id to edit. Pass dryRun to preview. Call this when asked to build or keep a search. To run it use crm_run_saved_search.", "write"],
      ["crm_fuzzy_duplicates", "fuzzy_duplicates", z.strictObject({ module: moduleName, fields: z.array(z.string()).optional() }), "Fuzzy duplicates", "Find likely duplicates in one module by normalized name, email, or phone. Call this when asked for similar records. For an exact field match use crm_find_duplicates. To merge matches use crm_merge_records.", "read"],
      ["crm_user_calendar", "user_calendar", z.strictObject({ user_id: recordId.optional(), start: z.string(), end: z.string() }), "User calendar", "List one user's meetings, calls, and tasks between start and end. Call this for a person's calendar. For several users use crm_team_availability. For the CRM-wide calendar without a named user use crm_calendar.", "read"],
      ["crm_team_availability", "team_availability", z.strictObject({ user_ids: z.array(recordId), start: z.string(), end: z.string() }), "Team availability", "Compare busy meetings and calls for several users in a time window. Call this when asked who is free for a meeting. Get user ids from crm_list_users. For one user's calendar use crm_user_calendar.", "read"],
      ["crm_list_document_revisions", "list_document_revisions", z.strictObject({ id: recordId }), "List document revisions", "List revisions for one Documents record. Call this when asked for document version history. To download the current file use crm_get_document.", "read"],
      ["crm_list_surveys", "list_surveys", undefined, "List surveys", "List surveys with id, name, and status. Call this before crm_get_survey or when reviewing survey setup. To create a survey use crm_save_survey.", "read"],
      ["crm_get_survey", "get_survey", z.strictObject({ id: recordId }), "Get survey", "Read one survey and its questions. Call this before adding questions or reviewing survey design. To add a question use crm_save_survey_question. To read answers use crm_list_survey_responses.", "read"],
      ["crm_list_survey_responses", "list_survey_responses", z.strictObject({ id: recordId }), "List survey responses", "List responses for one survey. Call this when asked what customers answered. Get the survey id from crm_list_surveys.", "read"],
      ["crm_save_survey", "save_survey", anyArgs, "Save survey", "Create or update a survey name, status, or description; pass id to edit. Pass dryRun to preview. Call this when asked to create or edit a survey. Does not add questions. To add questions use crm_save_survey_question.", "write"],
      ["crm_save_survey_question", "save_survey_question", anyArgs, "Save survey question", "Create or update a survey question. Needs survey_id and name; optional type and sort_order; pass id to edit. Call this when asked to add survey questions. Create the survey first with crm_save_survey.", "write"],
      ["crm_sla_breaches", "sla_breaches", z.strictObject({ hours: z.number().int().min(1).optional() }), "SLA breaches", "List open Cases older than N hours, default 24. Call this when asked about SLA breach or overdue tickets in hours. For cases older than N days use crm_case_aging.", "read"],
      ["crm_overdue_invoices", "overdue_invoices", undefined, "Overdue invoices", "List unpaid invoices whose due date is before today. Call this when asked for overdue invoices. For invoice fields use crm_get. For quote-to-invoice conversion use crm_quote_to_invoice.", "read"],
      ["crm_contract_renewals", "contract_renewals", z.strictObject({ days: z.number().int().min(1).optional() }), "Contract renewals", "List contracts ending within N days, default 30. Call this when asked to monitor contract renewals. For quote-to-contract conversion use crm_quote_to_contract.", "read"],
      ["crm_stalled_deals", "stalled_deals", z.strictObject({ days: z.number().int().min(1).optional() }), "Stalled deals", "List open opportunities not modified for N days, default 14. Call this when asked for stalled deals. For the full open pipeline use crm_pipeline.", "read"],
      ["crm_lost_deals", "lost_deals", undefined, "Lost deals", "List opportunities in Closed Lost with amount and description. Call this when asked to analyze lost deals. For open deals use crm_pipeline.", "read"],
      ["crm_forecast_changes", "forecast_changes", z.strictObject({ limit: z.number().int().min(1).max(50).optional() }), "Forecast changes", "List recent audited changes to opportunity amount, stage, probability, or close date. Call this for forecast change review. For one record's full audit use crm_audit_history.", "read"],
      ["crm_deal_briefing", "deal_briefing", z.strictObject({ id: recordId }), "Deal briefing", "Return one opportunity plus related accounts, contacts, and activities. Call this to prepare a deal briefing. Needs the Opportunity id. For the day's pipeline use crm_sales_day.", "read"],
      ["crm_meeting_briefing", "meeting_briefing", z.strictObject({ id: recordId }), "Meeting briefing", "Return one meeting, its invitees, and notes. Call this to prepare a meeting briefing. Needs the Meeting id. To add invitees use crm_add_invitee.", "read"],
      ["crm_missing_correspondence", "missing_correspondence", z.strictObject({ module: moduleName.optional(), days: z.number().int().min(1).optional() }), "Missing correspondence", "Find records with no email, call, meeting, or note in the last N days. Default module Accounts and 30 days. Call this for missing customer correspondence. For records with no recent activity of any kind use crm_activity_coverage.", "read"],
      ["crm_incomplete_records", "incomplete_records", z.strictObject({ module: moduleName, fields: z.array(z.string()) }), "Incomplete records", "List records missing the named fields. Call this when asked for incomplete customer records. Needs module and fields. For a combined quality score use crm_quality_scorecard.", "read"],
      ["crm_validate_emails", "validate_emails", z.strictObject({ module: moduleName.optional() }), "Validate emails", "List records with missing, invalid, or duplicate email addresses. Default module Contacts. Call this for email cleanup. To propose lowercase email fixes use crm_propose_cleanup with kind email.", "read"],
      ["crm_orphan_records", "orphan_records", z.strictObject({ module: moduleName, link: z.string().optional(), field: z.string().optional() }), "Orphan records", "List records with no related rows on a link, such as Contacts with no Account. Default module Contacts and link accounts. Call this to find orphaned records. To fill a missing relate id from an existing link use crm_restore_links.", "read"],
      ["crm_quality_scorecard", "quality_scorecard", z.strictObject({ module: moduleName.optional(), fields: z.array(z.string()).optional() }), "Quality scorecard", "Score one module for missing fields, invalid emails, and duplicate groups. Call this for a data quality scorecard. For one check only use crm_incomplete_records, crm_validate_emails, or crm_fuzzy_duplicates.", "read"],
      ["crm_activity_coverage", "activity_coverage", z.strictObject({ module: moduleName.optional(), days: z.number().int().min(1).optional() }), "Activity coverage", "Find accounts or other records with no recent activity. Call this when asked to review activity coverage. For missing email, call, meeting, or note use crm_missing_correspondence.", "read"],
      ["crm_support_workload", "support_workload", undefined, "Support workload", "Count open Cases by assigned user. Call this when asked to review support workload. For the case list itself use crm_service_day or crm_open_cases.", "read"],
      ["crm_project_progress", "project_progress", z.strictObject({ id: recordId }), "Project progress", "Return one project and its tasks with completion counts. Call this to review project progress or delayed work. Needs the Project id. For all projects use crm_project_portfolio.", "read"],
      ["crm_project_portfolio", "project_portfolio", undefined, "Project portfolio", "List projects with status and dates. Call this for a project portfolio review. For one project's tasks use crm_project_progress.", "read"],
      ["crm_campaign_response", "campaign_response", z.strictObject({ id: recordId }), "Campaign response", "Read campaign log activity for one campaign. Call this to analyze campaign response. For the raw log rows use crm_list_campaign_log. Needs the Campaign id.", "read"],
      ["crm_campaign_readiness", "campaign_readiness", z.strictObject({ id: recordId }), "Campaign readiness", "Check whether a campaign has target lists and EmailMarketing rows with a mailbox. Call this before launch. If a list is missing, create Campaigns and ProspectLists with crm_create, add members with crm_add_to_target_list, and attach the list with crm_add_campaign_list. If marketing is missing, create EmailMarketing with crm_create when that module is allowed. Then queue with crm_queue_campaign.", "read"],
      ["crm_event_attendance", "event_attendance", z.strictObject({ id: recordId }), "Event attendance", "List contacts, leads, and prospects linked to one FP event. Call this to track event attendance. Needs the FP_events id.", "read"],
      ["crm_export_report", "export_report", z.strictObject({ id: recordId }), "Export report", "Run a saved report and return CSV text. Call this when asked to export report results. Get the id from crm_list_reports. For JSON rows use crm_run_report. For a module extract use crm_export.", "read"],
      ["crm_list_drafts", "list_drafts", z.strictObject({ limit: z.number().int().min(1).max(50).optional() }), "List drafts", "List email drafts this user can see. Call this when asked to review draft emails. For sent or received mail use crm_list_emails. To send mail use crm_send_email when send is enabled.", "read"],
      ["crm_kb_search", "kb_search", z.strictObject({ query: z.string() }), "Search knowledge base", "Search Knowledge Base articles by text. Call this when asked to find an existing support answer. For CRM records use crm_search or crm_search_text.", "read"],
      ["crm_product_margins", "product_margins", undefined, "Product margins", "List products with price, cost, and margin. Call this when asked to review product and sales margins. For quote line items use crm_list_line_items.", "read"],
      ["crm_reconcile_list", "reconcile_list", z.strictObject({ module: moduleName, field: z.string().optional(), values: z.array(z.string()) }), "Reconcile list", "Match an external list of values against one CRM field and return found and missing rows. Default field name. Call this to reconcile a list. For a normal CRM search use crm_search.", "read"],
      ["crm_archive_records", "archive_records", anyArgs, "Archive records", "Set an archive or inactive field on selected records. Needs module and ids. Optional field default status and value default Inactive. Pass dryRun to preview. Call this when asked to archive stale records. Does not delete. To delete use crm_delete.", "write"],
      ["crm_create_recurring_tasks", "create_recurring_tasks", anyArgs, "Create recurring tasks", "Create a series of Tasks spaced by interval_days. Needs name. Optional count, date_due, assigned_user_id, parent_type, and parent_id. Pass dryRun to preview. Call this when asked for recurring tasks. For one task use crm_create_task.", "write"],
      ["crm_restore_links", "restore_links", anyArgs, "Restore links", "Fill a missing relate id from an existing relationship, such as contact account_id. Optional module, link, and field. Pass dryRun to preview. Call this when asked to repair missing account links. To find records with no related rows use crm_orphan_records.", "write"],
      ["crm_share_document", "share_document", anyArgs, "Share document", "Link an existing Document to a related record. Needs document id, related_module, and related_id. Pass dryRun to preview. Call this when asked to share or attach a Document to a Contact or Account. Does not email the file. To upload a new Document use crm_set_document.", "write"],
      ["crm_add_report_to_target_list", "add_report_to_target_list", anyArgs, "Add report to target list", "Add records from a saved report onto a target list. Needs report_id, list_id, and module. Pass dryRun to preview. Call this when a campaign list should come from a report. For one record use crm_add_to_target_list.", "write"],
      ["crm_propose_cleanup", "propose_cleanup", anyArgs, "Propose cleanup", "Propose or apply phone, email, or name cleanup on one module. Pass kind as phone, email, or name. Pass dryRun to preview only. Call this when asked to normalize phones, emails, or names. To list bad emails without changing them use crm_validate_emails.", "write"],
      ["crm_send_invites", "send_invites", anyArgs, "Send invites", "Send meeting or call invitations by saving the activity with notifications. Needs module Meetings or Calls and id. Pass dryRun to preview. Call this when asked to email invitations. Add people first with crm_add_invitee.", "send"],
      ["crm_queue_campaign", "queue_campaign", anyArgs, "Queue campaign", "Queue a campaign's marketing emails for scheduler delivery. Needs campaign id. Pass dryRun to preview. Call this only after crm_campaign_readiness returns ready. If not ready, create the missing list or EmailMarketing first. This sends mail. For campaign results use crm_campaign_response.", "send"],
      ["crm_update_field", "update_field", anyArgs, "Update field", "Change an existing stock or custom field. Needs module and name. Optional required, searchable, audited, label, and len. Call this when asked to change field flags. To add a new field use crm_add_field. To change only the label use crm_set_field_label.", "admin"],
      ["crm_save_dependent_dropdown", "save_dependent_dropdown", anyArgs, "Save dependent dropdown", "Save a parent-child dropdown map on an existing module. Needs module, parent, child, and map. Call this when asked to configure dependent dropdowns. For a normal dropdown list use crm_save_dropdown.", "admin"],
      ["crm_save_relationship", "save_relationship", anyArgs, "Save relationship", "Create a relationship between two existing modules and rebuild extensions. Needs lhs_module and rhs_module; optional type and name. Pass dryRun to preview. Call this when asked to relate two modules. Does not create modules. To link two records use crm_link.", "admin"],
      ["crm_get_subpanel", "get_subpanel", z.strictObject({ module: moduleName }), "Get subpanel", "Read subpanel setup for one module. Call this before crm_save_subpanel. For list or detail layouts use crm_get_layout.", "admin"],
      ["crm_save_subpanel", "save_subpanel", anyArgs, "Save subpanel", "Save subpanel fields and layout for one module. Needs module and layout. Call this when asked to change subpanels. Read the current setup with crm_get_subpanel first.", "admin"],
      ["crm_save_detail_button", "save_detail_button", anyArgs, "Save detail button", "Add a custom Detail View button on an existing module. Needs module, name, and label; optional javascript. Pass dryRun to preview. Call this when asked to add a Detail View button.", "admin"],
      ["crm_studio_impact", "studio_impact", z.strictObject({ module: moduleName }), "Studio impact", "List custom fields, custom files, and logic hooks on one module. Call this to review Studio customization impact. For hook source details use crm_list_logic_hooks.", "admin"],
      ["crm_list_logic_hooks", "list_logic_hooks", z.strictObject({ module: moduleName.optional() }), "List logic hooks", "List logic hooks from custom and core hook files. Call this before creating, troubleshooting, or removing a hook. Optional module. To deploy a hook use crm_save_logic_hook.", "admin"],
      ["crm_save_logic_hook", "save_logic_hook", anyArgs, "Save logic hook", "Deploy a Logic Hook PHP class and register it on an event such as before_save. Needs module, name, and php source starting with <?php. Pass dryRun to preview. Call this when asked to add a logic hook. This writes PHP. To list hooks use crm_list_logic_hooks.", "admin"],
      ["crm_remove_logic_hook", "remove_logic_hook", anyArgs, "Remove logic hook", "Remove an MCP-deployed Logic Hook and rebuild extensions. Needs module and hook name. Pass dryRun to preview. Call this when asked to delete a hook this MCP deployed. To inspect hooks use crm_list_logic_hooks.", "admin"],
      ["crm_troubleshoot_logic_hook", "troubleshoot_logic_hook", z.strictObject({ module: moduleName.optional() }), "Troubleshoot logic hook", "Check hook files exist, parse as PHP, and scan recent logs for hook errors. Call this to troubleshoot a Logic Hook. Optional module. For the raw hook list use crm_list_logic_hooks.", "admin"],
      ["crm_get_workflow", "get_workflow", z.strictObject({ id: recordId }), "Get workflow", "Read one workflow with its conditions and actions. Call this before editing a conditional or scheduled workflow. Get the id from crm_list_workflows. To save conditions and actions use crm_save_workflow_full.", "admin"],
      ["crm_save_workflow_full", "save_workflow_full", anyArgs, "Save full workflow", "Create or update a workflow plus conditions and actions. Pass name, flow_module, conditions, and actions; pass id to edit. Pass dryRun to preview. Call this when asked for a conditional workflow. For a header-only workflow use crm_save_workflow.", "admin"],
      ["crm_create_scheduler", "create_scheduler", anyArgs, "Create scheduler", "Create a Scheduler job. Needs name and job; optional status and job_interval. Pass dryRun to preview. Call this when asked to add a scheduled job. To pause an existing job use crm_save_scheduler.", "admin"],
      ["crm_list_scheduler_jobs", "list_scheduler_jobs", z.strictObject({ limit: z.number().int().min(1).max(50).optional() }), "List scheduler jobs", "List recent job_queue rows with status and resolution. Call this to monitor Scheduler job history. For scheduler definitions use crm_list_schedulers. For a health summary use crm_scheduler_health.", "admin"],
      ["crm_save_role", "save_role", anyArgs, "Save role", "Create or update an ACL role name and description. Needs name; pass id to edit. Pass dryRun to preview. Call this when asked to add or rename a role. Does not set module permissions. To set access use crm_save_role_permissions. To list roles use crm_list_roles.", "admin"],
      ["crm_get_role_permissions", "get_role_permissions", z.strictObject({ id: recordId }), "Get role permissions", "Read module action access levels for one ACL role. Call this to review module access such as list, view, edit, and delete. Needs the role id from crm_list_roles. Returns module actions, not field-level ACL. To change access use crm_save_role_permissions.", "admin"],
      ["crm_save_role_permissions", "save_role_permissions", anyArgs, "Save role permissions", "Set module action access on an ACL role. Needs id and permissions as module to action to access number. Pass dryRun to preview. Call this when asked to change role access. Read current access with crm_get_role_permissions first.", "admin"],
      ["crm_list_user_status", "list_user_status", undefined, "List user status", "List users with status, admin flag, and last tracker activity. Call this to review login and user status. For assignment ids use crm_list_users.", "admin"],
      ["crm_get_password_settings", "get_password_settings", undefined, "Get password settings", "Read password policy settings without email templates. Call this before changing authentication rules. To change them use crm_set_password_settings.", "admin"],
      ["crm_set_password_settings", "set_password_settings", anyArgs, "Set password settings", "Change password length, complexity, lockout, or expiration settings. Pass allowlisted keys such as minpwdlength, oneupper, and lockoutexpiration. Pass dryRun to preview. Call this when asked to change password policy. Read current values with crm_get_password_settings first.", "admin"],
      ["crm_save_security_group", "save_security_group", anyArgs, "Save security group", "Create or update a Security Group. Needs name; pass id to edit. Pass dryRun to preview. Call this when asked to add a security group. To add a user use crm_add_user_to_security_group. To add a record use crm_add_to_security_group.", "admin"],
      ["crm_add_user_to_security_group", "add_user_to_security_group", anyArgs, "Add user to security group", "Add a user to a Security Group. Needs group_id and user_id. Pass dryRun to preview. Call this when a user must join a security group. Get group ids from crm_list_security_groups and user ids from crm_list_users.", "admin"],
      ["crm_visibility_audit", "visibility_audit", z.strictObject({ module: moduleName, id: recordId }), "Visibility audit", "Show assignment, security groups, and whether the current user can view or edit one record. Call this when asked why a record is visible or hidden. Needs module and id.", "admin"],
      ["crm_get_system_settings", "get_system_settings", undefined, "Get system settings", "Read company-wide CRM settings such as theme, language, and list page size. Call this before crm_set_system_settings. For locale date and currency use crm_get_locale.", "admin"],
      ["crm_set_system_settings", "set_system_settings", anyArgs, "Set system settings", "Change allowlisted system settings: default_theme, default_language, list_max_entries_per_page, or save_query. Pass dryRun to preview. Call this when asked to change theme, language, or list page size. Read current values with crm_get_system_settings first.", "admin"],
      ["crm_get_calendar_sync", "get_calendar_sync", z.strictObject({ user_id: recordId.optional() }), "Get calendar sync", "Read calendar sync preferences for a user. Call this before changing calendar synchronization. Optional user_id. To save preferences use crm_set_calendar_sync.", "admin"],
      ["crm_set_calendar_sync", "set_calendar_sync", anyArgs, "Set calendar sync", "Save calendar sync preferences for a user. Pass calendar_sync or sync; optional user_id. Pass dryRun to preview. Call this when asked to change calendar synchronization. Read current values with crm_get_calendar_sync first.", "admin"],
      ["crm_list_connectors", "list_connectors", undefined, "List connectors", "List installed connector sources and custom connector metadata. Call this for external integration setup. For OAuth API clients use crm_list_oauth_clients.", "admin"],
      ["crm_list_oauth_clients", "list_oauth_clients", undefined, "List OAuth clients", "List OAuth2 API clients by name and grant type without secrets. Call this when reviewing REST integrations. For connector sources use crm_list_connectors.", "admin"],
      ["crm_scheduler_health", "scheduler_health", undefined, "Scheduler health", "Summarize schedulers and recent job failures. Call this to review CRM scheduler health. For job_queue rows use crm_list_scheduler_jobs. For a wider incident view use crm_incident_summary.", "admin"],
      ["crm_read_logs", "read_logs", z.strictObject({ lines: z.number().int().min(1).max(200).optional(), contains: z.string().optional() }), "Read logs", "Read recent SuiteCRM log lines with secrets redacted. Optional lines and contains. Call this for application health, integration errors, or incident review. For a combined incident summary use crm_incident_summary.", "admin"],
      ["crm_list_extensions", "list_extensions", undefined, "List extensions", "List Module Loader upgrade history, custom/suitecrm_mcp, and custom/modules directories. Call this to inspect installed packages and custom module folders. For custom PHP files use crm_custom_code_registry.", "admin"],
      ["crm_field_dependencies", "field_dependencies", z.strictObject({ module: moduleName }), "Field dependencies", "List fields that have dependency expressions on one module. Call this to review custom field dependencies. To save a parent-child dropdown map use crm_save_dependent_dropdown.", "admin"],
      ["crm_custom_code_registry", "custom_code_registry", undefined, "Custom code registry", "List custom PHP files and registered logic hooks. Call this to review custom code registration. For upgrade history use crm_list_extensions. For hook troubleshooting use crm_troubleshoot_logic_hook.", "admin"],
      ["crm_package_logic_hook", "package_logic_hook", anyArgs, "Package logic hook", "Show the files that make up an MCP-deployed Logic Hook and the install steps. Needs module and name. Call this to prepare a hook deployment package. To deploy the hook use crm_save_logic_hook.", "admin"],
      ["crm_config_snapshot", "config_snapshot", anyArgs, "Config snapshot", "Snapshot module fields, hooks, workflows, and schedulers for this instance. Optional modules list. Call this to compare staging and production. For a deploy checklist use crm_deployment_plan.", "admin"],
      ["crm_repair_rebuild", "repair_rebuild", anyArgs, "Repair and rebuild", "Preview or run Repair and Rebuild actions such as rebuildExtensions. Optional actions and modules. Call this after Studio or hook changes. Pass execute true and dryRun false only after the preview.", "admin"],
      ["crm_storage_usage", "storage_usage", undefined, "Storage usage", "Measure upload, cache, and custom directory size and file counts. Call this to review file storage usage. For a combined incident view use crm_incident_summary.", "admin"],
      ["crm_app_config", "app_config", undefined, "App config", "Read SuiteCRM version, PHP version, database name, and writable directories without secrets. Call this when asked for instance versions or writable paths. For company settings use crm_get_system_settings.", "admin"],
      ["crm_upgrade_assessment", "upgrade_assessment", undefined, "Upgrade assessment", "Assess PHP version, writable dirs, extensions, and custom code before an upgrade. Call this when asked if the instance is ready to upgrade. For current versions only use crm_app_config.", "admin"],
      ["crm_incident_summary", "incident_summary", undefined, "Incident summary", "Combine scheduler health, recent logs, storage, and app config into one incident summary. Call this for a first incident check. For log lines only use crm_read_logs.", "admin"],
      ["crm_list_backups", "list_backups", undefined, "List backups", "List custom-folder backup zips created by this MCP. Call this before a recovery check. To create a backup use crm_create_backup.", "admin"],
      ["crm_create_backup", "create_backup", anyArgs, "Create backup", "Zip the custom folder into an MCP backup. Pass dryRun to preview. Call this before risky custom changes. Does not dump the database. To list backups use crm_list_backups.", "admin"],
      ["crm_deployment_plan", "deployment_plan", undefined, "Deployment plan", "Return custom code, config snapshot, backups, and recommended deploy steps. Call this when asked how to deploy this instance. For a fields-and-hooks snapshot use crm_config_snapshot.", "admin"],
      ["crm_list_dashlets", "list_dashlets", undefined, "List dashlets", "List the current user's Home dashlets and available dashlet classes. Call this before adding a dashlet. To add one use crm_add_dashlet. To replace the dashboard use crm_save_dashboard.", "admin"],
      ["crm_save_dashboard", "save_dashboard", anyArgs, "Save dashboard", "Save the current user's Home dashlets object. Needs dashlets. Pass dryRun to preview. Call this when asked to replace the Home dashboard. To add one dashlet use crm_add_dashlet.", "admin"],
      ["crm_add_dashlet", "add_dashlet", anyArgs, "Add dashlet", "Add one Home dashlet. Optional className, module, column, and id. Pass dryRun to preview. Call this when asked to add a report or module dashlet. Read current dashlets with crm_list_dashlets first.", "admin"],
      ["crm_schedule_report", "schedule_report", anyArgs, "Schedule report", "Create a scheduled report email job. Needs report_id; optional name, schedule, and email_recipients. Pass dryRun to preview. Call this when asked to email a report on a schedule. Get report_id from crm_list_reports.", "admin"],
    ];
    for (const [tool, action, schema, title, description, kind] of coverTools) {
      if (kind === "send" && !flags.allowSend) continue;
      if (kind === "admin" && !flags.allowAdmin) continue;
      const write = kind !== "read";
      server.registerTool(tool, {
        title,
        description,
        inputSchema: schema,
        annotations: write ? writeAnn : readAnn,
      }, wrap(tool, async (args, ctx) => {
        if (kind === "read") assertRead();
        if (kind === "write") assertUpdate();
        if (kind === "send") assertSend();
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
