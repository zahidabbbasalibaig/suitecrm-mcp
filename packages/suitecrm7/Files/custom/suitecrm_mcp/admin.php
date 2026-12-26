<?php
/**
 * Admin package actions. Every call requires an admin API user.
 * SMTP and mailbox passwords are write-only: reads return password_set.
 * dryRun on writes returns the planned change and does not save.
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * Route one admin action after the admin check.
 */
function suitecrm_mcp_admin(string $action, array $input): array
{
    suitecrm_mcp_require_flag('allowAdmin');
    suitecrm_mcp_require_admin();
    $dryRun = !empty($input['dryRun']);

    return match ($action) {
        'list_email_templates' => suitecrm_mcp_list_bean('EmailTemplates', ['name', 'subject', 'type']),
        'save_email_template' => suitecrm_mcp_save_template('EmailTemplates', $input, $dryRun),
        'list_pdf_templates' => suitecrm_mcp_list_bean('AOS_PDF_Templates', ['name', 'type', 'active']),
        'save_pdf_template' => suitecrm_mcp_save_template('AOS_PDF_Templates', $input, $dryRun),
        'save_user' => suitecrm_mcp_save_user($input),
        'list_roles' => suitecrm_mcp_list_roles(),
        'assign_role' => suitecrm_mcp_assign_role($input),
        'get_smtp' => suitecrm_mcp_get_smtp(),
        'set_smtp' => suitecrm_mcp_set_smtp($input, $dryRun),
        'list_inbound_mailboxes' => suitecrm_mcp_list_mailboxes('InboundEmail'),
        'save_inbound_mailbox' => suitecrm_mcp_save_mailbox('InboundEmail', $input, $dryRun),
        'list_outbound_accounts' => suitecrm_mcp_list_mailboxes('OutboundEmailAccounts'),
        'save_outbound_account' => suitecrm_mcp_save_mailbox('OutboundEmailAccounts', $input, $dryRun),
        'list_dropdowns' => suitecrm_mcp_list_dropdowns($input),
        'save_dropdown' => suitecrm_mcp_save_dropdown($input, $dryRun),
        'set_field_label' => suitecrm_mcp_set_field_label($input, $dryRun),
        'add_field' => suitecrm_mcp_add_field($input, $dryRun),
        'get_layout' => suitecrm_mcp_get_layout($input),
        'save_layout' => suitecrm_mcp_save_layout($input, $dryRun),
        'rename_module' => suitecrm_mcp_rename_module($input, $dryRun),
        'configure_tabs' => suitecrm_mcp_configure_tabs($input, $dryRun),
        'list_workflows' => suitecrm_mcp_list_bean('AOW_WorkFlow', ['name', 'status', 'flow_module']),
        'save_workflow' => suitecrm_mcp_save_workflow($input, $dryRun),
        'list_schedulers' => suitecrm_mcp_list_bean('Schedulers', ['name', 'status', 'job', 'job_interval']),
        'save_scheduler' => suitecrm_mcp_save_scheduler($input, $dryRun),
        'list_currencies' => suitecrm_mcp_list_bean('Currencies', ['name', 'iso4217', 'conversion_rate', 'status']),
        'save_currency' => suitecrm_mcp_save_currency($input, $dryRun),
        'get_locale' => suitecrm_mcp_get_locale(),
        'set_locale' => suitecrm_mcp_set_locale($input, $dryRun),
        'get_business_hours' => suitecrm_mcp_get_business_hours(),
        'set_business_hours' => suitecrm_mcp_set_business_hours($input, $dryRun),
        default => throw new InvalidArgumentException('Unknown admin action'),
    };
}

/**
 * List a module as id plus the named fields. Used for templates, workflows, schedulers, and currencies.
 */
