<?php
/**
 * SuiteCRM jobs that V8 cannot finish: dropdowns, users, line items,
 * documents, merge, import/export, campaigns, alerts, and related lists.
 * Every action checks the current user and record ACL.
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * Decode stored HTML entities so names come back as plain text.
 */
function suitecrm_mcp_plain($value)
{
    return is_string($value) ? html_entity_decode($value, ENT_QUOTES, 'UTF-8') : $value;
}

/**
 * Load a bean the current user can view, or throw 404.
 */
function suitecrm_mcp_view_bean(string $module, string $id): SugarBean
{
    $bean = suitecrm_mcp_bean($module);
    $row = BeanFactory::getBean($module, $id);
    if (empty($row) || empty($row->id) || !$row->ACLAccess('view')) {
        throw new RuntimeException('Record not found', 404);
    }
    return $row;
}

/**
 * Modules this user can list, including tabs hidden from V8 /meta/modules.
 */
function suitecrm_mcp_list_modules(): array
{
    suitecrm_mcp_require_user();
    global $beanList;
    $blocked = array_merge(suitecrm_mcp_blocked_modules(), ['Users', 'Employees']);
    $modules = [];
    foreach (array_keys($beanList ?? []) as $module) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $module) || in_array($module, $blocked, true)) {
            continue;
        }
        if (!ACLController::checkAccess($module, 'list', true) && !ACLController::checkAccess($module, 'view', true)) {
            continue;
        }
        if (empty(BeanFactory::newBean($module))) {
            continue;
        }
        $modules[] = $module;
    }
    sort($modules);
    return ['modules' => $modules];
}

/**
 * Allowed dropdown values for one enum field.
 */
function suitecrm_mcp_get_dropdowns(array $input): array
{
    suitecrm_mcp_require_user();
    $module = (string) ($input['module'] ?? '');
    $field = (string) ($input['field'] ?? '');
    $bean = suitecrm_mcp_bean($module);
    if ($field === '' || empty($bean->field_defs[$field])) {
        throw new InvalidArgumentException('Unknown field');
    }
    $def = $bean->field_defs[$field];
    $list = (string) ($def['options'] ?? '');
    global $app_list_strings;
    $options = ($list !== '' && !empty($app_list_strings[$list]) && is_array($app_list_strings[$list]))
        ? $app_list_strings[$list]
        : [];
    return ['module' => $module, 'field' => $field, 'list' => $list, 'options' => $options];
}

/**
 * Field names and types for modules V8 hides from /meta/fields, such as ProjectTask.
 */
function suitecrm_mcp_get_fields(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $bean = suitecrm_mcp_bean($module);
    $attributes = [];
    foreach ($bean->field_defs as $name => $def) {
        if ($name !== 'id' && !suitecrm_mcp_allowed_field($bean, (string) $name)) {
            continue;
        }
        $attributes[$name] = ['name' => $name, 'type' => $def['type'] ?? 'varchar'];
    }
    return ['data' => ['attributes' => $attributes]];
}

/**
 * One ACL-visible record for modules V8 will not return.
 */
function suitecrm_mcp_get_record(array $input): array
{
    $record = suitecrm_mcp_view_bean((string) ($input['module'] ?? ''), (string) ($input['id'] ?? ''));
    $fields = [];
    foreach ($record->field_defs as $name => $def) {
        if ($name === 'id' || suitecrm_mcp_allowed_field($record, (string) $name)) {
            $fields[] = $name;
        }
    }
    return suitecrm_mcp_row($record, $fields);
}

/**
 * Safe user directory for assignment. Passwords and hashes stay out.
 */
function suitecrm_mcp_list_users(array $input): array
{
    suitecrm_mcp_require_user();
    $limit = min(100, max(1, (int) ($input['limit'] ?? 100)));
    $bean = BeanFactory::newBean('Users');
    $rows = [];
    $where = !empty($input['include_inactive']) ? 'users.deleted = 0' : "users.deleted = 0 AND users.status = 'Active'";
    foreach ($bean->get_full_list('user_name', $where) ?: [] as $user) {
        $rows[] = [
            'id' => $user->id,
            'user_name' => $user->user_name,
            'name' => trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: $user->user_name,
        ];
        if (count($rows) >= $limit) {
            break;
        }
    }
    return ['users' => $rows];
}

/**
 * Link field names on one module, for crm_get_related and crm_link.
 */
function suitecrm_mcp_list_relationships(array $input): array
{
    $bean = suitecrm_mcp_bean((string) ($input['module'] ?? ''));
    $links = [];
    foreach ($bean->field_defs as $name => $def) {
        if (($def['type'] ?? '') === 'link') {
            $links[] = [
                'link' => $name,
                'module' => $def['module'] ?? ($def['relationship'] ?? ''),
                'relationship' => $def['relationship'] ?? '',
            ];
        }
    }
    return ['module' => $bean->module_dir, 'links' => $links];
}

/**
 * Name, email, and phone search across common modules.
 */
