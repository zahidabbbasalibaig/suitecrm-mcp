<?php
/**
 * Local-only SuiteCRM OAuth + mcp_api setup.
 * Writes secrets to suitecrm-mcp/server/.env. Does not print passwords.
 */
$envFile = realpath(__DIR__ . '/../server') . DIRECTORY_SEPARATOR . '.env';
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
if ($crmRoot === null) {
    fwrite(STDERR, "Could not find SuiteCRM config.php. Pass the CRM folder, or set SUITECRM_ROOT. Live CRM: skip this script and fill server/.env.\n");
    exit(1);
}

chdir($crmRoot);
$_SERVER['PHP_SELF'] = 'setup-local.php';
$_SERVER['SCRIPT_NAME'] = 'setup-local.php';
if (!defined('sugarEntry')) {
    define('sugarEntry', true);
}
require_once $crmRoot . '/include/entryPoint.php';

$php = PHP_BINARY;
$keyDir = $crmRoot . '/Api/V8/OAuth2';
if (!is_dir($keyDir)) {
    mkdir($keyDir, 0755, true);
}
if (!file_exists($keyDir . '/private.key') || !file_exists($keyDir . '/public.key')) {
    $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $wrote = false;
    if ($res !== false && openssl_pkey_export($res, $private)) {
        $details = openssl_pkey_get_details($res);
        if (!empty($details['key'])) {
            file_put_contents($keyDir . '/private.key', $private);
            file_put_contents($keyDir . '/public.key', $details['key']);
            $wrote = true;
        }
    }
    if (!$wrote) {
        $openssl = 'C:\\wamp64\\bin\\apache\\apache2.4.65\\bin\\openssl.exe';
        if (!file_exists($openssl)) {
            fwrite(STDERR, "Could not generate OAuth keys. Install OpenSSL or set OPENSSL_CONF.\n");
            exit(1);
        }
        $priv = $keyDir . DIRECTORY_SEPARATOR . 'private.key';
        $pub = $keyDir . DIRECTORY_SEPARATOR . 'public.key';
        exec('"' . $openssl . '" genrsa -out "' . $priv . '" 2048', $out, $code);
        if ($code !== 0) {
            fwrite(STDERR, "openssl genrsa failed\n");
            exit(1);
        }
        exec('"' . $openssl . '" rsa -in "' . $priv . '" -pubout -out "' . $pub . '"', $out, $code);
        if ($code !== 0) {
            fwrite(STDERR, "openssl rsa failed\n");
            exit(1);
        }
    }
}

global $current_user;
$current_user = BeanFactory::getBean('Users', '1');

$clientSecret = bin2hex(random_bytes(24));
$client = BeanFactory::newBean('OAuth2Clients');
$existingClient = $client->retrieve_by_string_fields(['name' => 'SuiteCRM MCP']);
if (!empty($existingClient->id)) {
    $client = $existingClient;
}
$client->name = 'SuiteCRM MCP';
$client->secret = hash('sha256', $clientSecret);
$client->is_confidential = 1;
$client->redirect_url = 'http://localhost';
// Password grant is required so each MCP user logs in as their own CRM user.
$client->allowed_grant_type = 'password';
$client->duration_value = 1;
$client->duration_amount = 1;
$client->duration_unit = 'hour';
$client->assigned_user_id = '1';
$client->save();

$password = bin2hex(random_bytes(12));
$user = BeanFactory::newBean('Users');
$existing = $user->retrieve_by_string_fields(['user_name' => 'mcp_api']);
if (!empty($existing->id)) {
    $user = $existing;
} else {
    $user->user_name = 'mcp_api';
    $user->first_name = 'MCP';
    $user->last_name = 'API';
    $user->status = 'Active';
}
$user->email1 = 'mcp.api@example.com';
$user->status = 'Active';
$user->employee_status = 'Active';
// New mcp_api users are not admins. An existing user keeps its current is_admin flag.
if (empty($existing->id)) {
    $user->is_admin = 0;
}
$user->save();
$user->setNewPassword($password, 0);

$bearer = bin2hex(random_bytes(24));
$site = rtrim($sugar_config['site_url'] ?? 'http://localhost/SuiteCRM-7.15.3/SuiteCRM', '/');

$env = <<<ENV
SUITECRM_URL={$site}
SUITECRM_SERIES=7
SUITECRM_CLIENT_ID={$client->id}
SUITECRM_CLIENT_SECRET={$clientSecret}
SUITECRM_USERNAME=mcp_api
SUITECRM_PASSWORD={$password}
MCP_BEARER_TOKEN={$bearer}
MCP_HOST=127.0.0.1
MCP_PORT=3100

ENV;
file_put_contents($envFile, $env);
fwrite(STDOUT, "Wrote server/.env. OAuth client id {$client->id}. User mcp_api is ready.\n");