function suitecrm_mcp_list_bean(string $module, array $fields): array
{
    suitecrm_mcp_require_user();
    $bean = BeanFactory::newBean($module);
    $rows = [];
    foreach ($bean->get_full_list('name') ?: [] as $record) {
        if (!$record->ACLAccess('view')) {
            continue;
        }
        $rows[] = suitecrm_mcp_row($record, $fields);
    }
    return ['count' => count($rows), 'rows' => $rows];
}

/**
 * Create or update an EmailTemplates or AOS_PDF_Templates bean from an allowlisted field set.
 */
function suitecrm_mcp_save_template(string $module, array $input, bool $dryRun): array
{
    $bean = !empty($input['id']) ? BeanFactory::getBean($module, $input['id']) : BeanFactory::newBean($module);
    if (empty($bean)) {
        throw new RuntimeException('Template not found', 404);
    }
    foreach (['name', 'subject', 'type', 'body', 'body_html', 'description', 'active', 'pdfheader', 'pdffooter'] as $field) {
        if (array_key_exists($field, $input)) {
            $bean->$field = $input[$field];
        }
    }
    $preview = suitecrm_mcp_row($bean, ['name', 'subject', 'type', 'body', 'body_html', 'description', 'active']);
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    $bean->save();
    $preview['id'] = $bean->id;
    return ['dryRun' => false, 'saved' => $preview];
}

/**
 * Load SuiteCRM config.php overrides through Configurator.
 */
function suitecrm_mcp_configurator(): Configurator
{
    require_once 'modules/Configurator/Configurator.php';
    $configurator = new Configurator();
    $configurator->loadConfig();
    return $configurator;
}

/**
 * Write allowed config keys and persist them with handleOverride().
 */
function suitecrm_mcp_apply_config(array $changes): void
{
    $configurator = suitecrm_mcp_configurator();
    foreach ($changes as $key => $value) {
        $configurator->config[$key] = $value;
    }
    $configurator->handleOverride();
}

/**
 * Return the system OutboundEmailAccounts row used by default sends, or null.
 */
function suitecrm_mcp_system_outbound(): ?OutboundEmailAccounts
{
    $bean = BeanFactory::newBean('OutboundEmailAccounts');
    foreach ($bean->get_full_list('name', "outbound_email.type = 'system'") ?: [] as $record) {
        return $record;
    }
    return null;
}

/**
 * Read system SMTP settings. Password is omitted; password_set reports whether one is stored.
 */
function suitecrm_mcp_get_smtp(): array
{
    $c = suitecrm_mcp_configurator();
    $s = $c->config;
    $system = suitecrm_mcp_system_outbound();
    return [
        'mail_smtpserver' => $system->mail_smtpserver ?? ($s['mail_smtpserver'] ?? ''),
        'mail_smtpport' => $system->mail_smtpport ?? ($s['mail_smtpport'] ?? ''),
        'mail_smtpuser' => $system->mail_smtpuser ?? ($s['mail_smtpuser'] ?? ''),
        'mail_smtpauth_req' => $system->mail_smtpauth_req ?? ($s['mail_smtpauth_req'] ?? ''),
        'mail_smtpssl' => $system->mail_smtpssl ?? ($s['mail_smtpssl'] ?? ''),
        'mail_sendtype' => $system->mail_sendtype ?? ($s['mail_sendtype'] ?? ''),
        'mail_fromname' => $system->smtp_from_name ?? ($s['mail_fromname'] ?? ($s['notify_fromname'] ?? '')),
        'mail_fromaddress' => $system->smtp_from_addr ?? ($s['mail_fromaddress'] ?? ($s['notify_fromaddress'] ?? '')),
        'password_set' => !empty($system->mail_smtppass) || !empty($s['mail_smtppass']),
    ];
}

/**
 * Write SMTP config and sync the system outbound account. dryRun hides the password.
 */
