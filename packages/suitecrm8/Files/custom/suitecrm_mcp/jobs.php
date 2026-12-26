<?php
/**
 * Multi-step jobs that V8 cannot finish in one call: convert a lead,
 * turn a quote into an invoice, and list or run saved reports.
 * dryRun returns the planned records and does not save. Reports never
 * return the SQL they ran.
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * Create Account and Contact from a Lead, optionally an Opportunity, then mark the lead converted. dryRun previews only.
 */
function suitecrm_mcp_convert_lead(array $input): array
{
    suitecrm_mcp_require_user();
    $leadId = (string) ($input['id'] ?? '');
    $dryRun = !empty($input['dryRun']);
    $createOpp = array_key_exists('createOpportunity', $input) ? !empty($input['createOpportunity']) : true;

    $lead = BeanFactory::getBean('Leads', $leadId);
    if (empty($lead) || empty($lead->id) || !$lead->ACLAccess('edit')) {
        throw new RuntimeException('Lead not found or not editable', 404);
    }
    if (!empty($lead->converted)) {
        throw new InvalidArgumentException('Lead is already converted');
    }

    $accountName = $lead->account_name ?: trim($lead->first_name . ' ' . $lead->last_name);
    $reuseAccount = (string) ($input['account_id'] ?? '');
    $reuseContact = (string) ($input['contact_id'] ?? '');
    $preview = [
        'lead' => ['id' => $lead->id, 'name' => $lead->name, 'status' => 'Converted'],
        'account' => $reuseAccount !== '' ? ['id' => $reuseAccount] : ['name' => $accountName],
        'contact' => $reuseContact !== '' ? ['id' => $reuseContact] : [
            'first_name' => $lead->first_name,
            'last_name' => $lead->last_name,
            'email1' => $lead->email1,
        ],
        'opportunity' => $createOpp ? ['name' => $accountName, 'amount' => $lead->opportunity_amount] : null,
    ];
    if ($dryRun) {
        return ['dryRun' => true, 'would_create' => $preview];
    }

    if (!ACLController::checkAccess('Accounts', 'edit', true) || !ACLController::checkAccess('Contacts', 'edit', true)) {
        throw new RuntimeException('ACL denied for convert', 403);
    }

    if ($reuseAccount !== '') {
        $account = BeanFactory::getBean('Accounts', $reuseAccount);
        if (empty($account) || empty($account->id) || !$account->ACLAccess('edit')) {
            throw new RuntimeException('Account not found or not editable', 404);
        }
    } else {
        $account = BeanFactory::newBean('Accounts');
        $account->name = $accountName;
        $account->assigned_user_id = $lead->assigned_user_id;
        $account->save();
    }

    if ($reuseContact !== '') {
        $contact = BeanFactory::getBean('Contacts', $reuseContact);
        if (empty($contact) || empty($contact->id) || !$contact->ACLAccess('edit')) {
            throw new RuntimeException('Contact not found or not editable', 404);
        }
        $contact->account_id = $account->id;
        $contact->save();
    } else {
        $contact = BeanFactory::newBean('Contacts');
        $contact->first_name = $lead->first_name;
        $contact->last_name = $lead->last_name ?: 'Unknown';
        $contact->email1 = $lead->email1;
        $contact->phone_work = $lead->phone_work;
        $contact->account_id = $account->id;
        $contact->assigned_user_id = $lead->assigned_user_id;
        $contact->save();
    }
    if ($contact->load_relationship('accounts')) {
        $contact->accounts->add($account->id);
    }

    $opportunityId = '';
    if ($createOpp && ACLController::checkAccess('Opportunities', 'edit', true)) {
        $opp = BeanFactory::newBean('Opportunities');
        $opp->name = $accountName;
        $opp->amount = $lead->opportunity_amount;
        $opp->sales_stage = 'Prospecting';
        $opp->assigned_user_id = $lead->assigned_user_id;
        $opp->save();
        if ($opp->load_relationship('accounts')) {
            $opp->accounts->add($account->id);
        }
        if ($opp->load_relationship('contacts')) {
            $opp->contacts->add($contact->id);
        }
        $opportunityId = $opp->id;
        $preview['opportunity']['id'] = $opp->id;
    }

    // SuiteCRM marks converted=1 and stores the new account/contact/opportunity ids.
    $lead->converted_lead(
        $lead->db->quoted($lead->id),
        $lead->db->quoted($contact->id),
        $lead->db->quoted($account->id),
        $lead->db->quoted($opportunityId)
    );

    $preview['account']['id'] = $account->id;
    $preview['contact']['id'] = $contact->id;
    return ['dryRun' => false, 'created' => $preview];
}

/**
 * Copy a quote and its line items into an invoice, then mark the quote Invoiced. dryRun previews only.
 */
