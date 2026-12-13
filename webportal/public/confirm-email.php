<?php
/**
 * GET  /confirm-email.php?nick=X&code=Y  -> shows a Confirm button
 * POST (nick, code)       -> confirms
 *
 * Opening the link does nothing by itself: mail scanners open every link in
 * an email, and must not confirm anything on the user's behalf.
 *
 * Confirms a pending email address change (NickServ SET EMAIL). Same RPC
 * pattern as confirm-register: source = the existing account's nick,
 * which is enough for Command::Run()'s gate even though CONFIRM EMAIL
 * never calls AllowUnregistered(true) itself. Unlike CONFIRM RESETPASS,
 * this command fully applies the change itself (nc->email = nse->email),
 * so it's a genuine single-step confirmation, no follow-up call needed.
 */

require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/rpc.php';
require_once __DIR__ . '/../lib/layout.php';

$nick = trim($_REQUEST['nick'] ?? '');
$code = trim($_REQUEST['code'] ?? '');

if ($nick === '' || $code === '') {
    http_response_code(400);
    render_page('Confirm email change', '<p class="error">Missing nick or code.</p>');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $csrf = htmlspecialchars(csrf_token());
    $nickEsc = htmlspecialchars($nick);
    $codeEsc = htmlspecialchars($code);
    render_page('Confirm email change', <<<HTML
<p>Confirm the new email address for <strong>{$nickEsc}</strong>?</p>
<form method="post" action="confirm-email.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="nick" value="{$nickEsc}">
    <input type="hidden" name="code" value="{$codeEsc}">
    <button type="submit">Confirm email address</button>
</form>
HTML
    );
    exit;
}

csrf_check();

try {
    $reply = warden_rpc_command($nick, 'NickServ', ['CONFIRM', 'EMAIL', $code]);
} catch (WardenRpcException $e) {
    http_response_code(400);
    render_page('Confirm email change', '<p class="error">Could not confirm email change: ' . htmlspecialchars($e->getMessage()) . '</p>');
    exit;
}

if (warden_reply_contains($reply, 'confirmed') || warden_reply_contains($reply, 'changed')) {
    render_page('Confirm email change', '<p>Your new email address has been confirmed.</p>');
} else {
    http_response_code(400);
    render_page('Confirm email change', '<p class="error">Confirmation failed: ' . htmlspecialchars(implode(' ', $reply)) . '</p>');
}
