<?php
/**
 * Install and uninstall the V8 routes include without wiping other
 * custom routes. The include is wrapped in BEGIN/END markers so a later
 * uninstall can remove only the MCP block. Legacy inline MCP routes are
 * upgraded to the stub or stripped when foreign routes must stay.
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

const SUITECRM_MCP_ROUTES_BEGIN = '// BEGIN suitecrm-mcp';
const SUITECRM_MCP_ROUTES_END = '// END suitecrm-mcp';
const SUITECRM_MCP_ROUTES_REL = 'custom/application/Ext/Api/V8/Config/routes.php';

/**
 * Marked require block written into routes.php.
 */
function suitecrm_mcp_routes_block(): string
{
    return SUITECRM_MCP_ROUTES_BEGIN . "\nrequire_once 'custom/suitecrm_mcp/routes.php';\n" . SUITECRM_MCP_ROUTES_END;
}

/**
 * Fresh routes.php containing only the SuiteCRM entry guard and the MCP include.
 */
function suitecrm_mcp_routes_stub(): string
{
    return "<?php\nif (!defined('sugarEntry') || !sugarEntry) {\n    die('Not A Valid Entry Point');\n}\n\n" . suitecrm_mcp_routes_block() . "\n";
}

/**
 * Resolve the SuiteCRM root from an explicit path or a cwd that contains config.php.
 */
function suitecrm_mcp_crm_root(?string $root = null): string
{
    if ($root !== null && $root !== '') {
        return rtrim(str_replace('\\', '/', $root), '/');
    }
    $cwd = rtrim(str_replace('\\', '/', getcwd() ?: '.'), '/');
    if (is_file($cwd . '/config.php')) {
        return $cwd;
    }
    throw new RuntimeException('SuiteCRM root not found');
}

/**
 * Absolute path of custom/application/Ext/Api/V8/Config/routes.php.
 */
function suitecrm_mcp_routes_path(?string $root = null): string
{
    return suitecrm_mcp_crm_root($root) . '/' . SUITECRM_MCP_ROUTES_REL;
}

/**
 * True when routes.php still inlines the old MCP handlers instead of including routes.php.
 */
function suitecrm_mcp_is_legacy_routes(string $src): bool
{
    return str_contains($src, 'function suitecrm_mcp_bind_user')
        && str_contains($src, '/suitecrm-mcp/health')
        && !str_contains($src, "custom/suitecrm_mcp/routes.php");
}

/**
 * True when routes.php registers any path outside /suitecrm-mcp.
 */
function suitecrm_mcp_has_foreign_routes(string $src): bool
{
    if (!preg_match_all('/\$app->(?:get|post|put|patch|delete|any|map|group)\s*\(\s*[\'"]([^\'"]+)/', $src, $matches)) {
        return (bool) preg_match('/\$app->/', $src);
    }
    foreach ($matches[1] as $path) {
        if (!str_starts_with($path, '/suitecrm-mcp')) {
            return true;
        }
    }
    return false;
}

/**
 * Remove a braced block starting at start, tracking nested braces.
 */
function suitecrm_mcp_strip_braced_block(string $src, int $start): string
{
    $brace = strpos($src, '{', $start);
    if ($brace === false) {
        return $src;
    }
    $depth = 0;
    $len = strlen($src);
    for ($i = $brace; $i < $len; $i++) {
        if ($src[$i] === '{') {
            $depth++;
        } elseif ($src[$i] === '}') {
            $depth--;
            if ($depth === 0) {
                return substr($src, 0, $start) . substr($src, $i + 1);
            }
        }
    }
    return $src;
}

/**
 * Remove a function, including a surrounding function_exists wrapper.
 */
function suitecrm_mcp_strip_function(string $src, string $name): string
{
    $wrapper = "if (!function_exists('" . $name . "'))";
    $wrapAt = strpos($src, $wrapper);
    if ($wrapAt !== false) {
        return suitecrm_mcp_strip_braced_block($src, $wrapAt);
    }
    $wrapper = 'if (!function_exists("' . $name . '"))';
    $wrapAt = strpos($src, $wrapper);
    if ($wrapAt !== false) {
        return suitecrm_mcp_strip_braced_block($src, $wrapAt);
    }
    $start = strpos($src, 'function ' . $name);
    if ($start === false) {
        return $src;
    }
    return suitecrm_mcp_strip_braced_block($src, $start);
}