function suitecrm_mcp_set_smtp(array $input, bool $dryRun): array
{
    $allowed = ['mail_smtpserver', 'mail_smtpport', 'mail_smtpuser', 'mail_smtppass', 'mail_smtpauth_req', 'mail_smtpssl', 'mail_sendtype', 'mail_fromname', 'mail_fromaddress'];
    $changes = [];
    foreach ($allowed as $key) {
        if (array_key_exists($key, $input)) {
            // dryRun must not echo the real SMTP password.
            $changes[$key] = $key === 'mail_smtppass' ? '(write-only)' : $input[$key];
        }
    }
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => $changes];
    }
    $save = [];
    foreach ($allowed as $key) {
        if (array_key_exists($key, $input)) {
            $save[$key] = $input[$key];
        }
    }
    suitecrm_mcp_apply_config($save);
    $system = suitecrm_mcp_system_outbound() ?: BeanFactory::newBean('OutboundEmailAccounts');
    $system->name = $system->name ?: 'system';
    $system->type = 'system';
    $map = [
        'mail_smtpserver' => 'mail_smtpserver',
        'mail_smtpport' => 'mail_smtpport',
        'mail_smtpuser' => 'mail_smtpuser',
        'mail_smtppass' => 'mail_smtppass',
        'mail_smtpauth_req' => 'mail_smtpauth_req',
        'mail_smtpssl' => 'mail_smtpssl',
        'mail_sendtype' => 'mail_sendtype',
        'mail_fromname' => 'smtp_from_name',
        'mail_fromaddress' => 'smtp_from_addr',
    ];
    foreach ($map as $from => $to) {
        if (array_key_exists($from, $save)) {
            $system->$to = $save[$from];
        }
    }
    $system->save();
    return ['dryRun' => false, 'saved' => suitecrm_mcp_get_smtp()];
}

/**
 * List inbound or outbound mailboxes without password values.
 */
function suitecrm_mcp_list_mailboxes(string $module): array
{
    $bean = BeanFactory::newBean($module);
    $rows = [];
    foreach ($bean->get_full_list('name') ?: [] as $record) {
        $row = suitecrm_mcp_row($record, ['name', 'status', 'server_url', 'email_user', 'mail_smtpserver', 'mail_smtpuser']);
        // Return whether a password exists. Never return the password itself.
        $row['password_set'] = !empty($record->email_password) || !empty($record->mail_smtppass);
        $rows[] = $row;
    }
    return ['count' => count($rows), 'rows' => $rows];
}

/**
 * Create or update a mailbox. Password fields stay write-only in the response.
 */
function suitecrm_mcp_save_mailbox(string $module, array $input, bool $dryRun): array
{
    $bean = !empty($input['id']) ? BeanFactory::getBean($module, $input['id']) : BeanFactory::newBean($module);
    foreach (['name', 'status', 'server_url', 'email_user', 'email_password', 'port', 'service', 'protocol', 'mail_smtpserver', 'mail_smtpport', 'mail_smtpuser', 'mail_smtppass', 'smtp_from_name', 'smtp_from_addr'] as $field) {
        if (array_key_exists($field, $input)) {
            $bean->$field = $input[$field];
        }
    }
    $preview = ['name' => $bean->name, 'status' => $bean->status ?? null, 'password' => '(write-only)'];
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    $bean->save();
    $preview['id'] = $bean->id;
    unset($preview['password']);
    $preview['password_set'] = true;
    return ['dryRun' => false, 'saved' => $preview];
}

/**
 * Return one dropdown's values, or up to 200 dropdown names.
 */
function suitecrm_mcp_list_dropdowns(array $input): array
{
    global $app_list_strings;
    $name = (string) ($input['name'] ?? '');
    if ($name !== '') {
        if (!is_safe_label_key($name) || empty($app_list_strings[$name]) || !is_array($app_list_strings[$name])) {
            throw new InvalidArgumentException('Unknown dropdown');
        }
        return ['name' => $name, 'values' => $app_list_strings[$name]];
    }
    $names = [];
    foreach ($app_list_strings as $key => $value) {
        if (is_array($value) && is_string($key)) {
            $names[] = $key;
        }
    }
    sort($names);
    return ['count' => count($names), 'names' => array_slice($names, 0, 200)];
}

