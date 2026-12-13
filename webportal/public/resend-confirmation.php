<?php
/**
 * POST /resend-confirmation.php (nick)
 *
 * Re-sends the registration confirmation email. Works over RPC with
 * source = nick: CommandNSResend requires either the "nickserv/resend"
 * oper permission to specify someone else's nick, or (our case) falls
 * back to `nick = source.GetAccount()->display`, which resolves fine
 * since source.nc is set from the looked-up account. See ns_register.cpp.
 */

require_once __DIR__ . '/../lib/rpc.php';
require_once __DIR__ . '/../lib/layout.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    render_page('Resend confirmation email', <<<HTML
<form method="post" action="resend-confirmation.php">
    <label>Nickname: <input type="text" name="nick" required></label>
    <button type="submit">Resend confirmation email</button>
</form>
HTML
    );
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    render_page('Resend confirmation email', '<p class="error">Method not allowed.</p>');
    exit;
}

$nick = trim($_POST['nick'] ?? '');

if ($nick === '') {
    http_response_code(400);
    render_page('Resend confirmation email', '<p class="error">Missing nick.</p>');
    exit;
}

try {
    warden_rpc_command($nick, 'NickServ', ['RESEND']);
} catch (WardenRpcException $e) {
    // Fall through to the generic message below either way, so this
    // endpoint can't be used to enumerate which nicks exist.
}

render_page('Resend confirmation email', '<p>If that nickname exists and has a pending confirmation, a new confirmation email has been sent.</p>');