function suitecrm_mcp_global_search(array $input): array
{
    suitecrm_mcp_require_user();
    $query = trim((string) ($input['query'] ?? ''));
    if ($query === '') {
        throw new InvalidArgumentException('query required');
    }
    $limit = min(20, max(1, (int) ($input['limit'] ?? 10)));
    $modules = $input['modules'] ?? ['Accounts', 'Contacts', 'Leads', 'Opportunities', 'Cases', 'Prospects', 'Bugs', 'Project'];
    if (!is_array($modules) || $modules === []) {
        throw new InvalidArgumentException('modules must be a list');
    }
    $out = [];
    foreach ($modules as $module) {
        $module = (string) $module;
        try {
            $bean = suitecrm_mcp_bean($module);
        } catch (Throwable $e) {
            continue;
        }
        $like = $bean->db->quoted('%' . $query . '%');
        $parts = [];
        foreach (['name', 'first_name', 'last_name', 'email1', 'phone_work', 'phone_office', 'account_name'] as $field) {
            if (!empty($bean->field_defs[$field]) && ($bean->field_defs[$field]['source'] ?? '') !== 'non-db') {
                $parts[] = $bean->table_name . '.' . $field . ' LIKE ' . $like;
            }
        }
        if ($parts === []) {
            continue;
        }
        $where = $bean->table_name . '.deleted = 0 AND (' . implode(' OR ', $parts) . ')';
        $rows = [];
        foreach ($bean->get_full_list('name', $where) ?: [] as $record) {
            if (!$record->ACLAccess('view')) {
                continue;
            }
            $rows[] = [
                'id' => $record->id,
                'name' => suitecrm_mcp_plain($record->name ?? ''),
                'email1' => $record->email1 ?? '',
            ];
            if (count($rows) >= $limit) {
                break;
            }
        }
        $out[$module] = $rows;
    }
    return ['query' => $query, 'results' => $out];
}

/**
 * Product and service lines for a quote, invoice, or contract.
 */
function suitecrm_mcp_list_line_items(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $id = (string) ($input['id'] ?? '');
    if (!in_array($module, ['AOS_Quotes', 'AOS_Invoices', 'AOS_Contracts'], true)) {
        throw new InvalidArgumentException('Line items exist on Quotes, Invoices, and Contracts');
    }
    suitecrm_mcp_view_bean($module, $id);
    $lineBean = BeanFactory::newBean('AOS_Products_Quotes');
    $found = $lineBean->get_full_list('number', "aos_products_quotes.parent_type = " . $lineBean->db->quoted($module) . " AND aos_products_quotes.parent_id = " . $lineBean->db->quoted($id)) ?: [];
    $rows = [];
    foreach ($found as $line) {
        if (!$line->ACLAccess('view')) {
            continue;
        }
        $rows[] = suitecrm_mcp_row($line, ['name', 'product_id', 'part_number', 'product_qty', 'product_list_price', 'product_discount', 'product_unit_price', 'product_total_price', 'vat', 'number', 'item_description']);
    }
    return ['module' => $module, 'id' => $id, 'count' => count($rows), 'rows' => $rows];
}

/**
 * Replace line items on a quote, invoice, or contract. dryRun previews only.
 */
function suitecrm_mcp_save_line_items(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $id = (string) ($input['id'] ?? '');
    $items = $input['items'] ?? [];
    $dryRun = !empty($input['dryRun']);
    if (!in_array($module, ['AOS_Quotes', 'AOS_Invoices', 'AOS_Contracts'], true)) {
        throw new InvalidArgumentException('Line items exist on Quotes, Invoices, and Contracts');
    }
    if (!is_array($items) || $items === []) {
        throw new InvalidArgumentException('items required');
    }
    $parent = suitecrm_mcp_view_bean($module, $id);
    if (!$parent->ACLAccess('edit')) {
        throw new RuntimeException('Record not editable', 403);
    }
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => ['module' => $module, 'id' => $id, 'count' => count($items)]];
    }
    $existing = BeanFactory::newBean('AOS_Products_Quotes');
    foreach ($existing->get_full_list('', "aos_products_quotes.parent_type = " . $existing->db->quoted($module) . " AND aos_products_quotes.parent_id = " . $existing->db->quoted($id)) ?: [] as $line) {
        $line->mark_deleted($line->id);
    }
    $saved = [];
    $n = 1;
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $line = BeanFactory::newBean('AOS_Products_Quotes');
        $line->parent_type = $module;
        $line->parent_id = $id;
        $line->name = (string) ($item['name'] ?? 'Item');
        $line->product_id = (string) ($item['product_id'] ?? '');
        $line->part_number = (string) ($item['part_number'] ?? '');
        $line->product_qty = (string) ($item['product_qty'] ?? '1');
        $line->product_list_price = (string) ($item['product_list_price'] ?? $item['product_unit_price'] ?? '0');
        $line->product_discount = (string) ($item['product_discount'] ?? '0');
        $line->product_unit_price = (string) ($item['product_unit_price'] ?? '0');
        $qty = (float) $line->product_qty;
        $unit = (float) $line->product_unit_price;
        $line->product_total_price = (string) ($item['product_total_price'] ?? ($qty * $unit));
        $line->vat = (string) ($item['vat'] ?? '0');
        $line->item_description = (string) ($item['item_description'] ?? '');
        $line->number = $n++;
        $line->save();
        $saved[] = ['id' => $line->id, 'name' => $line->name];
    }
    return ['dryRun' => false, 'saved' => $saved];
}

/**
 * Download a Document revision as base64. Max 2MB.
 */
function suitecrm_mcp_get_document(array $input): array
{
    $doc = suitecrm_mcp_view_bean('Documents', (string) ($input['id'] ?? ''));
    $revId = (string) ($doc->document_revision_id ?? '');
    if ($revId === '') {
        throw new RuntimeException('Document has no file', 404);
    }
    $path = 'upload://' . $revId;
    if (!is_file($path)) {
        throw new RuntimeException('Document file missing', 404);
    }
    $size = filesize($path);
    if ($size === false || $size > suitecrm_mcp_note_file_limit()) {
        throw new InvalidArgumentException('Document is larger than 2MB');
    }
    $bytes = file_get_contents($path);
    if ($bytes === false) {
        throw new RuntimeException('Could not read document', 500);
    }
    return [
        'id' => $doc->id,
        'filename' => $doc->filename ?: $doc->document_name,
        'file_mime_type' => $doc->last_rev_mime_type ?? '',
        'size' => strlen($bytes),
        'file' => base64_encode($bytes),
    ];
}

