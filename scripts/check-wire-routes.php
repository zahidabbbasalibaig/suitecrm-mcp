<?php
/**
 * Self-check for wire-routes.php. Uses a temp CRM tree and fails if install
 * or uninstall drops foreign routes or duplicates the MCP include.
 */
define('sugarEntry', true);
require_once __DIR__ . '/../packages/php/wire-routes.php';

function fail(string $message): void
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

$root = sys_get_temp_dir() . '/suitecrm-mcp-wire-' . bin2hex(random_bytes(4));
$file = $root . '/custom/application/Ext/Api/V8/Config/routes.php';
mkdir(dirname($file), 0755, true);

suitecrm_mcp_install_routes($root);
$stub = (string) file_get_contents($file);
if (!str_contains($stub, "custom/suitecrm_mcp/routes.php")) {
    fail('missing routes file should get the MCP stub');
}

$foreign = "<?php\n\$app->get('/acme/ping', function () {});\n";
file_put_contents($file, $foreign);
suitecrm_mcp_install_routes($root);
$merged = (string) file_get_contents($file);
if (!str_contains($merged, "/acme/ping") || !str_contains($merged, "custom/suitecrm_mcp/routes.php")) {
    fail('existing custom routes must be kept and MCP routes appended');
}
suitecrm_mcp_install_routes($root);
$again = (string) file_get_contents($file);
if (substr_count($again, "custom/suitecrm_mcp/routes.php") !== 1) {
    fail('reinstall must not duplicate the MCP require');
}

$legacy = (string) file_get_contents(__DIR__ . '/../packages/php/routes.php');
file_put_contents($file, $legacy);
suitecrm_mcp_install_routes($root);
$upgraded = (string) file_get_contents($file);
if (!str_contains($upgraded, "custom/suitecrm_mcp/routes.php") || str_contains($upgraded, 'function suitecrm_mcp_bind_user')) {
    fail('legacy MCP-only routes.php should be replaced with the stub');
}

file_put_contents($file, $foreign . "\n" . $legacy);
suitecrm_mcp_install_routes($root);
$mixed = (string) file_get_contents($file);
if (!str_contains($mixed, '/acme/ping') || !str_contains($mixed, "custom/suitecrm_mcp/routes.php") || str_contains($mixed, '/suitecrm-mcp/health')) {
    fail('mixed custom routes must keep foreign routes and drop the old inline MCP block');
}
if (substr_count($mixed, '<?php') !== 1) {
    fail('mixed routes.php must keep a single opening PHP tag');
}
$lint = [];
exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file), $lint, $lintCode);
if ($lintCode !== 0) {
    fail('mixed routes.php must remain valid PHP: ' . implode(' ', $lint));
}

suitecrm_mcp_uninstall_routes($root);
$after = (string) file_get_contents($file);
if (!str_contains($after, '/acme/ping') || str_contains($after, "custom/suitecrm_mcp/routes.php")) {
    fail('uninstall must leave foreign routes and remove the MCP require');
}

file_put_contents($file, suitecrm_mcp_routes_stub());
suitecrm_mcp_uninstall_routes($root);
if (is_file($file)) {
    fail('uninstall should remove a routes.php that only contained the MCP stub');
}

fwrite(STDOUT, "wire-routes checks passed\n");
