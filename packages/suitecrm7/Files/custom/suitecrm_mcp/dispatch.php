<?php
/**
 * Action router for POST /custom/suitecrm-mcp/run.
 * Action names are lowercase identifiers. Admin actions are listed here
 * and then require an admin user inside suitecrm_mcp_admin().
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/suitecrm_mcp/bootstrap.php';
require_once 'custom/suitecrm_mcp/query.php';
require_once 'custom/suitecrm_mcp/jobs.php';
require_once 'custom/suitecrm_mcp/admin.php';
require_once 'custom/suitecrm_mcp/pdf.php';
require_once 'custom/suitecrm_mcp/mail.php';
require_once 'custom/suitecrm_mcp/files.php';
require_once 'custom/suitecrm_mcp/ops.php';
require_once 'custom/suitecrm_mcp/more.php';

/**
 * Dispatch one package action. Unknown names throw. Admin names go to suitecrm_mcp_admin().
 */
function suitecrm_mcp_dispatch(array $payload): array
{
    $action = (string) ($payload['action'] ?? '');
    if ($action === '' || !preg_match('/^[a-z_]+$/', $action)) {
        throw new InvalidArgumentException('action required');
    }

    // These names require an admin API user inside suitecrm_mcp_admin().
    $adminActions = [
        'save_email_template', 'save_pdf_template',
        'get_smtp', 'set_smtp', 'list_inbound_mailboxes', 'save_inbound_mailbox',
        'list_outbound_accounts', 'save_outbound_account', 'list_dropdowns', 'save_dropdown',
        'set_field_label', 'add_field', 'get_layout', 'save_layout', 'rename_module',
        'configure_tabs', 'list_workflows', 'save_workflow', 'list_schedulers', 'save_scheduler',
        'list_currencies', 'save_currency', 'get_locale', 'set_locale',
        'get_business_hours', 'set_business_hours',
        'save_user', 'list_roles', 'assign_role',
    ];

    $createActions = ['import', 'generate_pdf', 'email_pdf', 'save_report'];
    $updateActions = [
        'convert_lead', 'quote_to_invoice', 'set_note_attachment', 'save_line_items', 'set_document',
        'mass_update', 'merge_records', 'quote_to_contract', 'convert_target', 'add_to_target_list',
        'add_campaign_list', 'add_invitee', 'reschedule', 'mark_alert_read', 'set_favorite',
        'add_to_security_group', 'save_saved_search', 'save_survey', 'save_survey_question',
        'archive_records', 'create_recurring_tasks', 'restore_links', 'share_document',
        'add_report_to_target_list', 'propose_cleanup',
    ];
    $sendActions = ['send_email', 'email_pdf', 'send_invites', 'queue_campaign'];
    if (in_array($action, $createActions, true)) {
        suitecrm_mcp_require_flag('allowCreate');
    }
    if (in_array($action, $updateActions, true)) {
        suitecrm_mcp_require_flag('allowUpdate');
    }
    if (in_array($action, $sendActions, true)) {
        suitecrm_mcp_require_flag('allowSend');
    }
    if (in_array($action, $adminActions, true)) {
        suitecrm_mcp_require_flag('allowAdmin');
    }

    return match ($action) {
        'query' => suitecrm_mcp_query($payload),
        'convert_lead' => suitecrm_mcp_convert_lead($payload),
        'quote_to_invoice' => suitecrm_mcp_quote_to_invoice($payload),
        'list_reports' => suitecrm_mcp_list_reports(),
        'run_report' => suitecrm_mcp_run_report($payload),
        'preview_template' => suitecrm_mcp_preview_template($payload),
        'send_email' => suitecrm_mcp_send_email($payload),
        'generate_pdf' => suitecrm_mcp_generate_pdf($payload),
        'email_pdf' => suitecrm_mcp_email_pdf($payload),
        'get_note_attachment' => suitecrm_mcp_get_note_attachment($payload),
        'set_note_attachment' => suitecrm_mcp_set_note_attachment($payload),
        'list_modules' => suitecrm_mcp_list_modules(),
        'get_fields' => suitecrm_mcp_get_fields($payload),
        'get_record' => suitecrm_mcp_get_record($payload),
        'get_dropdowns' => suitecrm_mcp_get_dropdowns($payload),
        'list_users' => suitecrm_mcp_list_users($payload),
        'list_relationships' => suitecrm_mcp_list_relationships($payload),
        'global_search' => suitecrm_mcp_global_search($payload),
        'list_line_items' => suitecrm_mcp_list_line_items($payload),
        'save_line_items' => suitecrm_mcp_save_line_items($payload),
        'get_document' => suitecrm_mcp_get_document($payload),
        'set_document' => suitecrm_mcp_set_document($payload),
        'mass_update' => suitecrm_mcp_mass_update($payload),
        'merge_records' => suitecrm_mcp_merge_records($payload),
        'export' => suitecrm_mcp_export($payload),
        'import' => suitecrm_mcp_import($payload),
        'quote_to_contract' => suitecrm_mcp_quote_to_contract($payload),
        'convert_target' => suitecrm_mcp_convert_target($payload),
        'add_to_target_list' => suitecrm_mcp_add_to_target_list($payload),
        'add_campaign_list' => suitecrm_mcp_add_campaign_list($payload),
        'list_campaign_log' => suitecrm_mcp_list_campaign_log($payload),
        'list_invitees' => suitecrm_mcp_list_invitees($payload),
        'add_invitee' => suitecrm_mcp_add_invitee($payload),
        'reschedule' => suitecrm_mcp_reschedule($payload),
        'list_case_updates' => suitecrm_mcp_list_case_updates($payload),
        'list_emails' => suitecrm_mcp_list_emails($payload),
        'list_alerts' => suitecrm_mcp_list_alerts($payload),
        'mark_alert_read' => suitecrm_mcp_mark_alert_read($payload),
        'list_favorites' => suitecrm_mcp_list_favorites(),
        'set_favorite' => suitecrm_mcp_set_favorite($payload),
        'list_security_groups' => suitecrm_mcp_list_security_groups(),
        'add_to_security_group' => suitecrm_mcp_add_to_security_group($payload),
        'save_report' => suitecrm_mcp_save_report($payload),
        'list_email_templates' => suitecrm_mcp_list_bean('EmailTemplates', ['name', 'subject', 'type']),
        'list_pdf_templates' => suitecrm_mcp_list_bean('AOS_PDF_Templates', ['name', 'type', 'active']),
        default => in_array($action, $adminActions, true)
            ? suitecrm_mcp_admin($action, $payload)
            : suitecrm_mcp_more($action, $payload),
    };
}
