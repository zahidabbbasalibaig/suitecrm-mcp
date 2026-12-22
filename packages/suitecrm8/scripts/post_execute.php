<?php
/**
 * Module Loader post-install hook. Wires the MCP routes include into
 * the CRM's custom V8 routes.php.
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once __DIR__ . '/wire-routes.php';
suitecrm_mcp_install_routes();
