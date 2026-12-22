<?php
/**
 * Module Loader pre-uninstall hook. Removes the MCP routes include and
 * leaves any other custom V8 routes in place.
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once __DIR__ . '/wire-routes.php';
suitecrm_mcp_uninstall_routes();
