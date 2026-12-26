<?php
/**
 * Remaining SuiteCRM jobs for the MCP: saved searches, audit, studio,
 * hooks, workflows, reports extras, users, system, and data quality.
 * User actions check ACL. Admin actions require an admin API user.
 * Writes honor dryRun. SQL from callers is never accepted.
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * Route one extra package action. Unknown names throw.
 */
function suitecrm_mcp_more(string $action, array $input): array
{
    $admin = [
        'update_field', 'save_dependent_dropdown', 'save_relationship', 'get_subpanel',         'save_subpanel', 'save_detail_button',
        'studio_impact', 'list_logic_hooks', 'save_logic_hook', 'remove_logic_hook', 'troubleshoot_logic_hook',
        'get_workflow', 'save_workflow_full', 'create_scheduler', 'list_scheduler_jobs',
        'save_role', 'get_role_permissions', 'save_role_permissions', 'list_user_status',
        'get_password_settings', 'set_password_settings', 'save_security_group', 'add_user_to_security_group',
        'visibility_audit', 'get_system_settings', 'set_system_settings', 'get_calendar_sync', 'set_calendar_sync',
        'list_connectors', 'list_oauth_clients', 'scheduler_health', 'read_logs', 'list_extensions',
        'field_dependencies', 'custom_code_registry', 'package_logic_hook', 'config_snapshot',
        'repair_rebuild', 'storage_usage', 'app_config', 'upgrade_assessment', 'incident_summary',
        'list_backups', 'create_backup', 'deployment_plan', 'list_dashlets', 'save_dashboard', 'add_dashlet',
        'schedule_report',
    ];
    if (in_array($action, $admin, true)) {
        suitecrm_mcp_require_flag('allowAdmin');
        suitecrm_mcp_require_admin();
    }

    return match ($action) {
        'audit_history' => suitecrm_mcp_audit_history($input),
        'record_footprint' => suitecrm_mcp_record_footprint($input),
        'list_saved_searches' => suitecrm_mcp_list_saved_searches($input),
        'get_saved_search' => suitecrm_mcp_get_saved_search($input),
        'run_saved_search' => suitecrm_mcp_run_saved_search($input),
        'save_saved_search' => suitecrm_mcp_save_saved_search($input),
        'fuzzy_duplicates' => suitecrm_mcp_fuzzy_duplicates($input),
        'user_calendar' => suitecrm_mcp_user_calendar($input),
        'team_availability' => suitecrm_mcp_team_availability($input),
        'list_document_revisions' => suitecrm_mcp_list_document_revisions($input),
        'list_surveys' => suitecrm_mcp_list_bean('Surveys', ['name', 'status', 'description']),
        'get_survey' => suitecrm_mcp_get_survey($input),
        'list_survey_responses' => suitecrm_mcp_list_survey_responses($input),
        'save_survey' => suitecrm_mcp_save_survey($input),
        'save_survey_question' => suitecrm_mcp_save_survey_question($input),
        'sla_breaches' => suitecrm_mcp_sla_breaches($input),
        'overdue_invoices' => suitecrm_mcp_overdue_invoices($input),
        'contract_renewals' => suitecrm_mcp_contract_renewals($input),
        'stalled_deals' => suitecrm_mcp_stalled_deals($input),
        'lost_deals' => suitecrm_mcp_lost_deals($input),
        'forecast_changes' => suitecrm_mcp_forecast_changes($input),
        'deal_briefing' => suitecrm_mcp_deal_briefing($input),
        'meeting_briefing' => suitecrm_mcp_meeting_briefing($input),
        'missing_correspondence' => suitecrm_mcp_missing_correspondence($input),
        'incomplete_records' => suitecrm_mcp_incomplete_records($input),
        'validate_emails' => suitecrm_mcp_validate_emails($input),
        'orphan_records' => suitecrm_mcp_orphan_records($input),
        'quality_scorecard' => suitecrm_mcp_quality_scorecard($input),
        'activity_coverage' => suitecrm_mcp_activity_coverage($input),
        'support_workload' => suitecrm_mcp_support_workload($input),
        'project_progress' => suitecrm_mcp_project_progress($input),
        'project_portfolio' => suitecrm_mcp_project_portfolio($input),
        'campaign_response' => suitecrm_mcp_campaign_response($input),
        'campaign_readiness' => suitecrm_mcp_campaign_readiness($input),
        'event_attendance' => suitecrm_mcp_event_attendance($input),
        'export_report' => suitecrm_mcp_export_report($input),
        'list_drafts' => suitecrm_mcp_list_drafts($input),
        'kb_search' => suitecrm_mcp_kb_search($input),
        'product_margins' => suitecrm_mcp_product_margins($input),
        'reconcile_list' => suitecrm_mcp_reconcile_list($input),
        'archive_records' => suitecrm_mcp_archive_records($input),
        'create_recurring_tasks' => suitecrm_mcp_create_recurring_tasks($input),
        'restore_links' => suitecrm_mcp_restore_links($input),
        'share_document' => suitecrm_mcp_share_document($input),
        'add_report_to_target_list' => suitecrm_mcp_add_report_to_target_list($input),
        'propose_cleanup' => suitecrm_mcp_propose_cleanup($input),
        'send_invites' => suitecrm_mcp_send_invites($input),
        'queue_campaign' => suitecrm_mcp_queue_campaign($input),
        'update_field' => suitecrm_mcp_update_field($input),
        'save_dependent_dropdown' => suitecrm_mcp_save_dependent_dropdown($input),
        'save_relationship' => suitecrm_mcp_save_relationship($input),
        'get_subpanel' => suitecrm_mcp_get_subpanel($input),
        'save_subpanel' => suitecrm_mcp_save_subpanel($input),
        'save_detail_button' => suitecrm_mcp_save_detail_button($input),
        'studio_impact' => suitecrm_mcp_studio_impact($input),
        'list_logic_hooks' => suitecrm_mcp_list_logic_hooks($input),
        'save_logic_hook' => suitecrm_mcp_save_logic_hook($input),
        'remove_logic_hook' => suitecrm_mcp_remove_logic_hook($input),
        'troubleshoot_logic_hook' => suitecrm_mcp_troubleshoot_logic_hook($input),
        'get_workflow' => suitecrm_mcp_get_workflow($input),
        'save_workflow_full' => suitecrm_mcp_save_workflow_full($input),
        'create_scheduler' => suitecrm_mcp_create_scheduler($input),
        'list_scheduler_jobs' => suitecrm_mcp_list_scheduler_jobs($input),
        'save_role' => suitecrm_mcp_save_role($input),
        'get_role_permissions' => suitecrm_mcp_get_role_permissions($input),
        'save_role_permissions' => suitecrm_mcp_save_role_permissions($input),
        'list_user_status' => suitecrm_mcp_list_user_status($input),
        'get_password_settings' => suitecrm_mcp_get_password_settings(),
        'set_password_settings' => suitecrm_mcp_set_password_settings($input),
        'save_security_group' => suitecrm_mcp_save_security_group($input),
        'add_user_to_security_group' => suitecrm_mcp_add_user_to_security_group($input),
        'visibility_audit' => suitecrm_mcp_visibility_audit($input),
        'get_system_settings' => suitecrm_mcp_get_system_settings(),
        'set_system_settings' => suitecrm_mcp_set_system_settings($input),
        'get_calendar_sync' => suitecrm_mcp_get_calendar_sync($input),
        'set_calendar_sync' => suitecrm_mcp_set_calendar_sync($input),
        'list_connectors' => suitecrm_mcp_list_connectors(),
        'list_oauth_clients' => suitecrm_mcp_list_oauth_clients(),
        'scheduler_health' => suitecrm_mcp_scheduler_health(),
        'read_logs' => suitecrm_mcp_read_logs($input),
        'list_extensions' => suitecrm_mcp_list_extensions(),
        'field_dependencies' => suitecrm_mcp_field_dependencies($input),
        'custom_code_registry' => suitecrm_mcp_custom_code_registry(),
        'package_logic_hook' => suitecrm_mcp_package_logic_hook($input),
        'config_snapshot' => suitecrm_mcp_config_snapshot($input),
        'repair_rebuild' => suitecrm_mcp_repair_rebuild($input),
        'storage_usage' => suitecrm_mcp_storage_usage(),
        'app_config' => suitecrm_mcp_app_config(),
        'instance_health' => suitecrm_mcp_instance_health(),
        'upgrade_assessment' => suitecrm_mcp_upgrade_assessment(),
        'incident_summary' => suitecrm_mcp_incident_summary(),
        'list_backups' => suitecrm_mcp_list_backups(),
        'create_backup' => suitecrm_mcp_create_backup($input),
        'deployment_plan' => suitecrm_mcp_deployment_plan(),
        'list_dashlets' => suitecrm_mcp_list_dashlets(),
        'save_dashboard' => suitecrm_mcp_save_dashboard($input),
        'add_dashlet' => suitecrm_mcp_add_dashlet($input),
        'schedule_report' => suitecrm_mcp_schedule_report($input),
        default => throw new InvalidArgumentException('Unknown action'),
    };
}

/** Compact ACL-visible rows from a bean list, capped. */
function suitecrm_mcp_scan(string $module, string $where, array $fields, int $limit, string $order = 'name'): array
{
    $bean = suitecrm_mcp_bean($module);
    $rows = [];
    foreach ($bean->get_full_list($order, $where) ?: [] as $record) {
        if (!$record->ACLAccess('view')) {
            continue;
        }
        $rows[] = suitecrm_mcp_row($record, $fields);
        if (count($rows) >= $limit) {
            break;
        }
    }
    return $rows;
}

/** Related id/name pairs for one link, capped. */
function suitecrm_mcp_related_rows(SugarBean $bean, string $link, int $limit = 20): array
{
    $rows = [];
    if (!$bean->load_relationship($link)) {
        return $rows;
    }
    foreach ($bean->$link->getBeans() ?: [] as $related) {
        if (!$related->ACLAccess('view')) {
            continue;
        }
        $rows[] = [
            'id' => $related->id,
            'module' => $related->module_dir,
            'name' => suitecrm_mcp_plain($related->name ?? trim(($related->first_name ?? '') . ' ' . ($related->last_name ?? ''))),
        ];
        if (count($rows) >= $limit) {
            break;
        }
    }
    return $rows;
}