/**
 * Create or replace a Document file from base64. Optional parent link.
 */
function suitecrm_mcp_set_document(array $input): array
{
    suitecrm_mcp_require_user();
    if (!ACLController::checkAccess('Documents', 'edit', true)) {
        throw new RuntimeException('ACL denied for Documents', 403);
    }
    $filename = basename((string) ($input['filename'] ?? ''));
    $dryRun = !empty($input['dryRun']);
    if ($filename === '' || $filename === '.' || $filename === '..') {
        throw new InvalidArgumentException('filename required');
    }
    $bytes = base64_decode((string) ($input['file'] ?? ''), true);
    if ($bytes === false) {
        throw new InvalidArgumentException('file must be base64');
    }
    if (strlen($bytes) > suitecrm_mcp_note_file_limit()) {
        throw new InvalidArgumentException('Document is larger than 2MB');
    }
    global $sugar_config;
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if ($ext !== '' && in_array($ext, $sugar_config['upload_badext'] ?? [], true)) {
        throw new InvalidArgumentException('File type is not allowed');
    }
    $preview = ['filename' => $filename, 'size' => strlen($bytes), 'name' => (string) ($input['name'] ?? $filename)];
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    $doc = !empty($input['id']) ? BeanFactory::getBean('Documents', $input['id']) : BeanFactory::newBean('Documents');
    if (!empty($input['id']) && (empty($doc) || empty($doc->id) || !$doc->ACLAccess('edit'))) {
        throw new RuntimeException('Document not found or not editable', 404);
    }
    $doc->document_name = (string) ($input['name'] ?? $filename);
    $doc->filename = $filename;
    $doc->status_id = 'Active';
    $doc->revision = (string) ((int) ($doc->revision ?? 0) + 1);
    $doc->doc_type = 'Sugar';
    $doc->assigned_user_id = $GLOBALS['current_user']->id ?? '';
    if (empty($doc->id)) {
        $doc->id = create_guid();
        $doc->new_with_id = true;
    }
    $revision = BeanFactory::newBean('DocumentRevisions');
    $revision->id = create_guid();
    $revision->new_with_id = true;
    $revision->document_id = $doc->id;
    $revision->filename = $filename;
    $revision->file_ext = $ext;
    $revision->revision = $doc->revision;
    $revision->doc_type = 'Sugar';
    $revision->change_log = 'Uploaded by SuiteCRM MCP';
    if (file_put_contents('upload://' . $revision->id, $bytes) === false) {
        throw new RuntimeException('Could not store document', 500);
    }
    $revision->save();
    $doc->document_revision_id = $revision->id;
    $doc->save();
    $parentType = (string) ($input['parent_type'] ?? '');
    $parentId = (string) ($input['parent_id'] ?? '');
    if ($parentType !== '' && $parentId !== '') {
        $parent = suitecrm_mcp_view_bean($parentType, $parentId);
        if ($parent->load_relationship('documents')) {
            $parent->documents->add($doc->id);
        }
    }
    return ['dryRun' => false, 'id' => $doc->id, 'filename' => $filename, 'document_revision_id' => $revision->id];
}

/**
 * Patch the same fields on up to 100 records.
 */
function suitecrm_mcp_mass_update(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $ids = $input['ids'] ?? [];
    $attributes = $input['attributes'] ?? [];
    $dryRun = !empty($input['dryRun']);
    if (!is_array($ids) || $ids === [] || count($ids) > 100) {
        throw new InvalidArgumentException('ids must be 1 to 100');
    }
    if (!is_array($attributes) || $attributes === []) {
        throw new InvalidArgumentException('attributes required');
    }
    suitecrm_mcp_bean($module);
    if ($dryRun) {
        return ['dryRun' => true, 'would_update' => ['module' => $module, 'count' => count($ids), 'attributes' => $attributes]];
    }
    $updated = [];
    foreach ($ids as $id) {
        $bean = BeanFactory::getBean($module, (string) $id);
        if (empty($bean) || empty($bean->id) || !$bean->ACLAccess('edit')) {
            continue;
        }
        foreach ($attributes as $field => $value) {
            if (is_string($field) && suitecrm_mcp_allowed_field($bean, $field)) {
                $bean->$field = $value;
            }
        }
        $bean->save();
        $updated[] = $bean->id;
    }
    return ['updated' => $updated, 'count' => count($updated)];
}

/**
 * Merge duplicate records into a primary id. Secondary records are deleted.
 */
