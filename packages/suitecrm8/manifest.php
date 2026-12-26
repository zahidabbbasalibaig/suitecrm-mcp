<?php
/**
 * Module Loader manifest for SuiteCRM 8 (legacy loader). post_execute wires
 * V8 routes. Files listed here must stay in sync with packages/php.
 */
$manifest = [
    'acceptable_sugar_versions' => [
        'regex_matches' => ['8\\..*', '7\\..*'],
    ],
    'acceptable_sugar_flavors' => ['CE', 'PRO', 'CORP', 'ENT', 'ULT'],
    'readme' => 'Install into SuiteCRM 8 Admin > Module Loader (legacy). Existing custom V8 routes.php is kept; MCP routes are appended.',
    'key' => 'suitecrmmcp',
    'author' => 'SuiteCRM MCP',
    'description' => 'Job, query, and admin endpoints for the SuiteCRM MCP server on SuiteCRM 8.',
    'icon' => '',
    'is_uninstallable' => true,
    'name' => 'SuiteCRM MCP',
    'published_date' => '2026-12-22',
    'type' => 'module',
    'version' => '1.2.0',
    'remove_tables' => 'prompt',
];

$installdefs = [
    'id' => 'suitecrmmcp',
    'copy' => [
        ['from' => '<basepath>/Files/custom/suitecrm_mcp/bootstrap.php', 'to' => 'custom/suitecrm_mcp/bootstrap.php'],
        ['from' => '<basepath>/Files/custom/suitecrm_mcp/query.php', 'to' => 'custom/suitecrm_mcp/query.php'],
        ['from' => '<basepath>/Files/custom/suitecrm_mcp/jobs.php', 'to' => 'custom/suitecrm_mcp/jobs.php'],
        ['from' => '<basepath>/Files/custom/suitecrm_mcp/admin.php', 'to' => 'custom/suitecrm_mcp/admin.php'],
        ['from' => '<basepath>/Files/custom/suitecrm_mcp/pdf.php', 'to' => 'custom/suitecrm_mcp/pdf.php'],
        ['from' => '<basepath>/Files/custom/suitecrm_mcp/mail.php', 'to' => 'custom/suitecrm_mcp/mail.php'],
        ['from' => '<basepath>/Files/custom/suitecrm_mcp/files.php', 'to' => 'custom/suitecrm_mcp/files.php'],
        ['from' => '<basepath>/Files/custom/suitecrm_mcp/ops.php', 'to' => 'custom/suitecrm_mcp/ops.php'],
        ['from' => '<basepath>/Files/custom/suitecrm_mcp/more.php', 'to' => 'custom/suitecrm_mcp/more.php'],
        ['from' => '<basepath>/Files/custom/suitecrm_mcp/dispatch.php', 'to' => 'custom/suitecrm_mcp/dispatch.php'],
        ['from' => '<basepath>/Files/custom/suitecrm_mcp/routes.php', 'to' => 'custom/suitecrm_mcp/routes.php'],
        ['from' => '<basepath>/Files/custom/suitecrm_mcp/flags.json', 'to' => 'custom/suitecrm_mcp/flags.json'],
    ],
    'post_execute' => [
        '<basepath>/scripts/post_execute.php',
    ],
    'pre_uninstall' => [
        '<basepath>/scripts/pre_uninstall.php',
    ],
];
