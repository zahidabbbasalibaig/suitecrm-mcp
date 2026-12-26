<?php
/**
 * Custom V8 routes included from custom/application/Ext/Api/V8/Config/routes.php.
 * Health has no CRM-user check so the MCP can detect the package. SuiteCRM 8
 * V8 still requires an OAuth Authorization header on /custom routes. POST /run binds
 * the OAuth token's assigned user, then runs the action dispatcher.
 */
if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/suitecrm_mcp/dispatch.php';

if (!function_exists('suitecrm_mcp_bind_user')) {
    /**
     * Resolve the OAuth access token to an enabled Users bean and set $current_user.
     * SuiteCRM 7 stores the token string in oauth_access_token_id.
     */
    function suitecrm_mcp_bind_user($request): void
    {
        $tokenId = $request->getAttribute('oauth_access_token_id');
        if (empty($tokenId)) {
            throw new RuntimeException('Authentication required', 401);
        }
        $token = BeanFactory::newBean('OAuth2Tokens');
        $token->retrieve_by_string_fields(['access_token' => $tokenId]);
        $user = BeanFactory::getBean('Users', $token->assigned_user_id);
        if (empty($user) || empty($user->id) || !$user->isEnabled()) {
            throw new RuntimeException('Authentication required', 401);
        }
        $GLOBALS['current_user'] = $user;
    }
}

// Health skips the package user bind. SuiteCRM 7 may allow this without a token;
// SuiteCRM 8 V8 ResourceServerMiddleware still requires Authorization.
$app->get('/suitecrm-mcp/health', function ($request, $response) {
    return suitecrm_mcp_json($response, suitecrm_mcp_health());
});

// Every action runs as the OAuth user, so SuiteCRM ACL still applies.
$app->post('/suitecrm-mcp/run', function ($request, $response) {
    try {
        suitecrm_mcp_bind_user($request);
    } catch (RuntimeException $e) {
        return suitecrm_mcp_json($response, ['error' => $e->getMessage()], 401);
    }
    $raw = (string) $request->getBody();
    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        return suitecrm_mcp_json($response, ['error' => 'JSON object required'], 400);
    }
    try {
        $result = suitecrm_mcp_dispatch($payload);
        return suitecrm_mcp_json($response, $result);
    } catch (InvalidArgumentException $e) {
        return suitecrm_mcp_json($response, ['error' => $e->getMessage()], 400);
    } catch (RuntimeException $e) {
        $code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 400;
        return suitecrm_mcp_json($response, ['error' => $e->getMessage()], $code);
    }
});