function suitecrm_mcp_merge_records(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $primaryId = (string) ($input['primary_id'] ?? '');
    $mergeIds = $input['merge_ids'] ?? [];
    $dryRun = !empty($input['dryRun']);
    if (!is_array($mergeIds) || $mergeIds === []) {
        throw new InvalidArgumentException('merge_ids required');
    }
    $primary = suitecrm_mcp_view_bean($module, $primaryId);
    if (!$primary->ACLAccess('edit') || !$primary->ACLAccess('delete')) {
        throw new RuntimeException('Primary record cannot be merged', 403);
    }
    if ($dryRun) {
        return ['dryRun' => true, 'would_merge' => ['module' => $module, 'primary_id' => $primaryId, 'merge_ids' => $mergeIds]];
    }
    foreach ($mergeIds as $mergeId) {
        $other = BeanFactory::getBean($module, (string) $mergeId);
        if (empty($other) || empty($other->id) || $other->id === $primary->id || !$other->ACLAccess('edit') || !$other->ACLAccess('delete')) {
            continue;
        }
        foreach ($primary->field_defs as $field => $def) {
            if (($def['type'] ?? '') === 'link' || !suitecrm_mcp_allowed_field($primary, (string) $field)) {
                continue;
            }
            if (($primary->$field === '' || $primary->$field === null) && $other->$field !== '' && $other->$field !== null) {
                $primary->$field = $other->$field;
            }
        }
        foreach ($primary->field_defs as $name => $def) {
            if (($def['type'] ?? '') !== 'link' || !$other->load_relationship($name) || !$primary->load_relationship($name)) {
                continue;
            }
            foreach ($other->$name->getBeans() as $related) {
                $primary->$name->add($related->id);
            }
        }
        $other->mark_deleted($other->id);
    }
    $primary->save();
    return ['primary_id' => $primary->id, 'merged' => array_values($mergeIds)];
}

/**
 * Export up to 100 rows as CSV text.
 */
function suitecrm_mcp_export(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $fields = $input['fields'] ?? ['name'];
    $bean = suitecrm_mcp_bean($module);
    if (!is_array($fields) || $fields === []) {
        $fields = ['name'];
    }
    $safe = [];
    foreach ($fields as $field) {
        if (is_string($field) && suitecrm_mcp_allowed_field($bean, $field)) {
            $safe[] = $field;
        }
    }
    $where = $bean->table_name . '.deleted = 0';
    if (!empty($input['filter'])) {
        $where .= ' AND (' . suitecrm_mcp_compile_filter($bean, $input['filter'], 1) . ')';
    }
    $rows = [];
    foreach (array_slice($bean->get_full_list('name', $where) ?: [], 0, 100) as $record) {
        if ($record->ACLAccess('view')) {
            $rows[] = suitecrm_mcp_row($record, $safe);
        }
    }
    $fh = fopen('php://temp', 'r+');
    fputcsv($fh, array_merge(['id'], $safe));
    foreach ($rows as $row) {
        $line = [$row['id']];
        foreach ($safe as $field) {
            $line[] = suitecrm_mcp_plain($row[$field] ?? '');
        }
        fputcsv($fh, $line);
    }
    rewind($fh);
    $csv = stream_get_contents($fh) ?: '';
    fclose($fh);
    return ['module' => $module, 'count' => count($rows), 'csv' => $csv];
}

/**
 * Create records from CSV text. First row is field names.
 */
function suitecrm_mcp_import(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $csv = (string) ($input['csv'] ?? '');
    $dryRun = !empty($input['dryRun']);
    $bean = suitecrm_mcp_bean($module);
    if (!ACLController::checkAccess($module, 'edit', true)) {
        throw new RuntimeException('ACL denied for import', 403);
    }
    $fh = fopen('php://temp', 'r+');
    fwrite($fh, $csv);
    rewind($fh);
    $header = fgetcsv($fh);
    if (!is_array($header) || $header === []) {
        throw new InvalidArgumentException('CSV header required');
    }
    $created = [];
    $n = 0;
    while (($line = fgetcsv($fh)) !== false) {
        if ($n >= 100) {
            break;
        }
        $attrs = [];
        foreach ($header as $i => $field) {
            $field = trim((string) $field);
            if ($field === 'id' || !suitecrm_mcp_allowed_field($bean, $field)) {
                continue;
            }
            $attrs[$field] = $line[$i] ?? '';
        }
        if ($attrs === []) {
            continue;
        }
        if (!$dryRun) {
            $row = BeanFactory::newBean($module);
            foreach ($attrs as $field => $value) {
                $row->$field = $value;
            }
            $row->save();
            $created[] = $row->id;
        }
        $n++;
    }
    fclose($fh);
    if ($dryRun) {
        return ['dryRun' => true, 'would_create' => ['module' => $module, 'count' => $n]];
    }
    return ['created' => $created, 'count' => count($created)];
}

/**
 * Copy a quote into a contract, including line items.
 */
function suitecrm_mcp_quote_to_contract(array $input): array
{
    suitecrm_mcp_require_user();
    if (!ACLController::checkAccess('AOS_Contracts', 'edit', true)) {
        throw new RuntimeException('ACL denied for contracts', 403);
    }
    $quote = suitecrm_mcp_view_bean('AOS_Quotes', (string) ($input['id'] ?? ''));
    if (!$quote->ACLAccess('edit')) {
        throw new RuntimeException('Quote not editable', 403);
    }
    $dryRun = !empty($input['dryRun']);
    $preview = ['quote' => ['id' => $quote->id, 'name' => $quote->name], 'contract' => ['name' => $quote->name]];
    if ($dryRun) {
        return ['dryRun' => true, 'would_create' => $preview];
    }
    $contract = BeanFactory::newBean('AOS_Contracts');
    $rawRow = $quote->fetched_row;
    $rawRow['id'] = '';
    $rawRow['date_entered'] = '';
    $rawRow['date_modified'] = '';
    $contract->populateFromRow($rawRow);
    $contract->name = $quote->name;
    $contract->total_contract_value = $quote->total_amount;
    $contract->contract_account_id = $quote->billing_account_id;
    $contract->contact_id = $quote->billing_contact_id;
    $contract->opportunity_id = $quote->opportunity_id;
    $contract->save();
    $lineBean = BeanFactory::newBean('AOS_Products_Quotes');
    foreach ($lineBean->get_full_list('', "aos_products_quotes.parent_type = 'AOS_Quotes' AND aos_products_quotes.parent_id = " . $quote->db->quoted($quote->id)) ?: [] as $line) {
        $copy = BeanFactory::newBean('AOS_Products_Quotes');
        $row = $line->fetched_row;
        $row['id'] = '';
        $row['parent_id'] = $contract->id;
        $row['parent_type'] = 'AOS_Contracts';
        $copy->populateFromRow($row);
        $copy->save();
    }
    if ($quote->load_relationship('aos_quotes_aos_contracts')) {
        $quote->aos_quotes_aos_contracts->add($contract->id);
    }
    $preview['contract']['id'] = $contract->id;
    return ['dryRun' => false, 'created' => $preview];
}