/**
 * Replace a dropdown list through Studio DropDownHelper.
 */
function suitecrm_mcp_save_dropdown(array $input, bool $dryRun): array
{
    $name = (string) ($input['name'] ?? '');
    $values = $input['values'] ?? null;
    if (!is_safe_label_key($name) || !is_array($values)) {
        throw new InvalidArgumentException('Dropdown name and values required');
    }
    foreach ($values as $key => $label) {
        if ($key !== '' && !is_safe_label_key((string) $key)) {
            throw new InvalidArgumentException('Invalid dropdown key');
        }
    }
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => ['name' => $name, 'values' => $values]];
    }
    require_once 'modules/Studio/DropDowns/DropDownHelper.php';
    $params = ['dropdown_name' => $name, 'dropdown_lang' => $GLOBALS['current_language'] ?? 'en_us'];
    $i = 0;
    foreach ($values as $key => $label) {
        $params['slot_' . $i] = $i;
        $params['key_' . $i] = (string) $key;
        $params['value_' . $i] = (string) $label;
        $i++;
    }
    $helper = new DropDownHelper();
    $helper->saveDropDown($params);
    return ['dryRun' => false, 'saved' => ['name' => $name, 'values' => $values]];
}

/**
 * Write one LBL_ key into custom/modules/{module}/language/{lang}.lang.php.
 */
function suitecrm_mcp_set_field_label(array $input, bool $dryRun): array
{
    $module = (string) ($input['module'] ?? '');
    $label = (string) ($input['label'] ?? '');
    $value = (string) ($input['value'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $module) || !is_safe_label_key($label)) {
        throw new InvalidArgumentException('Invalid module or label key');
    }
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => compact('module', 'label', 'value')];
    }
    $lang = $GLOBALS['current_language'] ?? 'en_us';
    $dir = 'custom/modules/' . $module . '/language';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $file = $dir . '/' . $lang . '.lang.php';
    $mod_strings = [];
    if (file_exists($file)) {
        include $file;
    }
    $mod_strings[$label] = $value;
    $contents = "<?php\n";
    foreach ($mod_strings as $k => $v) {
        if (!is_safe_label_key((string) $k)) {
            continue;
        }
        $contents .= '$mod_strings[' . var_export((string) $k, true) . '] = ' . var_export((string) $v, true) . ";\n";
    }
    file_put_contents($file, $contents);
    return ['dryRun' => false, 'saved' => compact('module', 'label', 'value')];
}

/**
 * Add a DynamicField to a module. Field names must be lowercase identifiers.
 */
function suitecrm_mcp_add_field(array $input, bool $dryRun): array
{
    $module = (string) ($input['module'] ?? '');
    $name = (string) ($input['name'] ?? '');
    $label = (string) ($input['label'] ?? $name);
    $type = (string) ($input['type'] ?? 'varchar');
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $module) || !preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
        throw new InvalidArgumentException('Invalid module or field name');
    }
    $preview = compact('module', 'name', 'label', 'type');
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    require_once 'modules/DynamicFields/DynamicField.php';
    $bean = BeanFactory::newBean($module);
    $df = new DynamicField($module);
    $df->setup($bean);
    $df->addField($name, $label, $type);
    return ['dryRun' => false, 'saved' => $preview];
}

/**
 * Resolve custom metadata first, then core metadata, for list/edit/detail/search.
 */
function suitecrm_mcp_layout_file(string $module, string $view): array
{
    $map = [
        'detail' => 'detailviewdefs.php',
        'edit' => 'editviewdefs.php',
        'list' => 'listviewdefs.php',
        'search' => 'searchdefs.php',
    ];
    if (!isset($map[$view]) || !preg_match('/^[A-Za-z0-9_]+$/', $module)) {
        throw new InvalidArgumentException('Invalid module or view');
    }
    $custom = 'custom/modules/' . $module . '/metadata/' . $map[$view];
    $core = 'modules/' . $module . '/metadata/' . $map[$view];
    $path = file_exists($custom) ? $custom : $core;
    if (!file_exists($path)) {
        throw new InvalidArgumentException('Layout not found');
    }
    return [$path, $custom, $map[$view]];
}