function suitecrm_mcp_quote_to_invoice(array $input): array
{
    suitecrm_mcp_require_user();
    if (!ACLController::checkAccess('AOS_Invoices', 'edit', true)) {
        throw new RuntimeException('ACL denied for invoices', 403);
    }
    $quoteId = (string) ($input['id'] ?? '');
    $dryRun = !empty($input['dryRun']);
    $quote = BeanFactory::getBean('AOS_Quotes', $quoteId);
    if (empty($quote) || empty($quote->id) || !$quote->ACLAccess('edit')) {
        throw new RuntimeException('Quote not found or not editable', 404);
    }

    $lines = [];
    $lineBean = BeanFactory::newBean('AOS_Products_Quotes');
    $found = $lineBean->get_full_list('', "aos_products_quotes.parent_type = 'AOS_Quotes' AND aos_products_quotes.parent_id = " . $quote->db->quoted($quote->id)) ?: [];
    foreach ($found as $line) {
        $lines[] = [
            'name' => $line->name,
            'product_qty' => $line->product_qty,
            'product_unit_price' => $line->product_unit_price,
        ];
    }
    $preview = [
        'quote' => ['id' => $quote->id, 'name' => $quote->name, 'invoice_status' => 'Invoiced'],
        'invoice' => ['name' => $quote->name, 'total_amount' => $quote->total_amount],
        'lines' => $lines,
    ];
    if ($dryRun) {
        return ['dryRun' => true, 'would_create' => $preview];
    }

    $quote->invoice_status = 'Invoiced';
    $quote->save();

    $invoice = BeanFactory::newBean('AOS_Invoices');
    // Copy quote columns, then reset invoice-only fields. Matches SuiteCRM's own quote-to-invoice flow.
    $rawRow = $quote->fetched_row;
    $rawRow['id'] = '';
    $rawRow['quote_number'] = $rawRow['number'] ?? '';
    $rawRow['number'] = '';
    $rawRow['quote_date'] = substr((string) ($rawRow['date_entered'] ?? ''), 0, 10);
    $rawRow['invoice_date'] = date('Y-m-d');
    $rawRow['date_entered'] = '';
    $rawRow['date_modified'] = '';
    $invoice->populateFromRow($rawRow);
    $invoice->populateDefaultValues();
    $invoice->process_save_dates = false;
    $invoice->save();

    require_once 'modules/Relationships/Relationship.php';
    $key = Relationship::retrieve_by_modules('AOS_Quotes', 'AOS_Invoices', $GLOBALS['db']);
    if (!empty($key) && $quote->load_relationship($key)) {
        $quote->$key->add($invoice->id);
    }

    foreach ($found as $line) {
        $copy = BeanFactory::newBean('AOS_Products_Quotes');
        $row = $line->fetched_row;
        $row['id'] = '';
        $row['parent_id'] = $invoice->id;
        $row['parent_type'] = 'AOS_Invoices';
        $copy->populateFromRow($row);
        $copy->save();
    }

    $preview['invoice']['id'] = $invoice->id;
    return ['dryRun' => false, 'created' => $preview];
}

/**
 * List ACL-visible AOR reports with id, name, and report_module.
 */
function suitecrm_mcp_list_reports(): array
{
    suitecrm_mcp_require_user();
    $bean = suitecrm_mcp_bean('AOR_Reports');
    $rows = [];
    foreach ($bean->get_full_list('name', 'aor_reports.deleted = 0') ?: [] as $report) {
        if (!$report->ACLAccess('view')) {
            continue;
        }
        $rows[] = ['id' => $report->id, 'name' => $report->name, 'report_module' => $report->report_module];
    }
    return ['count' => count($rows), 'rows' => $rows];
}

/**
 * Run one saved report, cap at 100 rows, and drop sensitive column names. SQL is built by SuiteCRM and is not returned.
 */
function suitecrm_mcp_run_report(array $input): array
{
    suitecrm_mcp_require_user();
    $report = BeanFactory::getBean('AOR_Reports', (string) ($input['id'] ?? ''));
    if (empty($report) || empty($report->id) || !$report->ACLAccess('view')) {
        throw new RuntimeException('Report not found', 404);
    }
    global $beanList;
    if (empty($report->report_module) || empty($beanList[$report->report_module])) {
        throw new InvalidArgumentException('Report module is not valid');
    }
    // SuiteCRM builds the SQL internally. The tool returns rows only.
    $sql = $report->build_report_query();
    if ($sql === false || $sql === '') {
        throw new RuntimeException('Report query could not be built', 400);
    }
    $result = $report->db->limitQuery($sql, 0, 100, false);
    $labels = [];
    $fieldSql = "SELECT id FROM aor_fields WHERE aor_report_id = " . $report->db->quoted($report->id) . " AND deleted = 0 ORDER BY field_order ASC";
    $fieldRes = $report->db->query($fieldSql);
    $i = 0;
    while ($fieldRow = $report->db->fetchByAssoc($fieldRes)) {
        $field = BeanFactory::getBean('AOR_Fields', $fieldRow['id']);
        if (!empty($field) && !empty($field->id) && !empty($field->display)) {
            $labels[str_replace(' ', '_', (string) $field->label) . $i] = (string) $field->label;
        }
        $i++;
    }
    $rows = [];
    while ($row = $report->db->fetchByAssoc($result)) {
        $mapped = [];
        foreach ($row as $key => $value) {
            if (is_int($key) || suitecrm_mcp_sensitive_name((string) $key)) {
                continue;
            }
            $mapped[$labels[$key] ?? (string) $key] = suitecrm_mcp_plain($value);
        }
        if (empty($mapped['name']) && !empty($report->report_module)) {
            $recordId = $mapped['id'] ?? $mapped['accounts_id'] ?? $mapped[strtolower((string) $report->report_module) . '_id'] ?? '';
            if ($recordId !== '') {
                $bean = BeanFactory::getBean($report->report_module, (string) $recordId);
                if (!empty($bean) && !empty($bean->id) && $bean->ACLAccess('view')) {
                    $mapped['id'] = $bean->id;
                    $mapped['name'] = suitecrm_mcp_plain($bean->name ?? '');
                }
            }
        }
        $rows[] = $mapped;
    }
    return [
        'id' => $report->id,
        'name' => $report->name,
        'count' => count($rows),
        'rows' => $rows,
        'explanation' => 'Ran saved SuiteCRM report, capped at 100 rows. SQL is not returned.',
    ];
}