/**
 * Convert a Target/Prospect into a Contact, and optionally an Account.
 */
function suitecrm_mcp_convert_target(array $input): array
{
    $prospect = suitecrm_mcp_view_bean('Prospects', (string) ($input['id'] ?? ''));
    if (!$prospect->ACLAccess('edit')) {
        throw new RuntimeException('Target not editable', 403);
    }
    $dryRun = !empty($input['dryRun']);
    $preview = [
        'prospect' => ['id' => $prospect->id, 'name' => $prospect->name],
        'contact' => ['first_name' => $prospect->first_name, 'last_name' => $prospect->last_name, 'email1' => $prospect->email1],
    ];
    if ($dryRun) {
        return ['dryRun' => true, 'would_create' => $preview];
    }
    if (!ACLController::checkAccess('Contacts', 'edit', true)) {
        throw new RuntimeException('ACL denied for Contacts', 403);
    }
    $contact = BeanFactory::newBean('Contacts');
    $contact->first_name = $prospect->first_name;
    $contact->last_name = $prospect->last_name ?: 'Unknown';
    $contact->email1 = $prospect->email1;
    $contact->phone_work = $prospect->phone_work;
    $contact->assigned_user_id = $prospect->assigned_user_id;
    $contact->save();
    $accountId = '';
    if (!empty($input['createAccount']) && ACLController::checkAccess('Accounts', 'edit', true)) {
        $account = BeanFactory::newBean('Accounts');
        $account->name = $prospect->account_name ?: $contact->last_name;
        $account->assigned_user_id = $prospect->assigned_user_id;
        $account->save();
        $accountId = $account->id;
        if ($contact->load_relationship('accounts')) {
            $contact->accounts->add($account->id);
        }
        $preview['account'] = ['id' => $account->id, 'name' => $account->name];
    }
    $prospect->converted_prospect($prospect->db->quoted($prospect->id), $prospect->db->quoted($contact->id), $prospect->db->quoted($accountId), $prospect->db->quoted(''));
    $preview['contact']['id'] = $contact->id;
    return ['dryRun' => false, 'created' => $preview];
}

/**
 * Add a Contact, Lead, Prospect, or Account to a target list.
 */
function suitecrm_mcp_add_to_target_list(array $input): array
{
    $list = suitecrm_mcp_view_bean('ProspectLists', (string) ($input['list_id'] ?? ''));
    if (!$list->ACLAccess('edit')) {
        throw new RuntimeException('Target list not editable', 403);
    }
    $module = (string) ($input['module'] ?? '');
    $id = (string) ($input['id'] ?? '');
    $map = ['Contacts' => 'contacts', 'Leads' => 'leads', 'Prospects' => 'prospects', 'Accounts' => 'accounts'];
    if (!isset($map[$module])) {
        throw new InvalidArgumentException('module must be Contacts, Leads, Prospects, or Accounts');
    }
    $record = suitecrm_mcp_view_bean($module, $id);
    $dryRun = !empty($input['dryRun']);
    if ($dryRun) {
        return ['dryRun' => true, 'would_link' => ['list_id' => $list->id, 'module' => $module, 'id' => $record->id]];
    }
    if (!$list->load_relationship($map[$module])) {
        throw new RuntimeException('Target list relationship missing', 500);
    }
    $list->{$map[$module]}->add($record->id);
    return ['linked' => true, 'list_id' => $list->id, 'id' => $record->id];
}

/**
 * Attach a target list to a campaign.
 */
function suitecrm_mcp_add_campaign_list(array $input): array
{
    $campaign = suitecrm_mcp_view_bean('Campaigns', (string) ($input['campaign_id'] ?? ''));
    $list = suitecrm_mcp_view_bean('ProspectLists', (string) ($input['list_id'] ?? ''));
    if (!$campaign->ACLAccess('edit')) {
        throw new RuntimeException('Campaign not editable', 403);
    }
    $dryRun = !empty($input['dryRun']);
    if ($dryRun) {
        return ['dryRun' => true, 'would_link' => ['campaign_id' => $campaign->id, 'list_id' => $list->id]];
    }
    if (!$campaign->load_relationship('prospectlists')) {
        throw new RuntimeException('Campaign list relationship missing', 500);
    }
    $campaign->prospectlists->add($list->id);
    return ['linked' => true, 'campaign_id' => $campaign->id, 'list_id' => $list->id];
}

/**
 * Campaign activity log rows.
 */
