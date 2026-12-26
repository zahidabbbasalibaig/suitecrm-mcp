<?php
/**
 * Shared package helpers: JSON responses, current-user checks, module
 * allowlisting, and field filtering. Query, jobs, PDF, mail, files, and
 * admin all go through these so the same ACL and secret rules apply.
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

/**
 * Write a JSON body and Content-Type on a Slim response.
 */
function suitecrm_mcp_json($response, array $payload, int $status = 200)
{
    $response->getBody()->write(json_encode($payload));
    return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
}

/**
 * Package health payload. series is 8 when $suitecrm_version starts with 8.
 * SuiteCRM 8 V8 wraps /custom in OAuth middleware, so this route still needs
 * Authorization there. The MCP calls it after login.
 */
function suitecrm_mcp_health(): array
{
    global $suitecrm_version, $sugar_version;
    if (empty($suitecrm_version) && is_file('suitecrm_version.php')) {
        require 'suitecrm_version.php';
    }
    return [
        'ok' => true,
        'package' => 'suitecrm-mcp',
        'version' => '1.2.1',
        'suitecrm_version' => $suitecrm_version ?? $sugar_version ?? null,
        'series' => !empty($suitecrm_version) && str_starts_with((string) $suitecrm_version, '8') ? 8 : 7,
    ];
}

/**
 * Throw 401 unless the OAuth-bound current_user is set.
 */
function suitecrm_mcp_require_user(): User
{
    global $current_user;
    if (empty($current_user) || empty($current_user->id)) {
        throw new RuntimeException('Authentication required', 401);
    }
    return $current_user;
}

/**
 * Throw 403 unless the current user is a SuiteCRM admin. Used by every admin action.
 */
function suitecrm_mcp_require_admin(): void
{
    $user = suitecrm_mcp_require_user();
    if (empty($user->is_admin)) {
        throw new RuntimeException('Admin API user required', 403);
    }
}

/**
 * Package flags. Missing file keeps delete, admin, and send off.
 */
function suitecrm_mcp_flags(): array
{
    $defaults = [
        'allowRead' => true,
        'allowCreate' => true,
        'allowUpdate' => true,
        'allowDelete' => false,
        'allowAdmin' => false,
        'allowSend' => false,
    ];
    $path = 'custom/suitecrm_mcp/flags.json';
    if (!is_file($path)) {
        return $defaults;
    }
    $got = json_decode((string) file_get_contents($path), true);
    if (!is_array($got)) {
        return $defaults;
    }
    foreach ($defaults as $key => $fallback) {
        $defaults[$key] = array_key_exists($key, $got) ? !empty($got[$key]) : $fallback;
    }
    return $defaults;
}

/** Throw 403 when a package flag is off. Direct /run calls cannot skip this. */
function suitecrm_mcp_require_flag(string $name): void
{
    $flags = suitecrm_mcp_flags();
    if (empty($flags[$name])) {
        throw new RuntimeException(ucfirst(substr($name, 5)) . ' is disabled.', 403);
    }
}

/**
 * Admin and identity modules that package queries must not touch. Users is handled separately in allowed_field.
 */
function suitecrm_mcp_blocked_modules(): array
{
    return [
        'Administration', 'ACL', 'ACLActions', 'ACLRoles', 'Configurator',
        'OAuth2Clients', 'OAuth2Tokens', 'OAuthKeys', 'OAuthTokens',
        'UpgradeWizard', 'ModuleBuilder', 'Studio', 'Dropdown', 'DynamicFields',
        'SchedulersJobs', 'Trackers', 'UserPreferences', 'EAPM',
    ];
}

/**
 * True when a field or report column name looks like a password, hash, secret, token, or SMTP value.
 */
function suitecrm_mcp_sensitive_name(string $name): bool
{
    return (bool) preg_match('/pass|hash|secret|token|smtp/i', $name);
}

/**
 * Drop unknown, sensitive, and most Users fields. id is always allowed.
 */
function suitecrm_mcp_allowed_field(SugarBean $bean, string $field): bool
{
    if ($field === 'id') {
        return true;
    }
    if (empty($bean->field_defs[$field])) {
        return false;
    }
    $def = $bean->field_defs[$field];
    if (!empty($def['sensitive']) || suitecrm_mcp_sensitive_name($field)) {
        return false;
    }
    if (($bean->module_dir === 'Users' || $bean->module_name === 'Users')
        && !in_array($field, ['id', 'user_name', 'first_name', 'last_name', 'name'], true)
    ) {
        return false;
    }
    return true;
}

/**
 * Load a bean after validating the module name, blocked list, and list ACL. Users skips the list ACL check.
 */
function suitecrm_mcp_bean(string $module): SugarBean
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $module)) {
        throw new InvalidArgumentException('Invalid module name');
    }
    if (in_array($module, suitecrm_mcp_blocked_modules(), true)) {
        throw new InvalidArgumentException('Module is blocked');
    }
    // Users skips list ACL so id/name lookups still work. Passwords stay blocked by allowed_field.
    if (!ACLController::checkAccess($module, 'list', true) && $module !== 'Users') {
        throw new RuntimeException('ACL denied for module ' . $module, 403);
    }
    $bean = BeanFactory::newBean($module);
    if (empty($bean)) {
        throw new InvalidArgumentException('Unknown module');
    }
    return $bean;
}

/**
 * Copy id plus allowlisted fields from a bean into a JSON-safe row.
 */
function suitecrm_mcp_row(SugarBean $bean, array $fields): array
{
    $row = ['id' => $bean->id];
    foreach ($fields as $field) {
        if ($field === 'id' || !suitecrm_mcp_allowed_field($bean, $field)) {
            continue;
        }
        $row[$field] = $bean->$field ?? null;
    }
    return $row;
}