/**
 * Include the layout file and return viewdefs, listViewDefs, or searchdefs.
 */
function suitecrm_mcp_get_layout(array $input): array
{
    [$path] = suitecrm_mcp_layout_file((string) ($input['module'] ?? ''), (string) ($input['view'] ?? 'detail'));
    $viewdefs = [];
    $listViewDefs = [];
    $searchdefs = [];
    include $path;
    return [
        'module' => $input['module'],
        'view' => $input['view'] ?? 'detail',
        'path' => $path,
        'viewdefs' => $viewdefs ?: null,
        'listViewDefs' => $listViewDefs ?: null,
        'searchdefs' => $searchdefs ?: null,
    ];
}

/**
 * Write a custom metadata file for one view. List views keep the module-keyed listViewDefs shape.
 */
function suitecrm_mcp_save_layout(array $input, bool $dryRun): array
{
    $module = (string) ($input['module'] ?? '');
    $view = (string) ($input['view'] ?? 'detail');
    [, $custom] = suitecrm_mcp_layout_file($module, $view);
    $layout = $input['layout'] ?? null;
    if (!is_array($layout)) {
        throw new InvalidArgumentException('layout object required');
    }
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => ['module' => $module, 'view' => $view, 'custom' => $custom]];
    }
    $dir = dirname($custom);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $var = $view === 'list' ? 'listViewDefs' : ($view === 'search' ? 'searchdefs' : 'viewdefs');
    $contents = "<?php\n\$" . $var . " = " . var_export($layout, true) . ";\n";
    if ($view === 'list') {
        $contents = "<?php\n\$listViewDefs['" . $module . "'] = " . var_export($layout, true) . ";\n";
    }
    file_put_contents($custom, $contents);
    return ['dryRun' => false, 'saved' => ['module' => $module, 'view' => $view]];
}

/**
 * Change the moduleList display label. The module key stays the same.
 */
function suitecrm_mcp_rename_module(array $input, bool $dryRun): array
{
    $module = (string) ($input['module'] ?? '');
    $label = (string) ($input['label'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $module) || $label === '') {
        throw new InvalidArgumentException('module and label required');
    }
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => compact('module', 'label')];
    }
    return suitecrm_mcp_save_dropdown(['name' => 'moduleList', 'values' => array_merge($GLOBALS['app_list_strings']['moduleList'] ?? [], [$module => $label])], false);
}

/**
 * Set the system tab order from a full module name list.
 */
function suitecrm_mcp_configure_tabs(array $input, bool $dryRun): array
{
    $tabs = $input['tabs'] ?? null;
    if (!is_array($tabs)) {
        throw new InvalidArgumentException('tabs array required');
    }
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => ['tabs' => $tabs]];
    }
    require_once 'modules/MySettings/TabController.php';
    $controller = new TabController();
    $controller->set_system_tabs($tabs);
    return ['dryRun' => false, 'saved' => ['tabs' => $tabs]];
}

/**
 * Create or update an AOW_WorkFlow bean's name, status, module, and run-on.
 */
function suitecrm_mcp_save_workflow(array $input, bool $dryRun): array
{
    $bean = !empty($input['id']) ? BeanFactory::getBean('AOW_WorkFlow', $input['id']) : BeanFactory::newBean('AOW_WorkFlow');
    foreach (['name', 'status', 'flow_module', 'flow_run_on', 'description'] as $field) {
        if (array_key_exists($field, $input)) {
            $bean->$field = $input[$field];
        }
    }
    $preview = suitecrm_mcp_row($bean, ['name', 'status', 'flow_module']);
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    $bean->save();
    $preview['id'] = $bean->id;
    return ['dryRun' => false, 'saved' => $preview];
}

