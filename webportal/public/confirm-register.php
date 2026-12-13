<?php
/**
 * GET  /confirm-register.php?nick=X&code=Y  -> shows a Confirm button
 * POST (nick, code)       -> confirms
 *
 * Opening the link does nothing by itself: mail scanners open every link in
 * an email, and must not confirm anything on the user's behalf.
 *
 * Confirms a pending nickname registration.
 *
 * Requires the account to already exist (created via webcpanel or IRC
 * registration, NOT via this portal — warden.command's "source" parameter
 * can only ever name an EXISTING account; it cannot be used to create a
 * brand-new one). Once the account exists (even unconfirmed), calling
 * NickServ CONFIRM REGISTER as that account works over RPC because
 * CommandSource.nc gets set directly from the looked-up NickAlias, which
 * satisfies Command::Run()'s "AllowUnregistered() || nc" gate even though
 * CONFIRM REGISTER never calls AllowUnregistered(true) itself.
 */

require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/rpc.php';
require_once __DIR__ . '/../lib/layout.php';

$nick = trim($_REQUEST['nick'] ?? '');
$code = trim($_REQUEST['code'] ?? '');

if ($nick === '' || $code === '') {
    http_response_code(400);
    render_page('Confirm registration', '<p class="error">Missing nick or code.</p>');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $csrf = htmlspecialchars(csrf_token());
    $nickEsc = htmlspecialchars($nick);
    $codeEsc = htmlspecialchars($code);
    render_page('Confirm registration', <<<HTML
<p>Confirm the registration of <strong>{$nickEsc}</strong>?</p>
<form method="post" action="confirm-register.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="nick" value="{$nickEsc}">
    <input type="hidden" name="code" value="{$codeEsc}">
    <button type="submit">Confirm registration</button>
</form>
HTML
    );
    exit;
}

csrf_check();

try {
    $reply = warden_rpc_command($nick, 'NickServ', ['CONFIRM', 'REGISTER', $code]);
} catch (WardenRpcException $e) {
    http_response_code(400);
    render_page('Confirm registration', '<p class="error">Could not confirm registration: ' . htmlspecialchars($e->getMessage()) . '</p>');
    exit;
}

if (warden_reply_contains($reply, 'has been confirmed')) {
    render_page('Confirm registration', '<p>Your account has been confirmed. You can now connect and log in.</p>');
} else {
    http_response_code(400);
    render_page('Confirm registration', '<p class="error">Confirmation failed: ' . htmlspecialchars(implode(' ', $reply)) . '</p>');
}