function suitecrm_mcp_audit_history(array $input): array
{
    $record = suitecrm_mcp_view_bean((string) ($input['module'] ?? ''), (string) ($input['id'] ?? ''));
    $limit = min(100, max(1, (int) ($input['limit'] ?? 50)));
    $table = $record->get_audit_table_name();
    if (!$record->db->tableExists($table)) {
        return ['module' => $record->module_dir, 'id' => $record->id, 'audited' => false, 'rows' => []];
    }
    $sql = 'SELECT field_name, data_type, before_value_string, after_value_string, before_value_text, after_value_text, created_by, date_created FROM '
        . $table . ' WHERE parent_id = ' . $record->db->quoted($record->id) . ' ORDER BY date_created DESC';
    $res = $record->db->limitQuery($sql, 0, $limit);
    $rows = [];
    while ($row = $record->db->fetchByAssoc($res)) {
        $field = (string) ($row['field_name'] ?? '');
        if (suitecrm_mcp_sensitive_name($field)) {
            continue;
        }
        $rows[] = [
            'field' => $field,
            'before' => $row['before_value_string'] !== '' && $row['before_value_string'] !== null ? $row['before_value_string'] : $row['before_value_text'],
            'after' => $row['after_value_string'] !== '' && $row['after_value_string'] !== null ? $row['after_value_string'] : $row['after_value_text'],
            'created_by' => $row['created_by'],
            'date_created' => $row['date_created'],
        ];
    }
    return ['module' => $record->module_dir, 'id' => $record->id, 'audited' => true, 'count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_record_footprint(array $input): array
{
    $record = suitecrm_mcp_view_bean((string) ($input['module'] ?? ''), (string) ($input['id'] ?? ''));
    $wanted = $input['links'] ?? null;
    $links = [];
    foreach ($record->field_defs as $name => $def) {
        if (($def['type'] ?? '') !== 'link') {
            continue;
        }
        if (is_array($wanted) && $wanted !== [] && !in_array($name, $wanted, true)) {
            continue;
        }
        $related = suitecrm_mcp_related_rows($record, $name, 15);
        if ($related === []) {
            continue;
        }
        $links[$name] = $related;
    }
    return [
        'record' => suitecrm_mcp_row($record, ['name', 'assigned_user_id', 'date_modified']),
        'module' => $record->module_dir,
        'links' => $links,
    ];
}

function suitecrm_mcp_decode_search($contents)
{
    if (!is_string($contents) || $contents === '') {
        return [];
    }
    $json = json_decode($contents, true);
    if (is_array($json)) {
        return $json;
    }
    $raw = base64_decode($contents, true);
    if ($raw !== false) {
        $un = @unserialize($raw);
        if (is_array($un)) {
            return $un;
        }
    }
    return ['raw' => substr($contents, 0, 200)];
}

function suitecrm_mcp_list_saved_searches(array $input): array
{
    $user = suitecrm_mcp_require_user();
    $db = DBManagerFactory::getInstance();
    $sql = 'SELECT id, name, search_module FROM saved_search WHERE deleted = 0 AND assigned_user_id = ' . $db->quoted($user->id);
    if (!empty($input['module'])) {
        $sql .= ' AND search_module = ' . $db->quoted((string) $input['module']);
    }
    $sql .= ' ORDER BY name';
    $res = $db->query($sql);
    $rows = [];
    while ($row = $db->fetchByAssoc($res)) {
        $rows[] = $row;
    }
    return ['count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_get_saved_search(array $input): array
{
    $user = suitecrm_mcp_require_user();
    $db = DBManagerFactory::getInstance();
    $res = $db->query('SELECT id, name, search_module, assigned_user_id, contents FROM saved_search WHERE deleted = 0 AND id = ' . $db->quoted((string) ($input['id'] ?? '')));
    $row = $db->fetchByAssoc($res);
    if (empty($row['id']) || $row['assigned_user_id'] !== $user->id) {
        throw new RuntimeException('Saved search not found', 404);
    }
    return [
        'id' => $row['id'],
        'name' => $row['name'],
        'search_module' => $row['search_module'],
        'contents' => suitecrm_mcp_decode_search($row['contents']),
    ];
}

function suitecrm_mcp_save_saved_search(array $input): array
{
    $user = suitecrm_mcp_require_user();
    $name = (string) ($input['name'] ?? '');
    $module = (string) ($input['module'] ?? '');
    $contents = $input['contents'] ?? [];
    if ($name === '' || $module === '' || !is_array($contents)) {
        throw new InvalidArgumentException('name, module, and contents object required');
    }
    suitecrm_mcp_bean($module);
    $preview = ['name' => $name, 'module' => $module, 'contents' => $contents];
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    $search = !empty($input['id']) ? BeanFactory::getBean('SavedSearch', $input['id']) : BeanFactory::newBean('SavedSearch');
    if (!empty($input['id']) && (empty($search) || empty($search->id) || $search->assigned_user_id !== $user->id)) {
        throw new RuntimeException('Saved search not found', 404);
    }
    $search->name = $name;
    $search->search_module = $module;
    $search->assigned_user_id = $user->id;
    $payload = $contents;
    $payload['search_module'] = $module;
    $search->contents = base64_encode(serialize($payload));
    $search->save();
    $preview['id'] = $search->id;
    return ['dryRun' => false, 'saved' => $preview];
}

function suitecrm_mcp_run_saved_search(array $input): array
{
    $saved = suitecrm_mcp_get_saved_search($input);
    $module = (string) $saved['search_module'];
    $bean = suitecrm_mcp_bean($module);
    $contents = is_array($saved['contents']) ? $saved['contents'] : [];
    $filters = is_array($contents['filters'] ?? null) ? $contents['filters'] : $contents;
    $parts = [];
    foreach ($filters as $field => $value) {
        if (!is_string($field) || !suitecrm_mcp_allowed_field($bean, $field) || is_array($value)) {
            continue;
        }
        $parts[] = $bean->table_name . '.' . $field . ' LIKE ' . $bean->db->quoted('%' . $value . '%');
    }
    $where = $bean->table_name . '.deleted = 0' . ($parts ? ' AND (' . implode(' AND ', $parts) . ')' : '');
    $rows = suitecrm_mcp_scan($module, $where, $contents['fields'] ?? ['name'], min(100, (int) ($input['limit'] ?? 20)));
    return ['id' => $saved['id'], 'module' => $module, 'count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_norm($value): string
{
    $value = strtolower(trim((string) $value));
    return preg_replace('/[^a-z0-9@.+]+/', '', $value) ?? '';
}

function suitecrm_mcp_fuzzy_duplicates(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $bean = suitecrm_mcp_bean($module);
    $fields = $input['fields'] ?? ['name', 'email1', 'phone_work', 'phone_office'];
    $groups = [];
    $scanned = 0;
    foreach ($bean->get_full_list('name', $bean->table_name . '.deleted = 0') ?: [] as $record) {
        if (!$record->ACLAccess('view')) {
            continue;
        }
        $scanned++;
        if ($scanned > 500) {
            break;
        }
        foreach ((array) $fields as $field) {
            if (!is_string($field) || empty($record->$field)) {
                continue;
            }
            $key = $field . ':' . suitecrm_mcp_norm($record->$field);
            if ($key === $field . ':') {
                continue;
            }
            $groups[$key][] = ['id' => $record->id, 'name' => suitecrm_mcp_plain($record->name ?? ''), 'value' => $record->$field];
        }
    }
    $dupes = [];
    foreach ($groups as $key => $rows) {
        if (count($rows) > 1) {
            $dupes[] = ['match' => $key, 'count' => count($rows), 'rows' => $rows];
        }
        if (count($dupes) >= 50) {
            break;
        }
    }
    return ['module' => $module, 'scanned' => min($scanned, 500), 'groups' => $dupes];
}

function suitecrm_mcp_user_busy(string $userId, string $start, string $end): array
{
    $busy = [];
    foreach (['Meetings' => 'date_start', 'Calls' => 'date_start'] as $module => $field) {
        try {
            $bean = suitecrm_mcp_bean($module);
        } catch (Throwable $e) {
            continue;
        }
        $where = $bean->table_name . '.deleted = 0 AND ' . $bean->table_name . '.assigned_user_id = ' . $bean->db->quoted($userId)
            . ' AND ' . $bean->table_name . '.' . $field . ' >= ' . $bean->db->quoted($start)
            . ' AND ' . $bean->table_name . '.' . $field . ' <= ' . $bean->db->quoted($end);
        foreach (suitecrm_mcp_scan($module, $where, ['name', 'date_start', 'date_end', 'status', 'duration_hours'], 50, $field) as $row) {
            $row['module'] = $module;
            $busy[] = $row;
        }
    }
    return $busy;
}

function suitecrm_mcp_user_calendar(array $input): array
{
    $userId = (string) ($input['user_id'] ?? $GLOBALS['current_user']->id);
    $start = (string) ($input['start'] ?? '');
    $end = (string) ($input['end'] ?? '');
    if ($start === '' || $end === '') {
        throw new InvalidArgumentException('start and end required');
    }
    $busy = suitecrm_mcp_user_busy($userId, $start, $end);
    $tasks = [];
    try {
        $bean = suitecrm_mcp_bean('Tasks');
        $where = 'tasks.deleted = 0 AND tasks.assigned_user_id = ' . $bean->db->quoted($userId)
            . ' AND tasks.date_due >= ' . $bean->db->quoted($start) . ' AND tasks.date_due <= ' . $bean->db->quoted($end);
        $tasks = suitecrm_mcp_scan('Tasks', $where, ['name', 'status', 'date_due', 'priority'], 50, 'date_due');
    } catch (Throwable $e) {
    }
    return ['user_id' => $userId, 'busy' => $busy, 'tasks' => $tasks];
}

function suitecrm_mcp_team_availability(array $input): array
{
    $start = (string) ($input['start'] ?? '');
    $end = (string) ($input['end'] ?? '');
    $ids = $input['user_ids'] ?? [];
    if ($start === '' || $end === '' || !is_array($ids) || $ids === []) {
        throw new InvalidArgumentException('user_ids, start, and end required');
    }
    $out = [];
    foreach (array_slice($ids, 0, 20) as $id) {
        $busy = suitecrm_mcp_user_busy((string) $id, $start, $end);
        $out[] = ['user_id' => $id, 'busy_count' => count($busy), 'busy' => $busy, 'free' => $busy === []];
    }
    return ['start' => $start, 'end' => $end, 'users' => $out];
}

function suitecrm_mcp_list_document_revisions(array $input): array
{
    $doc = suitecrm_mcp_view_bean('Documents', (string) ($input['id'] ?? ''));
    $bean = BeanFactory::newBean('DocumentRevisions');
    $rows = [];
    foreach ($bean->get_full_list('date_entered DESC', 'document_revisions.document_id = ' . $bean->db->quoted($doc->id)) ?: [] as $rev) {
        $rows[] = ['id' => $rev->id, 'revision' => $rev->revision, 'filename' => $rev->filename, 'change_log' => $rev->change_log, 'date_entered' => $rev->date_entered];
    }
    return ['document_id' => $doc->id, 'count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_get_survey(array $input): array
{
    $survey = suitecrm_mcp_view_bean('Surveys', (string) ($input['id'] ?? ''));
    $questions = [];
    if ($survey->load_relationship('surveys_surveyquestions')) {
        foreach ($survey->surveys_surveyquestions->getBeans() ?: [] as $q) {
            $questions[] = suitecrm_mcp_row($q, ['name', 'type', 'sort_order']);
        }
    }
    return ['survey' => suitecrm_mcp_row($survey, ['name', 'status', 'description']), 'questions' => $questions];
}

function suitecrm_mcp_list_survey_responses(array $input): array
{
    $survey = suitecrm_mcp_view_bean('Surveys', (string) ($input['id'] ?? ''));
    $db = $survey->db;
    $sql = 'SELECT sqr.id, sqr.answer, sqr.surveyquestion_id, sr.contact_id, sr.survey_id FROM surveyquestionresponses sqr'
        . ' INNER JOIN surveyresponses sr ON sr.id = sqr.surveyresponse_id AND sr.deleted = 0'
        . ' WHERE sqr.deleted = 0 AND sr.survey_id = ' . $db->quoted($survey->id)
        . ' ORDER BY sqr.date_entered DESC';
    $res = $db->limitQuery($sql, 0, 100);
    $rows = [];
    while ($row = $db->fetchByAssoc($res)) {
        $rows[] = $row;
    }
    return ['survey_id' => $survey->id, 'count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_save_survey(array $input): array
{
    if (!ACLController::checkAccess('Surveys', 'edit', true)) {
        throw new RuntimeException('ACL denied', 403);
    }
    $bean = !empty($input['id']) ? BeanFactory::getBean('Surveys', $input['id']) : BeanFactory::newBean('Surveys');
    foreach (['name', 'status', 'description'] as $field) {
        if (array_key_exists($field, $input)) {
            $bean->$field = $input[$field];
        }
    }
    $preview = suitecrm_mcp_row($bean, ['name', 'status']);
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    $bean->save();
    $preview['id'] = $bean->id;
    return ['dryRun' => false, 'saved' => $preview];
}

function suitecrm_mcp_save_survey_question(array $input): array
{
    $survey = suitecrm_mcp_view_bean('Surveys', (string) ($input['survey_id'] ?? ''));
    $bean = !empty($input['id']) ? BeanFactory::getBean('SurveyQuestions', $input['id']) : BeanFactory::newBean('SurveyQuestions');
    $bean->name = (string) ($input['name'] ?? $bean->name);
    $bean->type = (string) ($input['type'] ?? $bean->type ?: 'Text');
    $bean->sort_order = (int) ($input['sort_order'] ?? $bean->sort_order ?: 1);
    $bean->survey_id = $survey->id;
    $preview = ['survey_id' => $survey->id, 'name' => $bean->name, 'type' => $bean->type];
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    $bean->save();
    if ($survey->load_relationship('surveys_surveyquestions')) {
        $survey->surveys_surveyquestions->add($bean->id);
    }
    $preview['id'] = $bean->id;
    return ['dryRun' => false, 'saved' => $preview];
}

function suitecrm_mcp_sla_breaches(array $input): array
{
    $hours = max(1, (int) ($input['hours'] ?? 24));
    $bean = suitecrm_mcp_bean('Cases');
    $cutoff = date('Y-m-d H:i:s', time() - $hours * 3600);
    $where = "cases.deleted = 0 AND cases.state != 'Closed' AND cases.date_entered <= " . $bean->db->quoted($cutoff);
    $rows = suitecrm_mcp_scan('Cases', $where, ['name', 'status', 'priority', 'state', 'date_entered', 'assigned_user_id'], 50, 'date_entered');
    return ['hours' => $hours, 'count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_overdue_invoices(array $input): array
{
    $bean = suitecrm_mcp_bean('AOS_Invoices');
    $today = date('Y-m-d');
    $where = "aos_invoices.deleted = 0 AND aos_invoices.due_date < " . $bean->db->quoted($today) . " AND aos_invoices.status != 'Paid'";
    $rows = suitecrm_mcp_scan('AOS_Invoices', $where, ['name', 'status', 'due_date', 'total_amount', 'billing_account_id'], 50, 'due_date');
    return ['count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_contract_renewals(array $input): array
{
    $days = max(1, (int) ($input['days'] ?? 30));
    $bean = suitecrm_mcp_bean('AOS_Contracts');
    $until = date('Y-m-d', time() + $days * 86400);
    $field = !empty($bean->field_defs['end_date']) ? 'end_date' : 'renewal_reminder_date';
    $where = 'aos_contracts.deleted = 0 AND aos_contracts.' . $field . ' IS NOT NULL AND aos_contracts.' . $field . ' <= ' . $bean->db->quoted($until);
    $rows = suitecrm_mcp_scan('AOS_Contracts', $where, ['name', 'status', 'start_date', 'end_date', 'total_contract_value'], 50, $field);
    return ['days' => $days, 'count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_stalled_deals(array $input): array
{
    $days = max(1, (int) ($input['days'] ?? 14));
    $bean = suitecrm_mcp_bean('Opportunities');
    $cutoff = date('Y-m-d H:i:s', time() - $days * 86400);
    $where = "opportunities.deleted = 0 AND opportunities.sales_stage NOT IN ('Closed Won','Closed Lost') AND opportunities.date_modified <= " . $bean->db->quoted($cutoff);
    $rows = suitecrm_mcp_scan('Opportunities', $where, ['name', 'sales_stage', 'amount', 'date_modified', 'assigned_user_id'], 50, 'date_modified');
    return ['days' => $days, 'count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_lost_deals(array $input): array
{
    $bean = suitecrm_mcp_bean('Opportunities');
    $where = "opportunities.deleted = 0 AND opportunities.sales_stage = 'Closed Lost'";
    $rows = suitecrm_mcp_scan('Opportunities', $where, ['name', 'amount', 'sales_stage', 'description', 'date_closed', 'assigned_user_id'], 50, 'date_modified DESC');
    return ['count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_forecast_changes(array $input): array
{
    $limit = min(50, max(1, (int) ($input['limit'] ?? 20)));
    $bean = suitecrm_mcp_bean('Opportunities');
    $table = $bean->get_audit_table_name();
    if (!$bean->db->tableExists($table)) {
        return ['audited' => false, 'rows' => []];
    }
    $sql = 'SELECT parent_id, field_name, before_value_string, after_value_string, date_created FROM ' . $table
        . " WHERE field_name IN ('amount','sales_stage','probability','date_closed') ORDER BY date_created DESC";
    $res = $bean->db->limitQuery($sql, 0, $limit);
    $rows = [];
    while ($row = $bean->db->fetchByAssoc($res)) {
        $opp = BeanFactory::getBean('Opportunities', $row['parent_id']);
        if (empty($opp) || empty($opp->id) || !$opp->ACLAccess('view')) {
            continue;
        }
        $rows[] = ['id' => $opp->id, 'name' => $opp->name, 'field' => $row['field_name'], 'before' => $row['before_value_string'], 'after' => $row['after_value_string'], 'date_created' => $row['date_created']];
    }
    return ['audited' => true, 'count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_deal_briefing(array $input): array
{
    $opp = suitecrm_mcp_view_bean('Opportunities', (string) ($input['id'] ?? ''));
    return [
        'opportunity' => suitecrm_mcp_row($opp, ['name', 'amount', 'sales_stage', 'date_closed', 'description', 'assigned_user_id']),
        'accounts' => suitecrm_mcp_related_rows($opp, 'accounts'),
        'contacts' => suitecrm_mcp_related_rows($opp, 'contacts'),
        'meetings' => suitecrm_mcp_related_rows($opp, 'meetings'),
        'calls' => suitecrm_mcp_related_rows($opp, 'calls'),
        'tasks' => suitecrm_mcp_related_rows($opp, 'tasks'),
        'notes' => suitecrm_mcp_related_rows($opp, 'notes'),
    ];
}

function suitecrm_mcp_meeting_briefing(array $input): array
{
    $meeting = suitecrm_mcp_view_bean('Meetings', (string) ($input['id'] ?? ''));
    return [
        'meeting' => suitecrm_mcp_row($meeting, ['name', 'date_start', 'date_end', 'status', 'location', 'description', 'parent_type', 'parent_id']),
        'invitees' => [
            'users' => suitecrm_mcp_related_rows($meeting, 'users'),
            'contacts' => suitecrm_mcp_related_rows($meeting, 'contacts'),
            'leads' => suitecrm_mcp_related_rows($meeting, 'leads'),
        ],
        'notes' => suitecrm_mcp_related_rows($meeting, 'notes'),
    ];
}

function suitecrm_mcp_missing_correspondence(array $input): array
{
    $module = (string) ($input['module'] ?? 'Accounts');
    $days = max(1, (int) ($input['days'] ?? 30));
    $bean = suitecrm_mcp_bean($module);
    $cutoff = date('Y-m-d H:i:s', time() - $days * 86400);
    $missing = [];
    $scanned = 0;
    foreach ($bean->get_full_list('name', $bean->table_name . '.deleted = 0') ?: [] as $record) {
        if (!$record->ACLAccess('view')) {
            continue;
        }
        $scanned++;
        if ($scanned > 100) {
            break;
        }
        $has = false;
        foreach (['emails', 'calls', 'meetings', 'notes'] as $link) {
            if (!$record->load_relationship($link)) {
                continue;
            }
            foreach ($record->$link->getBeans() ?: [] as $rel) {
                if (!empty($rel->date_entered) && $rel->date_entered >= $cutoff) {
                    $has = true;
                    break 2;
                }
            }
        }
        if (!$has) {
            $missing[] = ['id' => $record->id, 'name' => suitecrm_mcp_plain($record->name ?? '')];
        }
    }
    return ['module' => $module, 'days' => $days, 'count' => count($missing), 'rows' => $missing];
}

function suitecrm_mcp_incomplete_records(array $input): array
{
    $module = (string) ($input['module'] ?? 'Accounts');
    $fields = $input['fields'] ?? ['name'];
    $bean = suitecrm_mcp_bean($module);
    $rows = [];
    $scanned = 0;
    foreach ($bean->get_full_list('name', $bean->table_name . '.deleted = 0') ?: [] as $record) {
        if (!$record->ACLAccess('view')) {
            continue;
        }
        $scanned++;
        if ($scanned > 200) {
            break;
        }
        $empty = [];
        foreach ((array) $fields as $field) {
            if (is_string($field) && suitecrm_mcp_allowed_field($bean, $field) && ($record->$field === null || $record->$field === '')) {
                $empty[] = $field;
            }
        }
        if ($empty) {
            $rows[] = ['id' => $record->id, 'name' => suitecrm_mcp_plain($record->name ?? ''), 'missing' => $empty];
        }
        if (count($rows) >= 50) {
            break;
        }
    }
    return ['module' => $module, 'count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_record_email(SugarBean $record): string
{
    if (!empty($record->email1)) {
        return (string) $record->email1;
    }
    $db = $record->db;
    $res = $db->query(
        'SELECT ea.email_address FROM email_addr_bean_rel ear INNER JOIN email_addresses ea ON ea.id = ear.email_address_id'
        . ' WHERE ear.deleted = 0 AND ea.deleted = 0 AND ear.bean_id = ' . $db->quoted($record->id)
        . ' ORDER BY ear.primary_address DESC'
    );
    $row = $db->fetchByAssoc($res);
    return (string) ($row['email_address'] ?? '');
}

function suitecrm_mcp_validate_emails(array $input): array
{
    $module = (string) ($input['module'] ?? 'Contacts');
    $bean = suitecrm_mcp_bean($module);
    $bad = [];
    $seen = [];
    foreach ($bean->get_full_list('name', $bean->table_name . '.deleted = 0') ?: [] as $record) {
        if (!$record->ACLAccess('view')) {
            continue;
        }
        $email = suitecrm_mcp_record_email($record);
        $issue = null;
        if ($email === '') {
            $issue = 'missing';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $issue = 'invalid';
        } elseif (isset($seen[strtolower($email)])) {
            $issue = 'duplicate';
        } else {
            $seen[strtolower($email)] = $record->id;
        }
        if ($issue !== null) {
            $bad[] = ['id' => $record->id, 'name' => suitecrm_mcp_plain($record->name ?? ''), 'email1' => $email, 'issue' => $issue];
        }
        if (count($bad) >= 50) {
            break;
        }
    }
    return ['module' => $module, 'count' => count($bad), 'rows' => $bad];
}

function suitecrm_mcp_orphan_records(array $input): array
{
    $module = (string) ($input['module'] ?? 'Contacts');
    $link = (string) ($input['link'] ?? 'accounts');
    $bean = suitecrm_mcp_bean($module);
    $rows = [];
    $scanned = 0;
    foreach ($bean->get_full_list('name', $bean->table_name . '.deleted = 0') ?: [] as $record) {
        if (!$record->ACLAccess('view')) {
            continue;
        }
        $scanned++;
        if ($scanned > 200) {
            break;
        }
        $related = suitecrm_mcp_related_rows($record, $link, 1);
        $fk = $input['field'] ?? '';
        $emptyFk = $fk !== '' && empty($record->$fk);
        if ($related === [] || $emptyFk) {
            $rows[] = ['id' => $record->id, 'name' => suitecrm_mcp_plain($record->name ?? '')];
        }
        if (count($rows) >= 50) {
            break;
        }
    }
    return ['module' => $module, 'link' => $link, 'count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_quality_scorecard(array $input): array
{
    $module = (string) ($input['module'] ?? 'Accounts');
    $fields = $input['fields'] ?? ['name', 'email1', 'phone_office'];
    $incomplete = suitecrm_mcp_incomplete_records(['module' => $module, 'fields' => $fields]);
    $emails = in_array($module, ['Contacts', 'Leads', 'Accounts'], true) ? suitecrm_mcp_validate_emails(['module' => $module]) : ['count' => 0];
    $dupes = suitecrm_mcp_fuzzy_duplicates(['module' => $module]);
    $bean = suitecrm_mcp_bean($module);
    $total = 0;
    foreach ($bean->get_full_list() ?: [] as $record) {
        if ($record->ACLAccess('view')) {
            $total++;
        }
        if ($total >= 500) {
            break;
        }
    }
    $issues = $incomplete['count'] + $emails['count'] + count($dupes['groups']);
    $score = $total === 0 ? 100 : max(0, 100 - (int) round(($issues / max($total, 1)) * 100));
    return ['module' => $module, 'sampled' => $total, 'score' => $score, 'incomplete' => $incomplete['count'], 'invalid_emails' => $emails['count'], 'duplicate_groups' => count($dupes['groups'])];
}

function suitecrm_mcp_activity_coverage(array $input): array
{
    $module = (string) ($input['module'] ?? 'Accounts');
    $days = max(1, (int) ($input['days'] ?? 30));
    return suitecrm_mcp_missing_correspondence(['module' => $module, 'days' => $days]);
}

function suitecrm_mcp_support_workload(array $input): array
{
    $bean = suitecrm_mcp_bean('Cases');
    $byUser = [];
    foreach ($bean->get_full_list('name', "cases.deleted = 0 AND cases.state != 'Closed'") ?: [] as $case) {
        if (!$case->ACLAccess('view')) {
            continue;
        }
        $uid = $case->assigned_user_id ?: 'unassigned';
        $byUser[$uid] = ($byUser[$uid] ?? 0) + 1;
    }
    return ['open_by_user' => $byUser, 'open_total' => array_sum($byUser)];
}

function suitecrm_mcp_project_progress(array $input): array
{
    $project = suitecrm_mcp_view_bean('Project', (string) ($input['id'] ?? ''));
    $tasks = [];
    if ($project->load_relationship('project_tasks') || $project->load_relationship('projecttask')) {
        $link = $project->load_relationship('project_tasks') ? 'project_tasks' : 'projecttask';
        foreach ($project->$link->getBeans() ?: [] as $task) {
            $tasks[] = suitecrm_mcp_row($task, ['name', 'status', 'date_due', 'assigned_user_id', 'percent_complete']);
        }
    }
    $done = count(array_filter($tasks, fn($t) => in_array($t['status'] ?? '', ['Completed', 'complete'], true)));
    return ['project' => suitecrm_mcp_row($project, ['name', 'status', 'estimated_start_date', 'estimated_end_date']), 'task_count' => count($tasks), 'completed' => $done, 'tasks' => $tasks];
}

function suitecrm_mcp_project_portfolio(array $input): array
{
    $rows = suitecrm_mcp_scan('Project', 'project.deleted = 0', ['name', 'status', 'estimated_start_date', 'estimated_end_date', 'assigned_user_id'], 50);
    return ['count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_campaign_response(array $input): array
{
    return suitecrm_mcp_list_campaign_log($input);
}

function suitecrm_mcp_campaign_readiness(array $input): array
{
    $campaign = suitecrm_mcp_view_bean('Campaigns', (string) ($input['id'] ?? ''));
    $lists = suitecrm_mcp_related_rows($campaign, 'prospectlists', 50);
    $marketing = [];
    if ($campaign->load_relationship('emailmarketing')) {
        foreach ($campaign->emailmarketing->getBeans() ?: [] as $row) {
            $marketing[] = suitecrm_mcp_row($row, ['name', 'status', 'inbound_email_id', 'template_id', 'date_start']);
        }
    }
    $ready = $lists !== [] && $marketing !== [];
    foreach ($marketing as $row) {
        if (empty($row['inbound_email_id'])) {
            $ready = false;
        }
    }
    return ['campaign' => suitecrm_mcp_row($campaign, ['name', 'status', 'campaign_type', 'start_date']), 'lists' => $lists, 'marketing' => $marketing, 'ready' => $ready];
}

function suitecrm_mcp_event_attendance(array $input): array
{
    $event = suitecrm_mcp_view_bean('FP_events', (string) ($input['id'] ?? ''));
    return [
        'event' => suitecrm_mcp_row($event, ['name', 'date_start', 'date_end']),
        'invitees' => [
            'contacts' => suitecrm_mcp_related_rows($event, 'fp_events_contacts', 50),
            'leads' => suitecrm_mcp_related_rows($event, 'fp_events_leads_1', 50),
            'prospects' => suitecrm_mcp_related_rows($event, 'fp_events_prospects_1', 50),
        ],
    ];
}

function suitecrm_mcp_export_report(array $input): array
{
    $run = suitecrm_mcp_run_report($input);
    $lines = [];
    if (!empty($run['rows'][0]) && is_array($run['rows'][0])) {
        $headers = array_keys($run['rows'][0]);
        $lines[] = implode(',', array_map(fn($h) => '"' . str_replace('"', '""', (string) $h) . '"', $headers));
        foreach ($run['rows'] as $row) {
            $lines[] = implode(',', array_map(fn($h) => '"' . str_replace('"', '""', (string) ($row[$h] ?? '')) . '"', $headers));
        }
    }
    return ['id' => $run['id'], 'name' => $run['name'], 'count' => $run['count'], 'csv' => implode("\n", $lines)];
}

function suitecrm_mcp_list_drafts(array $input): array
{
    $bean = suitecrm_mcp_bean('Emails');
    $where = "emails.deleted = 0 AND emails.status = 'draft'";
    $rows = suitecrm_mcp_scan('Emails', $where, ['name', 'status', 'to_addrs', 'date_entered', 'parent_type', 'parent_id'], min(50, (int) ($input['limit'] ?? 20)), 'date_entered DESC');
    return ['count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_kb_search(array $input): array
{
    $query = trim((string) ($input['query'] ?? ''));
    if ($query === '') {
        throw new InvalidArgumentException('query required');
    }
    return suitecrm_mcp_global_search(['query' => $query, 'modules' => ['AOK_KnowledgeBase'], 'limit' => 20]);
}

function suitecrm_mcp_product_margins(array $input): array
{
    $bean = suitecrm_mcp_bean('AOS_Products');
    $rows = [];
    foreach ($bean->get_full_list('name', 'aos_products.deleted = 0') ?: [] as $product) {
        if (!$product->ACLAccess('view')) {
            continue;
        }
        $price = (float) ($product->price ?? 0);
        $cost = (float) ($product->cost ?? 0);
        $rows[] = ['id' => $product->id, 'name' => $product->name, 'price' => $price, 'cost' => $cost, 'margin' => $price - $cost];
        if (count($rows) >= 50) {
            break;
        }
    }
    return ['count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_reconcile_list(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $field = (string) ($input['field'] ?? 'email1');
    $values = $input['values'] ?? [];
    if (!is_array($values) || $values === []) {
        throw new InvalidArgumentException('values list required');
    }
    $bean = suitecrm_mcp_bean($module);
    if (!suitecrm_mcp_allowed_field($bean, $field) && $field !== 'name') {
        throw new InvalidArgumentException('Field is not allowed');
    }
    $found = [];
    $missing = [];
    foreach (array_slice($values, 0, 100) as $value) {
        $where = $bean->table_name . '.deleted = 0 AND ' . $bean->table_name . '.' . $field . ' = ' . $bean->db->quoted((string) $value);
        $rows = suitecrm_mcp_scan($module, $where, ['name', $field], 5);
        if ($rows) {
            $found[] = ['value' => $value, 'rows' => $rows];
        } else {
            $missing[] = $value;
        }
    }
    return ['module' => $module, 'field' => $field, 'found' => $found, 'missing' => $missing];
}

function suitecrm_mcp_archive_records(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $ids = $input['ids'] ?? [];
    $field = (string) ($input['field'] ?? 'status');
    $value = $input['value'] ?? 'Inactive';
    if (!is_array($ids) || $ids === []) {
        throw new InvalidArgumentException('ids required');
    }
    $changed = [];
    foreach (array_slice($ids, 0, 100) as $id) {
        $record = BeanFactory::getBean($module, (string) $id);
        if (empty($record) || empty($record->id) || !$record->ACLAccess('edit')) {
            continue;
        }
        if (empty($record->field_defs[$field])) {
            throw new InvalidArgumentException('Archive field not on module');
        }
        $changed[] = ['id' => $record->id, 'name' => $record->name, $field => $record->$field, 'to' => $value];
        if (empty($input['dryRun'])) {
            $record->$field = $value;
            $record->save();
        }
    }
    return ['dryRun' => !empty($input['dryRun']), 'field' => $field, 'value' => $value, 'rows' => $changed];
}

function suitecrm_mcp_create_recurring_tasks(array $input): array
{
    if (!ACLController::checkAccess('Tasks', 'edit', true)) {
        throw new RuntimeException('ACL denied', 403);
    }
    $name = (string) ($input['name'] ?? '');
    $count = min(52, max(1, (int) ($input['count'] ?? 4)));
    $interval = max(1, (int) ($input['interval_days'] ?? 7));
    $start = (string) ($input['date_due'] ?? date('Y-m-d'));
    if ($name === '') {
        throw new InvalidArgumentException('name required');
    }
    $planned = [];
    for ($i = 0; $i < $count; $i++) {
        $planned[] = ['name' => $name . ' #' . ($i + 1), 'date_due' => date('Y-m-d', strtotime($start . ' +' . ($i * $interval) . ' days'))];
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_create' => $planned];
    }
    $created = [];
    foreach ($planned as $row) {
        $task = BeanFactory::newBean('Tasks');
        $task->name = $row['name'];
        $task->date_due = $row['date_due'];
        $task->status = 'Not Started';
        $task->assigned_user_id = $input['assigned_user_id'] ?? $GLOBALS['current_user']->id;
        $task->parent_type = $input['parent_type'] ?? '';
        $task->parent_id = $input['parent_id'] ?? '';
        $task->save();
        $created[] = ['id' => $task->id, 'name' => $task->name, 'date_due' => $task->date_due];
    }
    return ['dryRun' => false, 'created' => $created];
}

function suitecrm_mcp_restore_links(array $input): array
{
    $module = (string) ($input['module'] ?? 'Contacts');
    $link = (string) ($input['link'] ?? 'accounts');
    $field = (string) ($input['field'] ?? 'account_id');
    $bean = suitecrm_mcp_bean($module);
    $fixed = [];
    $scanned = 0;
    foreach ($bean->get_full_list('name', $bean->table_name . '.deleted = 0') ?: [] as $record) {
        if (!$record->ACLAccess('edit')) {
            continue;
        }
        $scanned++;
        if ($scanned > 100) {
            break;
        }
        if (!empty($record->$field) || !$record->load_relationship($link)) {
            continue;
        }
        $related = $record->$link->getBeans() ?: [];
        $first = reset($related);
        if (empty($first) || empty($first->id)) {
            continue;
        }
        $fixed[] = ['id' => $record->id, 'name' => $record->name, $field => $first->id];
        if (empty($input['dryRun'])) {
            $record->$field = $first->id;
            $record->save();
        }
        if (count($fixed) >= 50) {
            break;
        }
    }
    return ['dryRun' => !empty($input['dryRun']), 'rows' => $fixed];
}

function suitecrm_mcp_share_document(array $input): array
{
    $doc = suitecrm_mcp_view_bean('Documents', (string) ($input['id'] ?? ''));
    $module = (string) ($input['related_module'] ?? '');
    $relatedId = (string) ($input['related_id'] ?? '');
    $link = (string) ($input['link'] ?? strtolower($module));
    $related = suitecrm_mcp_view_bean($module, $relatedId);
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_link' => ['document_id' => $doc->id, 'related_module' => $module, 'related_id' => $related->id, 'link' => $link]];
    }
    if (!$doc->ACLAccess('edit') || !$doc->load_relationship($link)) {
        throw new RuntimeException('Cannot link document', 403);
    }
    $doc->$link->add($related->id);
    return ['dryRun' => false, 'linked' => ['document_id' => $doc->id, 'related_id' => $related->id]];
}

function suitecrm_mcp_add_report_to_target_list(array $input): array
{
    $run = suitecrm_mcp_run_report(['id' => (string) ($input['report_id'] ?? '')]);
    $listId = (string) ($input['list_id'] ?? '');
    $module = (string) ($input['module'] ?? '');
    $added = [];
    foreach ($run['rows'] as $row) {
        $id = (string) ($row['id'] ?? '');
        if ($id === '') {
            continue;
        }
        $added[] = $id;
        if (empty($input['dryRun'])) {
            suitecrm_mcp_add_to_target_list(['list_id' => $listId, 'module' => $module, 'id' => $id]);
        }
    }
    return ['dryRun' => !empty($input['dryRun']), 'list_id' => $listId, 'count' => count($added), 'ids' => $added];
}

function suitecrm_mcp_propose_cleanup(array $input): array
{
    $module = (string) ($input['module'] ?? 'Contacts');
    $kind = (string) ($input['kind'] ?? 'phone');
    $bean = suitecrm_mcp_bean($module);
    $fields = $kind === 'email' ? ['email1'] : ($kind === 'name' ? ['name', 'first_name', 'last_name'] : ['phone_work', 'phone_mobile', 'phone_office', 'phone_home']);
    $changes = [];
    foreach ($bean->get_full_list('name', $bean->table_name . '.deleted = 0') ?: [] as $record) {
        if (!$record->ACLAccess('edit')) {
            continue;
        }
        $row = ['id' => $record->id, 'name' => $record->name, 'changes' => []];
        foreach ($fields as $field) {
            if (empty($record->field_defs[$field]) || $record->$field === null || $record->$field === '') {
                continue;
            }
            $current = (string) $record->$field;
            $next = $kind === 'phone' ? preg_replace('/[^\d+]/', '', $current) : trim(preg_replace('/\s+/', ' ', $current));
            if ($kind === 'email') {
                $next = strtolower(trim($current));
            }
            if ($next !== $current) {
                $row['changes'][$field] = ['from' => $current, 'to' => $next];
            }
        }
        if ($row['changes']) {
            $changes[] = $row;
        }
        if (count($changes) >= 50) {
            break;
        }
    }
    if (empty($input['dryRun'])) {
        foreach ($changes as $row) {
            $record = BeanFactory::getBean($module, $row['id']);
            foreach ($row['changes'] as $field => $pair) {
                $record->$field = $pair['to'];
            }
            $record->save();
        }
    }
    return ['dryRun' => !empty($input['dryRun']), 'kind' => $kind, 'count' => count($changes), 'rows' => $changes];
}

function suitecrm_mcp_send_invites(array $input): array
{
    $module = (string) ($input['module'] ?? 'Meetings');
    if (!in_array($module, ['Meetings', 'Calls'], true)) {
        throw new InvalidArgumentException('module must be Meetings or Calls');
    }
    $record = suitecrm_mcp_view_bean($module, (string) ($input['id'] ?? ''));
    if (!$record->ACLAccess('edit')) {
        throw new RuntimeException('ACL denied', 403);
    }
    $invitees = [
        'users' => suitecrm_mcp_related_rows($record, 'users'),
        'contacts' => suitecrm_mcp_related_rows($record, 'contacts'),
        'leads' => suitecrm_mcp_related_rows($record, 'leads'),
    ];
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_notify' => ['module' => $module, 'id' => $record->id, 'invitees' => $invitees]];
    }
    $record->save(true);
    return ['dryRun' => false, 'notified' => ['module' => $module, 'id' => $record->id, 'invitees' => $invitees]];
}

function suitecrm_mcp_queue_campaign(array $input): array
{
    $ready = suitecrm_mcp_campaign_readiness($input);
    if (empty($ready['ready'])) {
        return ['queued' => false, 'reason' => 'Campaign is missing a target list or marketing mailbox', 'readiness' => $ready];
    }
    $campaign = suitecrm_mcp_view_bean('Campaigns', (string) ($input['id'] ?? ''));
    if (!$campaign->ACLAccess('edit')) {
        throw new RuntimeException('ACL denied', 403);
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_queue' => $ready];
    }
    global $current_user, $timedate;
    $queued = 0;
    foreach ($ready['marketing'] as $marketingRow) {
        $marketing = BeanFactory::getBean('EmailMarketing', $marketingRow['id']);
        if (empty($marketing) || empty($marketing->id)) {
            continue;
        }
        $send = $campaign->db->quoted($timedate->nowDb());
        foreach ($ready['lists'] as $list) {
            $listId = $campaign->db->quoted($list['id']);
            $campaignId = $campaign->db->quoted($campaign->id);
            $marketingId = $campaign->db->quoted($marketing->id);
            $campaign->db->query("DELETE FROM emailman WHERE campaign_id = {$campaignId} AND marketing_id = {$marketingId} AND list_id = {$listId}");
            $campaign->db->query(
                "INSERT INTO emailman (date_entered, user_id, campaign_id, marketing_id, list_id, related_id, related_type, send_date_time)
                 SELECT " . $campaign->db->quoted($timedate->nowDb()) . ", " . $campaign->db->quoted($current_user->id) . ", {$campaignId}, {$marketingId}, plp.prospect_list_id, plp.related_id, plp.related_type, {$send}
                 FROM prospect_lists_prospects plp
                 WHERE plp.prospect_list_id = {$listId} AND plp.deleted = 0"
            );
            $queued++;
        }
        $marketing->status = 'queued';
        $marketing->save();
    }
    $campaign->status = 'sending';
    $campaign->save();
    return ['dryRun' => false, 'queued_lists' => $queued, 'campaign_id' => $campaign->id];
}

function suitecrm_mcp_field_is_searchable(string $module, string $name): bool
{
    try {
        [$path] = suitecrm_mcp_layout_file($module, 'search');
    } catch (InvalidArgumentException $e) {
        return false;
    }
    $searchdefs = [];
    include $path;
    $layout = $searchdefs[$module]['layout'] ?? [];
    return isset($layout['basic_search'][$name]) || isset($layout['advanced_search'][$name]);
}

function suitecrm_mcp_set_field_searchable(string $module, string $name, bool $on): void
{
    [$path, $custom] = suitecrm_mcp_layout_file($module, 'search');
    $searchdefs = [];
    include $path;
    if (empty($searchdefs[$module]['layout']) || !is_array($searchdefs[$module]['layout'])) {
        throw new InvalidArgumentException('Search layout not found');
    }
    foreach (['basic_search', 'advanced_search'] as $view) {
        if (!isset($searchdefs[$module]['layout'][$view]) || !is_array($searchdefs[$module]['layout'][$view])) {
            $searchdefs[$module]['layout'][$view] = [];
        }
        if ($on) {
            $searchdefs[$module]['layout'][$view][$name] = ['name' => $name, 'default' => true];
        } else {
            unset($searchdefs[$module]['layout'][$view][$name]);
        }
    }
    $dir = dirname($custom);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    file_put_contents($custom, "<?php\nif (!defined('sugarEntry') || !sugarEntry) {\n    die('Not A Valid Entry Point');\n}\n\$searchdefs = " . var_export($searchdefs, true) . ";\n");
}

function suitecrm_mcp_update_field(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $name = (string) ($input['name'] ?? '');
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $module) || !preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
        throw new InvalidArgumentException('Invalid module or field name');
    }
    $bean = BeanFactory::newBean($module);
    if (empty($bean) || empty($bean->field_defs[$name])) {
        throw new RuntimeException('Field not found', 404);
    }
    $def = $bean->field_defs[$name];
    $preview = [
        'module' => $module,
        'name' => $name,
        'custom' => (($def['source'] ?? '') === 'custom_fields') || str_ends_with($name, '_c'),
        'required' => !empty($def['required']),
        'audited' => !empty($def['audited']),
        'searchable' => suitecrm_mcp_field_is_searchable($module, $name),
    ];
    foreach (['required', 'audited', 'searchable'] as $flag) {
        if (array_key_exists($flag, $input)) {
            $preview[$flag] = !empty($input[$flag]);
        }
    }
    if (array_key_exists('label', $input)) {
        $preview['label'] = (string) $input['label'];
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    require_once 'modules/DynamicFields/DynamicField.php';
    $df = new DynamicField($module);
    $field = $df->getFieldWidget($module, $name);
    if (!empty($field)) {
        foreach (['label', 'required', 'audited', 'reportable', 'duplicate_merge', 'help', 'default', 'len'] as $key) {
            if (array_key_exists($key, $input)) {
                $map = ['label' => 'vname', 'default' => 'default_value', 'len' => 'len'];
                $prop = $map[$key] ?? $key;
                $field->$prop = $input[$key];
                if ($key === 'required') {
                    $field->required = !empty($input['required']) ? 1 : 0;
                }
            }
        }
        $df->setup($bean);
        $field->save($df);
    } else {
        global $beanList;
        $beanName = $beanList[$module] ?? $module;
        $sets = [];
        foreach (['required', 'audited', 'reportable'] as $flag) {
            if (array_key_exists($flag, $input)) {
                $sets[] = '$dictionary[' . var_export($beanName, true) . '][\'fields\'][' . var_export($name, true) . '][' . var_export($flag, true) . '] = ' . (!empty($input[$flag]) ? 'true' : 'false') . ';';
            }
        }
        if (array_key_exists('len', $input)) {
            $sets[] = '$dictionary[' . var_export($beanName, true) . '][\'fields\'][' . var_export($name, true) . '][\'len\'] = ' . (int) $input['len'] . ';';
        }
        if ($sets !== []) {
            $dir = 'custom/Extension/modules/' . $module . '/Ext/Vardefs';
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents($dir . '/mcp_field_' . $name . '.php', "<?php\n" . implode("\n", $sets) . "\n");
            require_once 'modules/Administration/QuickRepairAndRebuild.php';
            $repair = new RepairAndClear();
            $repair->rebuildExtensions();
        }
        if (array_key_exists('label', $input) && !empty($def['vname'])) {
            suitecrm_mcp_set_field_label(['module' => $module, 'label' => $def['vname'], 'value' => (string) $input['label']], false);
        }
    }
    if (array_key_exists('searchable', $input)) {
        suitecrm_mcp_set_field_searchable($module, $name, !empty($input['searchable']));
    }
    $preview['searchable'] = suitecrm_mcp_field_is_searchable($module, $name);
    return ['dryRun' => false, 'saved' => $preview];
}

function suitecrm_mcp_save_dependent_dropdown(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $parent = (string) ($input['parent'] ?? '');
    $child = (string) ($input['child'] ?? '');
    $map = $input['map'] ?? [];
    if (!preg_match('/^[A-Za-z0-9_]+$/', $module) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $parent) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $child) || !is_array($map)) {
        throw new InvalidArgumentException('module, parent, child, and map required');
    }
    $payload = ['parent' => $parent, 'child' => $child, 'map' => $map];
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => $payload];
    }
    $dir = 'custom/modules/' . $module;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    file_put_contents($dir . '/mcp_dependency_' . $child . '.json', json_encode($payload));
    $vardef = "custom/Extension/modules/{$module}/Ext/Vardefs/mcp_dep_{$child}.php";
    $vdir = dirname($vardef);
    if (!is_dir($vdir)) {
        mkdir($vdir, 0755, true);
    }
    $dep = [];
    foreach ($map as $parentValue => $options) {
        $dep[$parentValue] = array_values((array) $options);
    }
    $contents = "<?php\n\$dictionary['{$module}']['fields']['{$child}']['dependency'] = " . var_export('equal($' . $parent . ',"") == false', true) . ";\n";
    $contents .= "\$dictionary['{$module}']['fields']['{$child}']['mcp_parent'] = " . var_export($parent, true) . ";\n";
    file_put_contents($vardef, $contents);
    return ['dryRun' => false, 'saved' => $payload];
}

function suitecrm_mcp_save_relationship(array $input): array
{
    $lhs = (string) ($input['lhs_module'] ?? '');
    $rhs = (string) ($input['rhs_module'] ?? '');
    $type = (string) ($input['type'] ?? 'one-to-many');
    $name = (string) ($input['name'] ?? strtolower($lhs . '_' . $rhs));
    if (!preg_match('/^[A-Za-z0-9_]+$/', $lhs) || !preg_match('/^[A-Za-z0-9_]+$/', $rhs) || !preg_match('/^[a-z0-9_]+$/', $name)) {
        throw new InvalidArgumentException('Invalid relationship modules or name');
    }
    $left = BeanFactory::newBean($lhs);
    $right = BeanFactory::newBean($rhs);
    if (empty($left) || empty($right)) {
        throw new InvalidArgumentException('Unknown module');
    }
    $preview = compact('lhs', 'rhs', 'type', 'name');
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    if (!is_dir('custom/metadata')) {
        mkdir('custom/metadata', 0755, true);
    }
    $join = $name . '_c';
    $meta = [
        $name => [
            'lhs_module' => $lhs,
            'lhs_table' => $left->table_name,
            'lhs_key' => 'id',
            'rhs_module' => $rhs,
            'rhs_table' => $right->table_name,
            'rhs_key' => 'id',
            'relationship_type' => $type === 'many-to-many' ? 'many-to-many' : 'one-to-many',
            'join_table' => $type === 'many-to-many' ? $join : null,
            'join_key_lhs' => $type === 'many-to-many' ? strtolower($lhs) . '_id' : null,
            'join_key_rhs' => $type === 'many-to-many' ? strtolower($rhs) . '_id' : null,
            'true_relationship_type' => $type,
        ],
    ];
    if ($type !== 'many-to-many') {
        unset($meta[$name]['join_table'], $meta[$name]['join_key_lhs'], $meta[$name]['join_key_rhs']);
        $meta[$name]['rhs_key'] = strtolower($lhs) . '_id';
    }
    $file = 'custom/metadata/' . $name . 'MetaData.php';
    $contents = "<?php\n\$dictionary['{$name}'] = " . var_export([
        'true_relationship_type' => $type,
        'relationships' => $meta,
        'table' => $type === 'many-to-many' ? $join : '',
        'fields' => $type === 'many-to-many' ? [
            ['name' => 'id', 'type' => 'varchar', 'len' => 36],
            ['name' => 'date_modified', 'type' => 'datetime'],
            ['name' => 'deleted', 'type' => 'bool', 'len' => 1, 'default' => 0],
            ['name' => strtolower($lhs) . '_id', 'type' => 'varchar', 'len' => 36],
            ['name' => strtolower($rhs) . '_id', 'type' => 'varchar', 'len' => 36],
        ] : [],
        'indices' => $type === 'many-to-many' ? [['name' => $join . 'pk', 'type' => 'primary', 'fields' => ['id']]] : [],
    ], true) . ";\n";
    file_put_contents($file, $contents);
    foreach ([$lhs => $rhs, $rhs => $lhs] as $from => $to) {
        $ext = "custom/Extension/modules/{$from}/Ext/Vardefs/mcp_rel_{$name}.php";
        if (!is_dir(dirname($ext))) {
            mkdir(dirname($ext), 0755, true);
        }
        $link = strtolower($to);
        file_put_contents($ext, "<?php\n\$dictionary['{$from}']['fields']['{$link}'] = array('name'=>'{$link}','type'=>'link','relationship'=>'{$name}','source'=>'non-db','module'=>'{$to}');\n");
    }
    require_once 'modules/Administration/QuickRepairAndRebuild.php';
    $repair = new RepairAndClear();
    $repair->repairAndClearAll(['rebuildExtensions'], [$lhs, $rhs], true, false);
    return ['dryRun' => false, 'saved' => $preview, 'file' => $file];
}

function suitecrm_mcp_subpanel_file(string $module): array
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $module)) {
        throw new InvalidArgumentException('Invalid module');
    }
    $custom = 'custom/modules/' . $module . '/metadata/subpaneldefs.php';
    $ext = 'custom/modules/' . $module . '/Ext/Layoutdefs/layoutdefs.ext.php';
    $core = 'modules/' . $module . '/metadata/subpaneldefs.php';
    $path = file_exists($custom) ? $custom : (file_exists($ext) ? $ext : $core);
    return [$path, $custom];
}

function suitecrm_mcp_get_subpanel(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    [$path] = suitecrm_mcp_subpanel_file($module);
    if (!file_exists($path)) {
        return ['module' => $module, 'layout' => []];
    }
    $layout_defs = [];
    include $path;
    return ['module' => $module, 'path' => $path, 'layout' => $layout_defs[$module]['subpanel_setup'] ?? $layout_defs];
}

function suitecrm_mcp_save_subpanel(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $layout = $input['layout'] ?? null;
    if (!is_array($layout)) {
        throw new InvalidArgumentException('layout required');
    }
    [, $custom] = suitecrm_mcp_subpanel_file($module);
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => ['module' => $module, 'custom' => $custom]];
    }
    if (!is_dir(dirname($custom))) {
        mkdir(dirname($custom), 0755, true);
    }
    file_put_contents($custom, "<?php\n\$layout_defs['{$module}']['subpanel_setup'] = " . var_export($layout, true) . ";\n");
    return ['dryRun' => false, 'saved' => ['module' => $module]];
}

function suitecrm_mcp_save_detail_button(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $name = (string) ($input['name'] ?? '');
    $label = (string) ($input['label'] ?? $name);
    $js = (string) ($input['javascript'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $module) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name)) {
        throw new InvalidArgumentException('module and button name required');
    }
    $layout = suitecrm_mcp_get_layout(['module' => $module, 'view' => 'detail']);
    $viewdefs = $layout['viewdefs'] ?? [];
    if (empty($viewdefs[$module]['DetailView'])) {
        throw new InvalidArgumentException('Detail layout missing');
    }
    $buttons = $viewdefs[$module]['DetailView']['templateMeta']['form']['buttons'] ?? ['EDIT', 'DUPLICATE', 'DELETE'];
    $custom = [
        'customCode' => '<input type="button" class="button" name="' . htmlspecialchars($name, ENT_QUOTES) . '" value="' . htmlspecialchars($label, ENT_QUOTES) . '" onclick="' . htmlspecialchars($js !== '' ? $js : 'return false;', ENT_QUOTES) . '">',
    ];
    $preview = ['module' => $module, 'name' => $name, 'label' => $label];
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    $buttons[] = $custom;
    $viewdefs[$module]['DetailView']['templateMeta']['form']['buttons'] = $buttons;
    suitecrm_mcp_save_layout(['module' => $module, 'view' => 'detail', 'layout' => $viewdefs], false);
    return ['dryRun' => false, 'saved' => $preview];
}

function suitecrm_mcp_studio_impact(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $bean = BeanFactory::newBean($module);
    $customFields = [];
    foreach ($bean->field_defs ?? [] as $name => $def) {
        if (($def['source'] ?? '') === 'custom_fields' || str_ends_with($name, '_c')) {
            $customFields[] = $name;
        }
    }
    $files = [];
    $root = 'custom/modules/' . $module;
    if (is_dir($root)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
                $files[] = str_replace('\\', '/', $file->getPathname());
            }
        }
    }
    return ['module' => $module, 'custom_fields' => $customFields, 'custom_files' => array_slice($files, 0, 100), 'hooks' => suitecrm_mcp_list_logic_hooks(['module' => $module])];
}

function suitecrm_mcp_hook_files(?string $module = null): array
{
    $files = [];
    $patterns = $module
        ? ["custom/modules/{$module}/logic_hooks.php", "modules/{$module}/logic_hooks.php", "custom/Extension/modules/{$module}/Ext/LogicHooks/*.php"]
        : ['custom/modules/logic_hooks.php', 'custom/modules/*/logic_hooks.php', 'custom/Extension/modules/*/Ext/LogicHooks/*.php'];
    foreach ($patterns as $pattern) {
        foreach (glob($pattern) ?: [] as $file) {
            $files[] = $file;
        }
    }
    return array_values(array_unique($files));
}

function suitecrm_mcp_list_logic_hooks(array $input): array
{
    $module = isset($input['module']) ? (string) $input['module'] : null;
    $rows = [];
    foreach (suitecrm_mcp_hook_files($module) as $file) {
        $hook_array = [];
        $hook_version = 1;
        include $file;
        $rows[] = ['file' => $file, 'hooks' => $hook_array];
    }
    return ['count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_save_logic_hook(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $event = (string) ($input['event'] ?? 'before_save');
    $name = (string) ($input['name'] ?? '');
    $php = (string) ($input['php'] ?? '');
    $class = (string) ($input['class'] ?? 'SuitecrmMcpHook');
    $method = (string) ($input['method'] ?? 'run');
    $order = (int) ($input['order'] ?? 1);
    $allowed = ['before_save', 'after_save', 'before_delete', 'after_delete', 'after_relationship_add', 'after_relationship_delete', 'before_relationship_add', 'before_relationship_delete', 'after_retrieve', 'process_record'];
    if (!preg_match('/^[A-Za-z0-9_]+$/', $module) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name) || !in_array($event, $allowed, true)) {
        throw new InvalidArgumentException('Invalid hook module, name, or event');
    }
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $class) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $method)) {
        throw new InvalidArgumentException('Invalid class or method');
    }
    if ($php === '' || !str_starts_with(ltrim($php), '<?php')) {
        throw new InvalidArgumentException('php source must start with <?php');
    }
    try {
        token_get_all($php, TOKEN_PARSE);
    } catch (ParseError $e) {
        throw new InvalidArgumentException('PHP parse error: ' . $e->getMessage());
    }
    $dir = 'custom/modules/' . $module . '/suitecrm_mcp_hooks';
    $classFile = $dir . '/' . $name . '.php';
    $ext = 'custom/Extension/modules/' . $module . '/Ext/LogicHooks/suitecrm_mcp_' . $name . '.php';
    $preview = compact('module', 'event', 'name', 'class', 'method', 'order', 'classFile', 'ext');
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    if (!is_dir(dirname($ext))) {
        mkdir(dirname($ext), 0755, true);
    }
    file_put_contents($classFile, $php);
    file_put_contents($ext, "<?php\n\$hook_array['{$event}'][] = Array({$order}, " . var_export($name, true) . ", " . var_export($classFile, true) . ", " . var_export($class, true) . ", " . var_export($method, true) . ");\n");
    require_once 'modules/Administration/QuickRepairAndRebuild.php';
    $repair = new RepairAndClear();
    $repair->rebuildExtensions();
    return ['dryRun' => false, 'saved' => $preview];
}

function suitecrm_mcp_remove_logic_hook(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $name = (string) ($input['name'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $module) || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name)) {
        throw new InvalidArgumentException('Invalid hook module or name');
    }
    $ext = 'custom/Extension/modules/' . $module . '/Ext/LogicHooks/suitecrm_mcp_' . $name . '.php';
    $classFile = 'custom/modules/' . $module . '/suitecrm_mcp_hooks/' . $name . '.php';
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_delete' => [$ext, $classFile]];
    }
    foreach ([$ext, $classFile] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    require_once 'modules/Administration/QuickRepairAndRebuild.php';
    $repair = new RepairAndClear();
    $repair->rebuildExtensions();
    return ['dryRun' => false, 'removed' => $name];
}

function suitecrm_mcp_troubleshoot_logic_hook(array $input): array
{
    $listed = suitecrm_mcp_list_logic_hooks($input);
    $issues = [];
    foreach ($listed['rows'] as $row) {
        foreach ($row['hooks'] as $event => $hooks) {
            foreach ((array) $hooks as $hook) {
                $file = $hook[2] ?? '';
                $ok = $file !== '' && is_file($file);
                $parse = null;
                if ($ok) {
                    try {
                        token_get_all((string) file_get_contents($file), TOKEN_PARSE);
                    } catch (ParseError $e) {
                        $parse = $e->getMessage();
                    }
                }
                if (!$ok || $parse) {
                    $issues[] = ['event' => $event, 'file' => $file, 'exists' => $ok, 'parse' => $parse];
                }
            }
        }
    }
    $logs = suitecrm_mcp_read_logs(['lines' => 40, 'contains' => 'hook']);
    return ['hooks' => $listed, 'issues' => $issues, 'log_hits' => $logs['lines']];
}

function suitecrm_mcp_get_workflow(array $input): array
{
    $wf = BeanFactory::getBean('AOW_WorkFlow', (string) ($input['id'] ?? ''));
    if (empty($wf) || empty($wf->id)) {
        throw new RuntimeException('Workflow not found', 404);
    }
    $conditions = [];
    $actions = [];
    $cbean = BeanFactory::newBean('AOW_Conditions');
    foreach ($cbean->get_full_list('condition_order', 'aow_conditions.aow_workflow_id = ' . $cbean->db->quoted($wf->id) . ' AND aow_conditions.deleted = 0') ?: [] as $row) {
        $conditions[] = suitecrm_mcp_row($row, ['field', 'operator', 'value_type', 'value', 'condition_order', 'module_path']);
    }
    $abean = BeanFactory::newBean('AOW_Actions');
    foreach ($abean->get_full_list('action_order', 'aow_actions.aow_workflow_id = ' . $abean->db->quoted($wf->id) . ' AND aow_actions.deleted = 0') ?: [] as $row) {
        $actions[] = ['id' => $row->id, 'action' => $row->action, 'action_order' => $row->action_order, 'parameters' => $row->parameters];
    }
    return ['workflow' => suitecrm_mcp_row($wf, ['name', 'status', 'flow_module', 'flow_run_on', 'description']), 'conditions' => $conditions, 'actions' => $actions];
}

function suitecrm_mcp_save_workflow_full(array $input): array
{
    $saved = suitecrm_mcp_save_workflow($input, !empty($input['dryRun']));
    if (!empty($input['dryRun'])) {
        $saved['conditions'] = $input['conditions'] ?? [];
        $saved['actions'] = $input['actions'] ?? [];
        return $saved;
    }
    $id = $saved['saved']['id'];
    foreach ((array) ($input['conditions'] ?? []) as $i => $cond) {
        $row = BeanFactory::newBean('AOW_Conditions');
        $row->aow_workflow_id = $id;
        $row->field = $cond['field'] ?? '';
        $row->operator = $cond['operator'] ?? 'Equal_To';
        $row->value_type = $cond['value_type'] ?? 'Value';
        $row->value = $cond['value'] ?? '';
        $row->condition_order = $cond['condition_order'] ?? $i;
        $row->module_path = $cond['module_path'] ?? base64_encode(serialize([$input['flow_module'] ?? 'Accounts']));
        $row->save();
    }
    foreach ((array) ($input['actions'] ?? []) as $i => $act) {
        $row = BeanFactory::newBean('AOW_Actions');
        $row->aow_workflow_id = $id;
        $row->action = $act['action'] ?? 'CreateRecord';
        $row->action_order = $act['action_order'] ?? $i;
        $row->parameters = is_string($act['parameters'] ?? null) ? $act['parameters'] : base64_encode(serialize($act['parameters'] ?? []));
        $row->save();
    }
    return suitecrm_mcp_get_workflow(['id' => $id]);
}

function suitecrm_mcp_create_scheduler(array $input): array
{
    $bean = BeanFactory::newBean('Schedulers');
    foreach (['name', 'job', 'status', 'job_interval', 'catch_up'] as $field) {
        if (array_key_exists($field, $input)) {
            $bean->$field = $input[$field];
        }
    }
    $bean->status = $bean->status ?: 'Active';
    $bean->job_interval = $bean->job_interval ?: '*::*::*::*::*';
    $preview = ['name' => $bean->name, 'job' => $bean->job, 'status' => $bean->status, 'job_interval' => $bean->job_interval];
    if (empty($bean->name) || empty($bean->job)) {
        throw new InvalidArgumentException('name and job required');
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    $bean->save();
    $preview['id'] = $bean->id;
    return ['dryRun' => false, 'saved' => $preview];
}

function suitecrm_mcp_list_scheduler_jobs(array $input): array
{
    $db = DBManagerFactory::getInstance();
    $limit = min(50, max(1, (int) ($input['limit'] ?? 20)));
    $res = $db->limitQuery('SELECT id, name, scheduler_id, status, resolution, message, date_entered, execute_time FROM job_queue WHERE deleted = 0 ORDER BY date_entered DESC', 0, $limit);
    $rows = [];
    while ($row = $db->fetchByAssoc($res)) {
        $rows[] = $row;
    }
    return ['count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_save_role(array $input): array
{
    $role = !empty($input['id']) ? BeanFactory::getBean('ACLRoles', $input['id']) : BeanFactory::newBean('ACLRoles');
    $role->name = (string) ($input['name'] ?? $role->name);
    $role->description = (string) ($input['description'] ?? $role->description);
    if ($role->name === '') {
        throw new InvalidArgumentException('name required');
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => ['name' => $role->name, 'description' => $role->description]];
    }
    $role->save();
    return ['dryRun' => false, 'saved' => ['id' => $role->id, 'name' => $role->name]];
}

function suitecrm_mcp_get_role_permissions(array $input): array
{
    $id = (string) ($input['id'] ?? '');
    $found = BeanFactory::getBean('ACLRoles', $id);
    if (empty($found) || empty($found->id)) {
        throw new RuntimeException('Role not found', 404);
    }
    $role = BeanFactory::newBean('ACLRoles');
    $actions = $role->getRoleActions($id);
    $compact = [];
    foreach ($actions as $module => $types) {
        foreach ($types['module'] ?? [] as $name => $row) {
            $compact[$module][$name] = $row['aclaccess'] ?? null;
        }
    }
    return ['role_id' => $id, 'permissions' => $compact];
}

function suitecrm_mcp_save_role_permissions(array $input): array
{
    $id = (string) ($input['id'] ?? '');
    $perms = $input['permissions'] ?? [];
    if ($id === '' || !is_array($perms)) {
        throw new InvalidArgumentException('id and permissions required');
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => ['id' => $id, 'permissions' => $perms]];
    }
    $role = BeanFactory::newBean('ACLRoles');
    $db = DBManagerFactory::getInstance();
    foreach ($perms as $module => $actions) {
        foreach ((array) $actions as $name => $access) {
            $res = $db->query("SELECT id FROM acl_actions WHERE deleted = 0 AND category = " . $db->quoted((string) $module) . " AND name = " . $db->quoted((string) $name) . " AND acltype = 'module'");
            $row = $db->fetchByAssoc($res);
            if (!empty($row['id'])) {
                $role->setAction($id, $row['id'], (int) $access);
            }
        }
    }
    return ['dryRun' => false, 'saved' => ['id' => $id]];
}

function suitecrm_mcp_list_user_status(array $input): array
{
    $db = DBManagerFactory::getInstance();
    $res = $db->query('SELECT id, user_name, status, is_admin FROM users WHERE deleted = 0 ORDER BY user_name');
    $last = [];
    if ($db->tableExists('tracker')) {
        $tres = $db->query("SELECT user_id, MAX(date_modified) AS last_seen FROM tracker GROUP BY user_id");
        while ($trow = $db->fetchByAssoc($tres)) {
            $last[$trow['user_id']] = $trow['last_seen'];
        }
    }
    $rows = [];
    while ($row = $db->fetchByAssoc($res)) {
        $row['last_seen'] = $last[$row['id']] ?? null;
        $rows[] = $row;
        if (count($rows) >= 200) {
            break;
        }
    }
    return ['count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_get_password_settings(): array
{
    $c = suitecrm_mcp_configurator();
    $p = $c->config['passwordsetting'] ?? [];
    unset($p['generatepasswordtmpl'], $p['lostpasswordtmpl'], $p['factoremailtmpl']);
    return ['passwordsetting' => $p];
}

function suitecrm_mcp_set_password_settings(array $input): array
{
    $allowed = ['minpwdlength', 'maxpwdlength', 'oneupper', 'onelower', 'onenumber', 'onespecial', 'lockoutexpiration', 'lockoutexpirationtime', 'lockoutexpirationlogin', 'SystemGeneratedPasswordON', 'forgotpasswordON', 'systexpiration', 'systexpirationtime'];
    $changes = [];
    foreach ($allowed as $key) {
        if (array_key_exists($key, $input)) {
            $changes[$key] = $input[$key];
        }
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => $changes];
    }
    $c = suitecrm_mcp_configurator();
    foreach ($changes as $key => $value) {
        $c->config['passwordsetting'][$key] = $value;
    }
    $c->saveConfig();
    return ['dryRun' => false, 'saved' => suitecrm_mcp_get_password_settings()];
}

function suitecrm_mcp_save_security_group(array $input): array
{
    $bean = !empty($input['id']) ? BeanFactory::getBean('SecurityGroups', $input['id']) : BeanFactory::newBean('SecurityGroups');
    $bean->name = (string) ($input['name'] ?? $bean->name);
    $bean->description = (string) ($input['description'] ?? $bean->description);
    if ($bean->name === '') {
        throw new InvalidArgumentException('name required');
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => ['name' => $bean->name]];
    }
    $bean->save();
    return ['dryRun' => false, 'saved' => ['id' => $bean->id, 'name' => $bean->name]];
}

function suitecrm_mcp_add_user_to_security_group(array $input): array
{
    $group = BeanFactory::getBean('SecurityGroups', (string) ($input['group_id'] ?? ''));
    $user = BeanFactory::getBean('Users', (string) ($input['user_id'] ?? ''));
    if (empty($group->id) || empty($user->id)) {
        throw new RuntimeException('Group or user not found', 404);
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_link' => ['group_id' => $group->id, 'user_id' => $user->id]];
    }
    if ($group->load_relationship('users')) {
        $group->users->add($user->id);
    }
    return ['group_id' => $group->id, 'user_id' => $user->id];
}

function suitecrm_mcp_visibility_audit(array $input): array
{
    $record = suitecrm_mcp_view_bean((string) ($input['module'] ?? ''), (string) ($input['id'] ?? ''));
    $groups = [];
    if ($record->load_relationship('SecurityGroups')) {
        foreach ($record->SecurityGroups->getBeans() ?: [] as $group) {
            $groups[] = ['id' => $group->id, 'name' => $group->name];
        }
    }
    return [
        'record' => ['id' => $record->id, 'name' => $record->name, 'assigned_user_id' => $record->assigned_user_id],
        'current_user_can_view' => $record->ACLAccess('view'),
        'current_user_can_edit' => $record->ACLAccess('edit'),
        'security_groups' => $groups,
    ];
}

function suitecrm_mcp_get_system_settings(): array
{
    $c = suitecrm_mcp_configurator();
    $keys = ['site_url', 'default_theme', 'default_language', 'list_max_entries_per_page', 'save_query', 'installer_locked', 'stack_trace_errors'];
    $out = [];
    foreach ($keys as $key) {
        $out[$key] = $c->config[$key] ?? null;
    }
    return $out;
}

function suitecrm_mcp_set_system_settings(array $input): array
{
    $allowed = ['default_theme', 'default_language', 'list_max_entries_per_page', 'save_query'];
    $changes = [];
    foreach ($allowed as $key) {
        if (array_key_exists($key, $input)) {
            $changes[$key] = $input[$key];
        }
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => $changes];
    }
    suitecrm_mcp_apply_config($changes);
    return ['dryRun' => false, 'saved' => suitecrm_mcp_get_system_settings()];
}

function suitecrm_mcp_get_calendar_sync(array $input): array
{
    $userId = (string) ($input['user_id'] ?? $GLOBALS['current_user']->id);
    $user = BeanFactory::getBean('Users', $userId);
    $prefs = [];
    if (!empty($user->id)) {
        $user->loadPreferences();
        $prefs = [
            'calendar_sync' => $user->getPreference('calendar_sync') ?? $user->getPreference('sync'),
        ];
    }
    return ['user_id' => $userId, 'preferences' => $prefs, 'note' => 'SuiteCRM 7 stores calendar sync in user preferences when a connector is installed.'];
}

function suitecrm_mcp_set_calendar_sync(array $input): array
{
    $userId = (string) ($input['user_id'] ?? $GLOBALS['current_user']->id);
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => $input];
    }
    $user = BeanFactory::getBean('Users', $userId);
    if (empty($user->id)) {
        throw new RuntimeException('User not found', 404);
    }
    foreach (['calendar_sync', 'sync'] as $key) {
        if (array_key_exists($key, $input)) {
            $user->setPreference($key, $input[$key]);
        }
    }
    $user->savePreferencesToDB();
    return ['dryRun' => false, 'saved' => suitecrm_mcp_get_calendar_sync(['user_id' => $userId])];
}

function suitecrm_mcp_list_connectors(): array
{
    $dir = 'custom/modules/Connectors/metadata';
    $files = is_dir($dir) ? array_values(array_map('basename', glob($dir . '/*') ?: [])) : [];
    $core = is_dir('modules/Connectors/connectors/sources') ? array_values(array_map('basename', glob('modules/Connectors/connectors/sources/*') ?: [])) : [];
    return ['custom' => $files, 'sources' => $core];
}

function suitecrm_mcp_list_oauth_clients(): array
{
    $db = DBManagerFactory::getInstance();
    if (!$db->tableExists('oauth2clients')) {
        return ['count' => 0, 'rows' => []];
    }
    $res = $db->query("SELECT id, name, is_confidential, allowed_grant_type FROM oauth2clients WHERE deleted = 0");
    $rows = [];
    while ($row = $db->fetchByAssoc($res)) {
        $rows[] = $row;
    }
    return ['count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_scheduler_health(): array
{
    $schedulers = suitecrm_mcp_list_bean('Schedulers', ['name', 'status', 'job', 'job_interval', 'last_run']);
    $jobs = suitecrm_mcp_list_scheduler_jobs(['limit' => 10]);
    $failed = array_values(array_filter($jobs['rows'], fn($row) => ($row['resolution'] ?? '') === 'failure' || ($row['status'] ?? '') === 'failed'));
    return ['schedulers' => $schedulers, 'recent_jobs' => $jobs, 'failed_recent' => $failed];
}

function suitecrm_mcp_read_logs(array $input): array
{
    global $sugar_config;
    $file = $sugar_config['log_file'] ?? 'suitecrm.log';
    $dir = $sugar_config['log_dir'] ?? '.';
    $path = rtrim(str_replace('\\', '/', $dir), '/');
    $full = ($path === '.' || $path === '') ? $file : $path . '/' . $file;
    if (!is_file($full) && is_file($file)) {
        $full = $file;
    }
    if (!is_file($full)) {
        return ['file' => $file, 'lines' => [], 'missing' => true];
    }
    $lines = @file($full, FILE_IGNORE_NEW_LINES) ?: [];
    $n = min(200, max(1, (int) ($input['lines'] ?? 50)));
    $slice = array_slice($lines, -$n);
    $contains = (string) ($input['contains'] ?? '');
    $out = [];
    foreach ($slice as $line) {
        $safe = preg_replace('/(password|smtp|token|secret)[^\\s]*/i', '$1=***', $line);
        if ($contains !== '' && stripos($safe, $contains) === false) {
            continue;
        }
        $out[] = $safe;
    }
    return ['file' => basename($full), 'count' => count($out), 'lines' => $out];
}

function suitecrm_mcp_list_extensions(): array
{
    $db = DBManagerFactory::getInstance();
    $rows = [];
    if ($db->tableExists('upgrade_history')) {
        $res = $db->query("SELECT id, filename, type, version, status, date_entered FROM upgrade_history WHERE deleted = 0 ORDER BY date_entered DESC");
        while ($row = $db->fetchByAssoc($res)) {
            $rows[] = $row;
        }
    }
    if (is_dir('custom/suitecrm_mcp')) {
        $rows[] = ['id' => 'suitecrm-mcp', 'filename' => 'custom/suitecrm_mcp', 'type' => 'custom', 'status' => 'installed'];
    }
    foreach (glob('custom/modules/*', GLOB_ONLYDIR) ?: [] as $dir) {
        $rows[] = ['id' => basename($dir), 'filename' => $dir, 'type' => 'custom-module', 'status' => 'installed'];
    }
    return ['count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_field_dependencies(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $bean = BeanFactory::newBean($module);
    $deps = [];
    foreach ($bean->field_defs ?? [] as $name => $def) {
        if (!empty($def['dependency']) || !empty($def['mcp_parent'])) {
            $deps[] = ['field' => $name, 'dependency' => $def['dependency'] ?? '', 'parent' => $def['mcp_parent'] ?? ''];
        }
    }
    return ['module' => $module, 'dependencies' => $deps];
}

function suitecrm_mcp_custom_code_registry(): array
{
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('custom', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
            continue;
        }
        $files[] = str_replace('\\', '/', $file->getPathname());
        if (count($files) >= 300) {
            break;
        }
    }
    return ['hooks' => suitecrm_mcp_list_logic_hooks([]), 'custom_php' => $files];
}

function suitecrm_mcp_package_logic_hook(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $name = (string) ($input['name'] ?? '');
    $files = [
        'custom/modules/' . $module . '/suitecrm_mcp_hooks/' . $name . '.php',
        'custom/Extension/modules/' . $module . '/Ext/LogicHooks/suitecrm_mcp_' . $name . '.php',
    ];
    $present = [];
    foreach ($files as $file) {
        $present[$file] = is_file($file);
    }
    return ['module' => $module, 'name' => $name, 'files' => $present, 'install' => 'Copy these files and run Rebuild Extensions. Repair is available through crm_repair_rebuild.'];
}

function suitecrm_mcp_config_snapshot(array $input): array
{
    $modules = $input['modules'] ?? ['Accounts', 'Contacts', 'Leads', 'Opportunities', 'Cases'];
    $snap = ['version' => $GLOBALS['suitecrm_version'] ?? $GLOBALS['sugar_version'] ?? null, 'modules' => []];
    foreach ((array) $modules as $module) {
        $bean = BeanFactory::newBean((string) $module);
        $fields = [];
        foreach ($bean->field_defs ?? [] as $name => $def) {
            $fields[$name] = ['type' => $def['type'] ?? '', 'required' => !empty($def['required']), 'audited' => !empty($def['audited'])];
        }
        $snap['modules'][$module] = ['fields' => $fields, 'hooks' => suitecrm_mcp_list_logic_hooks(['module' => $module])];
    }
    $snap['workflows'] = suitecrm_mcp_list_bean('AOW_WorkFlow', ['name', 'status', 'flow_module']);
    $snap['schedulers'] = suitecrm_mcp_list_bean('Schedulers', ['name', 'status', 'job']);
    return $snap;
}

function suitecrm_mcp_repair_rebuild(array $input): array
{
    $actions = $input['actions'] ?? ['rebuildExtensions', 'clearJsFiles', 'clearVardefs', 'clearTpls'];
    $modules = $input['modules'] ?? ['Accounts'];
    $allowed = ['rebuildExtensions', 'clearJsFiles', 'clearVardefs', 'clearTpls', 'clearJsLangFiles', 'clearLanguageCache', 'rebuildAuditTables', 'repairDatabase'];
    $actions = array_values(array_intersect((array) $actions, $allowed));
    if (!empty($input['dryRun']) || empty($input['execute'])) {
        return ['dryRun' => true, 'would_run' => ['actions' => $actions, 'modules' => $modules], 'note' => 'Pass execute=true and dryRun=false to run repair.'];
    }
    require_once 'modules/Administration/QuickRepairAndRebuild.php';
    $repair = new RepairAndClear();
    $repair->show_output = false;
    $repair->repairAndClearAll($actions, (array) $modules, true, false);
    return ['dryRun' => false, 'ran' => ['actions' => $actions, 'modules' => $modules]];
}

function suitecrm_mcp_dir_size(string $dir): array
{
    $bytes = 0;
    $files = 0;
    if (!is_dir($dir)) {
        return ['bytes' => 0, 'files' => 0];
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->isFile()) {
            $bytes += $file->getSize();
            $files++;
        }
        if ($files >= 20000) {
            break;
        }
    }
    return ['bytes' => $bytes, 'files' => $files];
}

function suitecrm_mcp_storage_usage(): array
{
    return [
        'upload' => suitecrm_mcp_dir_size('upload'),
        'cache' => suitecrm_mcp_dir_size('cache'),
        'custom' => suitecrm_mcp_dir_size('custom'),
    ];
}

function suitecrm_mcp_app_config(): array
{
    global $sugar_config, $suitecrm_version;
    if (empty($suitecrm_version) && is_file('suitecrm_version.php')) {
        require 'suitecrm_version.php';
    }
    return [
        'suitecrm_version' => $suitecrm_version ?? null,
        'php' => PHP_VERSION,
        'db_type' => $sugar_config['dbconfig']['db_type'] ?? null,
        'db_name' => $sugar_config['dbconfig']['db_name'] ?? null,
        'site_url' => $sugar_config['site_url'] ?? null,
        'log_level' => $sugar_config['logger']['level'] ?? null,
        'writable' => [
            'custom' => is_writable('custom'),
            'cache' => is_writable('cache'),
            'upload' => is_writable('upload'),
        ],
    ];
}

/**
 * Read-only instance health. No passwords, SMTP secrets, or config.php dump.
 */
function suitecrm_mcp_instance_health(): array
{
    suitecrm_mcp_require_user();
    global $sugar_config, $suitecrm_version, $sugar_version;
    if (empty($suitecrm_version) && is_file('suitecrm_version.php')) {
        require 'suitecrm_version.php';
    }

    $fail = [];
    $warning = [];
    $writable = [
        'custom' => is_writable('custom'),
        'cache' => is_writable('cache'),
        'upload' => is_writable('upload'),
    ];
    foreach ($writable as $dir => $ok) {
        if (!$ok) {
            $fail[] = $dir . ' is not writable';
        }
    }

    $dbOk = false;
    $dbError = null;
    try {
        $db = DBManagerFactory::getInstance();
        $dbOk = (bool) $db->query('SELECT 1');
    } catch (Throwable $e) {
        $dbError = 'Database ping failed';
    }
    if (!$dbOk) {
        $fail[] = $dbError ?? 'Database ping failed';
    }

    $free = @disk_free_space('.');
    $total = @disk_total_space('.');
    if ($free === false) {
        $warning[] = 'Free disk space could not be read';
        $free = null;
        $total = $total === false ? null : $total;
    } elseif ($free < 100 * 1024 * 1024) {
        $fail[] = 'Free disk space is under 100 MB';
    } elseif ($free < 1024 * 1024 * 1024) {
        $warning[] = 'Free disk space is under 1 GB';
    }

    if (version_compare(PHP_VERSION, '8.1.0', '<')) {
        $fail[] = 'PHP is older than 8.1';
    } elseif (version_compare(PHP_VERSION, '8.2.0', '<')) {
        $warning[] = 'PHP is older than 8.2';
    }

    $scheduler = ['last_run' => null, 'failed_recent' => 0];
    try {
        $db = DBManagerFactory::getInstance();
        if ($db->tableExists('schedulers')) {
            $row = $db->fetchByAssoc($db->query("SELECT MAX(last_run) AS last_run FROM schedulers WHERE deleted = 0"));
            $scheduler['last_run'] = $row['last_run'] ?? null;
            if (empty($scheduler['last_run'])) {
                $warning[] = 'Scheduler last_run is empty';
            } elseif (strtotime((string) $scheduler['last_run']) < time() - 86400) {
                $warning[] = 'Scheduler last_run is older than 24 hours';
            }
        }
        if ($db->tableExists('job_queue')) {
            $cutoff = $db->quoted(date('Y-m-d H:i:s', time() - 86400));
            $failed = $db->fetchByAssoc($db->query("SELECT COUNT(*) AS total FROM job_queue WHERE deleted = 0 AND (resolution = 'failure' OR status = 'failed') AND date_entered >= {$cutoff}"));
            $scheduler['failed_recent'] = (int) ($failed['total'] ?? 0);
            if ($scheduler['failed_recent'] > 0) {
                $warning[] = 'Scheduler jobs failed in the last 24 hours';
            }
        }
    } catch (Throwable $e) {
        $warning[] = 'Scheduler status could not be read';
    }

    $status = $fail !== [] ? 'fail' : ($warning !== [] ? 'warning' : 'ok');
    return [
        'status' => $status,
        'fail' => $fail,
        'warning' => $warning,
        'suitecrm_version' => $suitecrm_version ?? $sugar_version ?? null,
        'series' => !empty($suitecrm_version) && str_starts_with((string) $suitecrm_version, '8') ? 8 : 7,
        'php' => [
            'version' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
        ],
        'server' => [
            'os' => PHP_OS_FAMILY,
            'hostname' => gethostname() ?: null,
        ],
        'database' => [
            'ok' => $dbOk,
            'type' => $sugar_config['dbconfig']['db_type'] ?? null,
            'name' => $sugar_config['dbconfig']['db_name'] ?? null,
        ],
        'package' => suitecrm_mcp_health(),
        'writable' => $writable,
        'disk' => [
            'free_bytes' => $free,
            'total_bytes' => $total === false ? null : $total,
        ],
        'scheduler' => $scheduler,
        'site_url' => $sugar_config['site_url'] ?? null,
    ];
}

function suitecrm_mcp_upgrade_assessment(): array
{
    $cfg = suitecrm_mcp_app_config();
    $issues = [];
    if (version_compare(PHP_VERSION, '8.1.0', '<')) {
        $issues[] = 'PHP is older than 8.1';
    }
    foreach ($cfg['writable'] as $dir => $ok) {
        if (!$ok) {
            $issues[] = $dir . ' is not writable';
        }
    }
    return ['current' => $cfg, 'issues' => $issues, 'extensions' => suitecrm_mcp_list_extensions(), 'custom_php_count' => count(suitecrm_mcp_custom_code_registry()['custom_php'])];
}

function suitecrm_mcp_incident_summary(): array
{
    return [
        'health' => suitecrm_mcp_scheduler_health(),
        'logs' => suitecrm_mcp_read_logs(['lines' => 30]),
        'storage' => suitecrm_mcp_storage_usage(),
        'app' => suitecrm_mcp_app_config(),
    ];
}

function suitecrm_mcp_backup_dir(): string
{
    $dir = 'custom/suitecrm_mcp/backups';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    return $dir;
}

function suitecrm_mcp_list_backups(): array
{
    $rows = [];
    foreach (glob(suitecrm_mcp_backup_dir() . '/*') ?: [] as $file) {
        $rows[] = ['file' => basename($file), 'bytes' => filesize($file), 'mtime' => date('c', filemtime($file))];
    }
    return ['count' => count($rows), 'rows' => $rows];
}

function suitecrm_mcp_create_backup(array $input): array
{
    $name = 'custom-' . date('Ymd-His') . '.zip';
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_create' => $name];
    }
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZipArchive is not available');
    }
    $zip = new ZipArchive();
    $path = suitecrm_mcp_backup_dir() . '/' . $name;
    if ($zip->open($path, ZipArchive::CREATE) !== true) {
        throw new RuntimeException('Could not create backup zip');
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('custom', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        $full = str_replace('\\', '/', $file->getPathname());
        if ($file->isFile() && !str_contains($full, 'suitecrm_mcp/backups')) {
            $zip->addFile($file->getPathname(), $full);
        }
    }
    $zip->close();
    return ['dryRun' => false, 'created' => ['file' => $name, 'bytes' => filesize($path)]];
}

function suitecrm_mcp_deployment_plan(): array
{
    return [
        'custom' => suitecrm_mcp_custom_code_registry(),
        'snapshot' => suitecrm_mcp_config_snapshot([]),
        'backups' => suitecrm_mcp_list_backups(),
        'steps' => ['Take crm_create_backup', 'Review crm_config_snapshot', 'Deploy files', 'Run crm_repair_rebuild with execute', 'Check crm_read_logs'],
    ];
}

function suitecrm_mcp_list_dashlets(): array
{
    $user = $GLOBALS['current_user'];
    $user->loadPreferences();
    $home = $user->getPreference('dashlets', 'Home') ?: [];
    $pages = $user->getPreference('pages', 'Home') ?: [];
    $available = [];
    if (file_exists('custom/modules/Home/dashlets.php')) {
        include 'custom/modules/Home/dashlets.php';
        $available = $defaultDashlets ?? [];
    } elseif (file_exists('modules/Home/dashlets.php')) {
        include 'modules/Home/dashlets.php';
        $available = $defaultDashlets ?? [];
    }
    return ['current' => $home, 'pages' => $pages, 'available' => $available];
}

function suitecrm_mcp_save_dashboard(array $input): array
{
    $dashlets = $input['dashlets'] ?? null;
    if (!is_array($dashlets)) {
        throw new InvalidArgumentException('dashlets object required');
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => $dashlets];
    }
    $user = $GLOBALS['current_user'];
    $user->setPreference('dashlets', $dashlets, 0, 'Home');
    $user->savePreferencesToDB();
    return ['dryRun' => false, 'saved' => suitecrm_mcp_list_dashlets()];
}

function suitecrm_mcp_add_dashlet(array $input): array
{
    $current = suitecrm_mcp_list_dashlets();
    $id = (string) ($input['id'] ?? create_guid());
    $dashlets = is_array($current['current']) ? $current['current'] : [];
    $dashlets[$id] = [
        'className' => (string) ($input['className'] ?? 'MyAccountsDashlet'),
        'module' => (string) ($input['module'] ?? 'Accounts'),
        'forceColumn' => $input['column'] ?? 0,
    ];
    return suitecrm_mcp_save_dashboard(['dashlets' => $dashlets, 'dryRun' => $input['dryRun'] ?? false]);
}

function suitecrm_mcp_schedule_report(array $input): array
{
    $bean = BeanFactory::newBean('AOR_Scheduled_Reports');
    $bean->name = (string) ($input['name'] ?? 'Scheduled report');
    $bean->aor_report_id = (string) ($input['report_id'] ?? '');
    $bean->schedule = (string) ($input['schedule'] ?? '0 8 * * *');
    $bean->status = (string) ($input['status'] ?? 'active');
    $bean->email_recipients = is_string($input['email_recipients'] ?? null) ? $input['email_recipients'] : json_encode($input['email_recipients'] ?? []);
    if ($bean->aor_report_id === '') {
        throw new InvalidArgumentException('report_id required');
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => ['name' => $bean->name, 'report_id' => $bean->aor_report_id, 'schedule' => $bean->schedule]];
    }
    $bean->save();
    return ['dryRun' => false, 'saved' => ['id' => $bean->id, 'name' => $bean->name]];
}