function suitecrm_mcp_list_campaign_log(array $input): array
{
    $campaign = suitecrm_mcp_view_bean('Campaigns', (string) ($input['id'] ?? ''));
    $bean = BeanFactory::newBean('CampaignLog');
    $rows = [];
    foreach ($bean->get_full_list('activity_date', 'campaign_log.campaign_id = ' . $bean->db->quoted($campaign->id) . ' AND campaign_log.deleted = 0') ?: [] as $log) {
        $rows[] = suitecrm_mcp_row($log, ['campaign_id', 'target_tracker_key', 'target_id', 'target_type', 'activity_type', 'activity_date', 'related_id', 'related_type']);
        if (count($rows) >= 100) {
            break;
        }
    }
    return ['id' => $campaign->id, 'count' => count($rows), 'rows' => $rows];
}

/**
 * Invitees on a meeting or call.
 */
function suitecrm_mcp_list_invitees(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    if (!in_array($module, ['Meetings', 'Calls'], true)) {
        throw new InvalidArgumentException('Invitees exist on Meetings and Calls');
    }
    $bean = suitecrm_mcp_view_bean($module, (string) ($input['id'] ?? ''));
    $out = [];
    foreach (['users', 'contacts', 'leads'] as $link) {
        $out[$link] = [];
        if (!$bean->load_relationship($link)) {
            continue;
        }
        foreach ($bean->$link->getBeans() as $related) {
            $out[$link][] = ['id' => $related->id, 'name' => suitecrm_mcp_plain($related->name ?? $related->user_name ?? '')];
        }
    }
    return ['module' => $module, 'id' => $bean->id, 'invitees' => $out];
}

/**
 * Add a user, contact, or lead as a meeting/call invitee.
 */
function suitecrm_mcp_add_invitee(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $relatedModule = (string) ($input['related_module'] ?? '');
    if (!in_array($module, ['Meetings', 'Calls'], true)) {
        throw new InvalidArgumentException('Invitees exist on Meetings and Calls');
    }
    $map = ['Users' => 'users', 'Contacts' => 'contacts', 'Leads' => 'leads'];
    if (!isset($map[$relatedModule])) {
        throw new InvalidArgumentException('related_module must be Users, Contacts, or Leads');
    }
    $bean = suitecrm_mcp_view_bean($module, (string) ($input['id'] ?? ''));
    if (!$bean->ACLAccess('edit')) {
        throw new RuntimeException('Activity not editable', 403);
    }
    $relatedId = (string) ($input['related_id'] ?? '');
    $dryRun = !empty($input['dryRun']);
    if ($dryRun) {
        return ['dryRun' => true, 'would_invite' => ['module' => $module, 'id' => $bean->id, 'related_module' => $relatedModule, 'related_id' => $relatedId]];
    }
    if ($relatedModule === 'Users') {
        $user = BeanFactory::getBean('Users', $relatedId);
        if (empty($user) || empty($user->id)) {
            throw new RuntimeException('User not found', 404);
        }
    } else {
        suitecrm_mcp_view_bean($relatedModule, $relatedId);
    }
    if (!$bean->load_relationship($map[$relatedModule])) {
        throw new RuntimeException('Invitee relationship missing', 500);
    }
    $bean->{$map[$relatedModule]}->add($relatedId);
    return ['invited' => true, 'id' => $bean->id, 'related_id' => $relatedId];
}

/**
 * Move a meeting or call to a new start time.
 */
function suitecrm_mcp_reschedule(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    if (!in_array($module, ['Meetings', 'Calls'], true)) {
        throw new InvalidArgumentException('Reschedule works on Meetings and Calls');
    }
    $bean = suitecrm_mcp_view_bean($module, (string) ($input['id'] ?? ''));
    if (!$bean->ACLAccess('edit')) {
        throw new RuntimeException('Activity not editable', 403);
    }
    $start = (string) ($input['date_start'] ?? '');
    if ($start === '') {
        throw new InvalidArgumentException('date_start required');
    }
    $dryRun = !empty($input['dryRun']);
    if ($dryRun) {
        return ['dryRun' => true, 'would_update' => ['id' => $bean->id, 'date_start' => $start]];
    }
    $bean->date_start = $start;
    if (!empty($input['duration_hours'])) {
        $bean->duration_hours = $input['duration_hours'];
    }
    if (isset($input['duration_minutes'])) {
        $bean->duration_minutes = $input['duration_minutes'];
    }
    $bean->save();
    return ['id' => $bean->id, 'date_start' => $bean->date_start];
}

/**
 * Case thread from notes and AOP updates when those modules exist.
 */
function suitecrm_mcp_list_case_updates(array $input): array
{
    $case = suitecrm_mcp_view_bean('Cases', (string) ($input['id'] ?? ''));
    $rows = [];
    $notes = BeanFactory::newBean('Notes');
    foreach ($notes->get_full_list('date_entered', "notes.parent_type = 'Cases' AND notes.parent_id = " . $notes->db->quoted($case->id) . " AND notes.deleted = 0") ?: [] as $note) {
        if ($note->ACLAccess('view')) {
            $rows[] = ['source' => 'Notes', 'id' => $note->id, 'name' => suitecrm_mcp_plain($note->name), 'description' => suitecrm_mcp_plain($note->description ?? ''), 'date_entered' => $note->date_entered];
        }
    }
    if (!empty($GLOBALS['beanList']['AOP_Case_Updates'])) {
        $updates = BeanFactory::newBean('AOP_Case_Updates');
        if (!empty($updates)) {
            foreach ($updates->get_full_list('date_entered', 'aop_case_updates.case_id = ' . $updates->db->quoted($case->id) . ' AND aop_case_updates.deleted = 0') ?: [] as $update) {
                if ($update->ACLAccess('view')) {
                    $rows[] = ['source' => 'AOP_Case_Updates', 'id' => $update->id, 'name' => suitecrm_mcp_plain($update->name ?? ''), 'description' => suitecrm_mcp_plain($update->description ?? ''), 'date_entered' => $update->date_entered];
                }
            }
        }
    }
    return ['id' => $case->id, 'count' => count($rows), 'rows' => $rows];
}

