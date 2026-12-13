<?php
/**
 * GET  /reset-password.php?nick=X&code=Y           -> shows a "choose new password" form
 * POST /reset-password.php (nick, code, new_password) -> validates the code, then sets it
 *
 * IMPORTANT (see lib/rpc.php / project README): NickServ SET PASSWORD has
 * no gate beyond "does this account exist" over RPC — Warden trusts whoever
 * holds the RPC token to have already verified the user. This script is
 * the ONLY place SET PASSWORD may be called from, and only ever
 * immediately after a successful CONFIRM RESETPASS in the same request.
 * Never add any other endpoint that calls SET PASSWORD.
 *
 * CONFIRM RESETPASS itself does NOT set a password (see ns_resetpass.cpp:
 * it only unsets the pending reset and, if there's a real logged-in IRC
 * User*, force-identifies that session). Over RPC there is no real User*,
 * so we must call SET PASSWORD ourselves as a second, separate RPC call.
 *
 * IMPORTANT: the reset code is single-use -- ns_resetpass.cpp calls
 * reset.Unset(nc) the instant the code check passes, BEFORE returning
 * success. So CONFIRM RESETPASS must only ever be called once per code,
 * at the same moment we're about to call SET PASSWORD (on POST). Do NOT
 * call it on the initial GET "just to validate the link" -- that would
 * burn the code and make the real POST fail with "no pending reset".
 */

require_once __DIR__ . '/../lib/rpc.php';
require_once __DIR__ . '/../lib/layout.php';

function render_form(string $nick, string $code, ?string $error = null): void
{
    $nickEsc = htmlspecialchars($nick);
    $codeEsc = htmlspecialchars($code);
    $errorHtml = $error ? '<p class="error">' . htmlspecialchars($error) . '</p>' : '';
    render_page('Reset your password', $errorHtml . <<<HTML
<form method="post" action="reset-password.php">
    <input type="hidden" name="nick" value="{$nickEsc}">
    <input type="hidden" name="code" value="{$codeEsc}">
    <label>New password: <input type="password" name="new_password" required minlength="10"></label>
    <button type="submit">Set new password</button>
</form>
HTML
    );
}

$nick = trim($_REQUEST['nick'] ?? '');
$code = trim($_REQUEST['code'] ?? '');

if ($nick === '' || $code === '') {
    http_response_code(400);
    render_page('Reset your password', '<p class="error">Missing nick or code.</p>');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Don't validate the code here -- CONFIRM RESETPASS is single-use, and
    // calling it now would burn the code before the user has even chosen a
    // new password. Just show the form; the real validation happens once,
    // atomically with the password set, on POST below.
    render_form($nick, $code);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPassword = (string)($_POST['new_password'] ?? '');
    if (strlen($newPassword) < 10) {
        render_form($nick, $code, 'Password must be at least 10 characters.');
        exit;
    }

    try {
        $confirmReply = warden_rpc_command($nick, 'NickServ', ['CONFIRM', 'RESETPASS', $nick, $code]);
    } catch (WardenRpcException $e) {
        http_response_code(400);
        render_page('Reset your password', '<p class="error">This reset link is invalid or has expired: ' . htmlspecialchars($e->getMessage()) . '</p>');
        exit;
    }

    // CRITICAL: Warden's RPC reports command-level failures (wrong code,
    // expired code) as an ordinary successful JSON-RPC result containing
    // the human-readable error text -- NOT as a JSON-RPC "error" field, so
    // the try/catch above does NOT catch a wrong/expired code. We must
    // check the actual reply text for the known success phrase before
    // ever proceeding to SET PASSWORD, or a wrong code would still let the
    // password get set. Fail closed on anything else.
    if (!warden_reply_contains($confirmReply, 'you are now identified as')) {
        http_response_code(400);
        render_page('Reset your password', '<p class="error">This reset link is invalid or has expired: ' . htmlspecialchars(implode(' ', $confirmReply)) . '</p>');
        exit;
    }

    try {
        $reply = warden_rpc_command($nick, 'NickServ', ['SET', 'PASSWORD', $newPassword]);
    } catch (WardenRpcException $e) {
        http_response_code(400);
        render_page('Reset your password', '<p class="error">Could not set new password: ' . htmlspecialchars($e->getMessage()) . '</p>');
        exit;
    }

    if (warden_reply_contains($reply, 'changed')) {
        render_page('Reset your password', '<p>Your password has been changed. You can now log in with your new password.</p>');
    } else {
        http_response_code(400);
        render_page('Reset your password', '<p class="error">Could not set new password: ' . htmlspecialchars(implode(' ', $reply)) . '</p>');
    }
    exit;
}

http_response_code(405);
render_page('Reset your password', '<p class="error">Method not allowed.</p>');
