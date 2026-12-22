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
        'list_email_templates', 'save_email_template', 'list_pdf_templates', 'save_pdf_template',
        'get_smtp', 'set_smtp', 'list_inbound_mailboxes', 'save_inbound_mailbox',
        'list_outbound_accounts', 'save_outbound_account', 'list_dropdowns', 'save_dropdown',
        'set_field_label', 'add_field', 'get_layout', 'save_layout', 'rename_module',
        'configure_tabs', 'list_workflows', 'save_workflow', 'list_schedulers', 'save_scheduler',
        'list_currencies', 'save_currency', 'get_locale', 'set_locale',
        'get_business_hours', 'set_business_hours',
    ];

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
        default => in_array($action, $adminActions, true)
            ? suitecrm_mcp_admin($action, $payload)
            : throw new InvalidArgumentException('Unknown action'),
    };
}