/**
 * Update an existing scheduler's status or job_interval. Does not create jobs.
 */
function suitecrm_mcp_save_scheduler(array $input, bool $dryRun): array
{
    $bean = BeanFactory::getBean('Schedulers', (string) ($input['id'] ?? ''));
    if (empty($bean) || empty($bean->id)) {
        throw new RuntimeException('Scheduler not found', 404);
    }
    foreach (['status', 'job_interval'] as $field) {
        if (array_key_exists($field, $input)) {
            $bean->$field = $input[$field];
        }
    }
    $preview = suitecrm_mcp_row($bean, ['name', 'status', 'job_interval']);
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    $bean->save();
    return ['dryRun' => false, 'saved' => $preview];
}

/**
 * Create or update a Currencies bean.
 */
function suitecrm_mcp_save_currency(array $input, bool $dryRun): array
{
    $bean = !empty($input['id']) ? BeanFactory::getBean('Currencies', $input['id']) : BeanFactory::newBean('Currencies');
    foreach (['name', 'iso4217', 'symbol', 'conversion_rate', 'status'] as $field) {
        if (array_key_exists($field, $input)) {
            $bean->$field = $input[$field];
        }
    }
    $preview = suitecrm_mcp_row($bean, ['name', 'iso4217', 'conversion_rate', 'status']);
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => $preview];
    }
    $bean->save();
    $preview['id'] = $bean->id;
    return ['dryRun' => false, 'saved' => $preview];
}

/**
 * Read default language, date/time format, and currency.
 */
function suitecrm_mcp_get_locale(): array
{
    $c = suitecrm_mcp_configurator();
    return [
        'default_language' => $c->config['default_language'] ?? '',
        'datef' => $c->config['datef'] ?? '',
        'timef' => $c->config['timef'] ?? '',
        'default_currency_iso4217' => $c->config['default_currency_iso4217'] ?? '',
    ];
}

/**
 * Write allowed locale keys through Configurator.
 */
function suitecrm_mcp_set_locale(array $input, bool $dryRun): array
{
    $allowed = ['default_language', 'datef', 'timef', 'default_currency_iso4217'];
    $changes = [];
    foreach ($allowed as $key) {
        if (array_key_exists($key, $input)) {
            $changes[$key] = $input[$key];
        }
    }
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => $changes];
    }
    suitecrm_mcp_apply_config($changes);
    return ['dryRun' => false, 'saved' => suitecrm_mcp_get_locale()];
}

/**
 * Read the first AOBH_BusinessHours record, or an empty bean if none exist.
 */
function suitecrm_mcp_get_business_hours(): array
{
    $bean = BeanFactory::newBean('AOBH_BusinessHours');
    $list = $bean->get_full_list() ?: [];
    $record = $list[0] ?? $bean;
    return suitecrm_mcp_row($record, array_keys($record->field_defs ?? []));
}

/**
 * Save allowlisted business-hours fields on the current or new record.
 */
function suitecrm_mcp_set_business_hours(array $input, bool $dryRun): array
{
    $current = suitecrm_mcp_get_business_hours();
    $bean = !empty($current['id']) ? BeanFactory::getBean('AOBH_BusinessHours', $current['id']) : BeanFactory::newBean('AOBH_BusinessHours');
    foreach ($input as $field => $value) {
        if ($field === 'dryRun' || $field === 'action' || !suitecrm_mcp_allowed_field($bean, (string) $field)) {
            continue;
        }
        $bean->$field = $value;
    }
    $preview = ['id' => $bean->id];
    if ($dryRun) {
        return ['dryRun' => true, 'would_save' => $input];
    }
    $bean->save();
    return ['dryRun' => false, 'saved' => suitecrm_mcp_get_business_hours()];
}