/**
 * Recent emails this user can see.
 */
function suitecrm_mcp_list_emails(array $input): array
{
    $bean = suitecrm_mcp_bean('Emails');
    $limit = min(50, max(1, (int) ($input['limit'] ?? 20)));
    $where = "emails.deleted = 0";
    if (!empty($input['parent_type']) && !empty($input['parent_id'])) {
        $where .= ' AND emails.parent_type = ' . $bean->db->quoted((string) $input['parent_type']) . ' AND emails.parent_id = ' . $bean->db->quoted((string) $input['parent_id']);
    }
    $rows = [];
    foreach ($bean->get_full_list('date_entered DESC', $where) ?: [] as $email) {
        if (!$email->ACLAccess('view')) {
            continue;
        }
        $rows[] = suitecrm_mcp_row($email, ['name', 'status', 'type', 'from_addr', 'to_addrs', 'parent_type', 'parent_id', 'date_entered']);
        if (count($rows) >= $limit) {
            break;
        }
    }
    return ['count' => count($rows), 'rows' => $rows];
}

/**
 * Unread and recent alerts for the current user.
 */
function suitecrm_mcp_list_alerts(array $input): array
{
    $user = suitecrm_mcp_require_user();
    $bean = BeanFactory::newBean('Alerts');
    $rows = [];
    $limit = min(50, max(1, (int) ($input['limit'] ?? 20)));
    foreach ($bean->get_full_list('date_entered DESC', 'alerts.deleted = 0 AND alerts.assigned_user_id = ' . $bean->db->quoted($user->id)) ?: [] as $alert) {
        $rows[] = suitecrm_mcp_row($alert, ['name', 'description', 'is_read', 'type', 'target_module', 'url_redirect', 'date_entered']);
        if (count($rows) >= $limit) {
            break;
        }
    }
    return ['count' => count($rows), 'rows' => $rows];
}

/**
 * Mark one alert read.
 */
function suitecrm_mcp_mark_alert_read(array $input): array
{
    $user = suitecrm_mcp_require_user();
    $alert = BeanFactory::getBean('Alerts', (string) ($input['id'] ?? ''));
    if (empty($alert) || empty($alert->id) || $alert->assigned_user_id !== $user->id) {
        throw new RuntimeException('Alert not found', 404);
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_update' => ['id' => $alert->id, 'is_read' => 1]];
    }
    $alert->is_read = 1;
    $alert->save();
    return ['id' => $alert->id, 'is_read' => 1];
}

/**
 * Current user's favorites.
 */
function suitecrm_mcp_list_favorites(): array
{
    suitecrm_mcp_require_user();
    $fav = BeanFactory::newBean('Favorites');
    $rows = [];
    foreach ($fav->getCurrentUserSidebarFavorites() ?: [] as $row) {
        $rows[] = [
            'module' => $row['module_name'] ?? '',
            'record_id' => $row['id'] ?? '',
            'name' => suitecrm_mcp_plain($row['item_summary'] ?? ''),
        ];
    }
    return ['count' => count($rows), 'rows' => $rows];
}

/**
 * Star or unstar a record for the current user.
 */
function suitecrm_mcp_set_favorite(array $input): array
{
    $user = suitecrm_mcp_require_user();
    $module = (string) ($input['module'] ?? '');
    $id = (string) ($input['id'] ?? '');
    suitecrm_mcp_view_bean($module, $id);
    $on = array_key_exists('favorite', $input) ? !empty($input['favorite']) : true;
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_update' => ['module' => $module, 'id' => $id, 'favorite' => $on]];
    }
    $fav = BeanFactory::newBean('Favorites');
    $existing = $fav->getFavoriteID($module, $id);
    if ($on && empty($existing)) {
        $fav->parent_id = $id;
        $fav->parent_type = $module;
        $fav->assigned_user_id = $user->id;
        $fav->name = $module . ' ' . $id;
        $fav->save();
    } elseif (!$on && !empty($existing)) {
        $fav->deleteFavorite($existing);
    }
    return ['module' => $module, 'id' => $id, 'favorite' => $on];
}

/**
 * Security groups visible to this user.
 */
function suitecrm_mcp_list_security_groups(): array
{
    suitecrm_mcp_require_user();
    if (empty($GLOBALS['beanList']['SecurityGroups'])) {
        return ['count' => 0, 'rows' => []];
    }
    $bean = BeanFactory::newBean('SecurityGroups');
    $rows = [];
    foreach ($bean->get_full_list('name') ?: [] as $group) {
        if ($group->ACLAccess('view')) {
            $rows[] = ['id' => $group->id, 'name' => suitecrm_mcp_plain($group->name)];
        }
    }
    return ['count' => count($rows), 'rows' => $rows];
}

/**
 * Add a record to a security group.
 */
function suitecrm_mcp_add_to_security_group(array $input): array
{
    $module = (string) ($input['module'] ?? '');
    $record = suitecrm_mcp_view_bean($module, (string) ($input['id'] ?? ''));
    $group = suitecrm_mcp_view_bean('SecurityGroups', (string) ($input['group_id'] ?? ''));
    if (!$record->ACLAccess('edit')) {
        throw new RuntimeException('Record not editable', 403);
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_link' => ['module' => $module, 'id' => $record->id, 'group_id' => $group->id]];
    }
    require_once 'modules/SecurityGroups/SecurityGroup.php';
    $sg = new SecurityGroup();
    $sg->addGroupToRecord($module, $record->id, $group->id);
    return ['linked' => true, 'id' => $record->id, 'group_id' => $group->id];
}

