<?php
/**
 * Copy the SuiteCRM 7 package files into this CRM custom/ tree.
 * Prefer Admin > Module Loader with packages/suitecrm7.zip when a browser install is available.
 */
$src = realpath(__DIR__ . '/../packages/php');
$crmRoot = null;
$hint = $argv[1] ?? getenv('SUITECRM_ROOT') ?: '';
if (is_string($hint) && $hint !== '') {
    $resolved = realpath($hint);
    if ($resolved && file_exists($resolved . '/config.php')) {
        $crmRoot = $resolved;
    }
} else {
    foreach ([__DIR__ . '/../../SuiteCRM', __DIR__ . '/../../'] as $candidate) {
        $resolved = realpath($candidate);
        if ($resolved && file_exists($resolved . '/config.php')) {
            $crmRoot = $resolved;
            break;
        }
    }
}
if ($crmRoot === null || $src === false) {
    fwrite(STDERR, "CRM or package source missing\n");
    exit(1);
}
$destPhp = $crmRoot . '/custom/suitecrm_mcp';
if (!is_dir($destPhp) && !mkdir($destPhp, 0755, true) && !is_dir($destPhp)) {
    fwrite(STDERR, "Could not create $destPhp\n");
    exit(1);
}
// Copy every package PHP file. files.php is required for note attachments.
foreach (['bootstrap.php', 'query.php', 'jobs.php', 'admin.php', 'pdf.php', 'mail.php', 'files.php', 'ops.php', 'more.php', 'dispatch.php', 'routes.php', 'flags.json'] as $file) {
    copy($src . '/' . $file, $destPhp . '/' . $file);
}
$configFile = realpath(__DIR__ . '/../server/config.json');
if ($configFile) {
    $cfg = json_decode((string) file_get_contents($configFile), true);
    if (is_array($cfg)) {
        $flags = [];
        foreach (['allowRead', 'allowCreate', 'allowUpdate', 'allowDelete', 'allowAdmin', 'allowSend'] as $key) {
            $flags[$key] = !empty($cfg[$key]);
        }
        file_put_contents($destPhp . '/flags.json', json_encode($flags, JSON_PRETTY_PRINT) . "\n");
    }
}
if (!defined('sugarEntry')) {
    define('sugarEntry', true);
}
require_once $src . '/wire-routes.php';
suitecrm_mcp_install_routes($crmRoot);
fwrite(STDOUT, "Installed SuiteCRM MCP package files into custom/.\n");