/**
 * Remove the old inline MCP require, bind helper, and health/run routes.
 */
function suitecrm_mcp_strip_legacy_routes(string $src): string
{
    $src = preg_replace("/require_once\\s+['\"]custom\\/suitecrm_mcp\\/dispatch\\.php['\"];\\s*/", '', $src) ?? $src;
    $src = suitecrm_mcp_strip_function($src, 'suitecrm_mcp_bind_user');
    $src = preg_replace('/\$app->get\(\s*[\'"]\/suitecrm-mcp\/health[\'"][\s\S]*?\}\);/', '', $src) ?? $src;
    $src = preg_replace('/\$app->post\(\s*[\'"]\/suitecrm-mcp\/run[\'"][\s\S]*?\}\);/', '', $src) ?? $src;
    $src = preg_replace('/\n<\?php\s*/', "\n", $src) ?? $src;
    return $src;
}

/**
 * True when routes.php is empty or only the MCP stub/block remains.
 */
function suitecrm_mcp_routes_are_ours_only(string $src): bool
{
    $trimmed = trim($src);
    if ($trimmed === '' || $trimmed === trim(suitecrm_mcp_routes_stub())) {
        return true;
    }
    $withoutGuard = preg_replace('/^<\?php\s*/', '', $trimmed) ?? $trimmed;
    $withoutGuard = preg_replace('/if\s*\(\s*!defined\(\s*[\'"]sugarEntry[\'"]\s*\)\s*\|\|\s*!sugarEntry\s*\)\s*\{\s*die\(\s*[\'"]Not A Valid Entry Point[\'"]\s*\);\s*\}/', '', $withoutGuard) ?? $withoutGuard;
    $withoutGuard = preg_replace('/\/\/ BEGIN suitecrm-mcp.*?\/\/ END suitecrm-mcp/s', '', $withoutGuard) ?? $withoutGuard;
    return trim($withoutGuard) === '';
}

/**
 * Create, upgrade, or append the MCP include. Existing foreign routes are kept. Reinstall is idempotent.
 */
function suitecrm_mcp_install_routes(?string $root = null): void
{
    $file = suitecrm_mcp_routes_path($root);
    $dir = dirname($file);
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Could not create ' . $dir);
    }
    if (!is_file($file)) {
        file_put_contents($file, suitecrm_mcp_routes_stub());
        return;
    }
    $src = (string) file_get_contents($file);
    // Old packages inlined MCP handlers. Replace an MCP-only file; strip the inline
    // block when other custom routes must stay.
    if (suitecrm_mcp_is_legacy_routes($src)) {
        if (!suitecrm_mcp_has_foreign_routes($src)) {
            file_put_contents($file, suitecrm_mcp_routes_stub());
            return;
        }
        $src = suitecrm_mcp_strip_legacy_routes($src);
    }
    if (str_contains($src, SUITECRM_MCP_ROUTES_BEGIN) || str_contains($src, "custom/suitecrm_mcp/routes.php")) {
        file_put_contents($file, $src);
        return;
    }
    file_put_contents($file, rtrim($src) . "\n\n" . suitecrm_mcp_routes_block() . "\n");
}

/**
 * Remove the MCP include. Delete routes.php only when nothing else remains. Foreign routes stay.
 */
function suitecrm_mcp_uninstall_routes(?string $root = null): void
{
    $file = suitecrm_mcp_routes_path($root);
    if (!is_file($file)) {
        return;
    }
    $src = (string) file_get_contents($file);
    $src = preg_replace('/\n*' . preg_quote(SUITECRM_MCP_ROUTES_BEGIN, '/') . '.*?' . preg_quote(SUITECRM_MCP_ROUTES_END, '/') . '\n*/s', "\n", $src) ?? $src;
    if (suitecrm_mcp_is_legacy_routes($src) && !suitecrm_mcp_has_foreign_routes($src)) {
        unlink($file);
        return;
    }
    if (suitecrm_mcp_is_legacy_routes($src)) {
        $src = suitecrm_mcp_strip_legacy_routes($src);
    }
    if (suitecrm_mcp_routes_are_ours_only($src)) {
        unlink($file);
        return;
    }
    file_put_contents($file, rtrim($src) . "\n");
}