/**
 * Create a simple tabular report: module, field list, optional filter JSON.
 */
function suitecrm_mcp_save_report(array $input): array
{
    suitecrm_mcp_require_user();
    if (!ACLController::checkAccess('AOR_Reports', 'edit', true)) {
        throw new RuntimeException('ACL denied for reports', 403);
    }
    $module = (string) ($input['module'] ?? '');
    $name = (string) ($input['name'] ?? '');
    $fields = $input['fields'] ?? ['name'];
    $relatedLink = (string) ($input['related_link'] ?? '');
    $relatedFields = $input['related_fields'] ?? [];
    suitecrm_mcp_bean($module);
    if ($name === '') {
        throw new InvalidArgumentException('name required');
    }
    if ($relatedLink !== '' && !preg_match('/^[A-Za-z0-9_]+$/', $relatedLink)) {
        throw new InvalidArgumentException('related_link is not allowed');
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_save' => ['name' => $name, 'module' => $module, 'fields' => $fields, 'related_link' => $relatedLink, 'related_fields' => $relatedFields]];
    }
    $report = !empty($input['id']) ? BeanFactory::getBean('AOR_Reports', $input['id']) : BeanFactory::newBean('AOR_Reports');
    if (!empty($input['id']) && (empty($report) || empty($report->id) || !$report->ACLAccess('edit'))) {
        throw new RuntimeException('Report not found or not editable', 404);
    }
    $report->name = $name;
    $report->report_module = $module;
    $report->assigned_user_id = $GLOBALS['current_user']->id;
    $report->save();
    $order = 0;
    foreach ((array) $fields as $field) {
        if (!is_string($field)) {
            continue;
        }
        $row = BeanFactory::newBean('AOR_Fields');
        $row->aor_report_id = $report->id;
        $row->field = $field;
        $row->label = $field;
        $row->display = 1;
        $row->field_order = $order++;
        $row->module_path = base64_encode(serialize([$module]));
        $row->save();
        if ($report->load_relationship('aor_fields')) {
            $report->aor_fields->add($row->id);
        }
    }
    if ($relatedLink !== '' && is_array($relatedFields)) {
        foreach ($relatedFields as $field) {
            if (!is_string($field)) {
                continue;
            }
            $row = BeanFactory::newBean('AOR_Fields');
            $row->aor_report_id = $report->id;
            $row->field = $field;
            $row->label = $relatedLink . '.' . $field;
            $row->display = 1;
            $row->field_order = $order++;
            $row->module_path = base64_encode(serialize([$module, $relatedLink]));
            $row->save();
            if ($report->load_relationship('aor_fields')) {
                $report->aor_fields->add($row->id);
            }
        }
    }
    return ['id' => $report->id, 'name' => $report->name, 'report_module' => $module];
}

/**
 * Admin: create or update a SuiteCRM user. Password is write-only.
 */
function suitecrm_mcp_save_user(array $input): array
{
    suitecrm_mcp_require_admin();
    $dryRun = !empty($input['dryRun']);
    $user = !empty($input['id']) ? BeanFactory::getBean('Users', $input['id']) : BeanFactory::newBean('Users');
    if (!empty($input['id']) && (empty($user) || empty($user->id))) {
        throw new RuntimeException('User not found', 404);
    }
    foreach (['user_name', 'first_name', 'last_name', 'status', 'title', 'department', 'phone_work'] as $field) {
        if (array_key_exists($field, $input)) {
            $user->$field = $input[$field];
        }
    }
    if (array_key_exists('is_admin', $input)) {
        $user->is_admin = !empty($input['is_admin']) ? 1 : 0;
    }
    if (!empty($input['email1'])) {
        $user->email1 = $input['email1'];
    }
    $preview = ['user_name' => $user->user_name, 'name' => trim($user->first_name . ' ' . $user->last_name), 'status' => $user->status];
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    $user->save();
    if (!empty($input['password'])) {
        $user->setNewPassword((string) $input['password'], 0);
    }
    $preview['id'] = $user->id;
    return ['dryRun' => false, 'saved' => $preview];
}

/**
 * Admin: list ACL roles.
 */
function suitecrm_mcp_list_roles(): array
{
    suitecrm_mcp_require_admin();
    $db = DBManagerFactory::getInstance();
    $res = $db->query('SELECT id, name, description FROM acl_roles WHERE deleted = 0 ORDER BY name');
    $rows = [];
    while ($row = $db->fetchByAssoc($res)) {
        $rows[] = $row;
    }
    return ['count' => count($rows), 'rows' => $rows];
}

/**
 * Admin: assign an ACL role to a user.
 */
function suitecrm_mcp_assign_role(array $input): array
{
    suitecrm_mcp_require_admin();
    $user = BeanFactory::getBean('Users', (string) ($input['user_id'] ?? ''));
    $role = BeanFactory::getBean('ACLRoles', (string) ($input['role_id'] ?? ''));
    if (empty($user) || empty($user->id) || empty($role) || empty($role->id)) {
        throw new RuntimeException('User or role not found', 404);
    }
    if (!empty($input['dryRun'])) {
        return ['dryRun' => true, 'would_link' => ['user_id' => $user->id, 'role_id' => $role->id]];
    }
    $user->load_relationship('aclroles');
    $user->aclroles->add($role->id);
    return ['user_id' => $user->id, 'role_id' => $role->id];
}
