<?php
/**
 * POST /request-reset.php  (nick, email)
 *
 * Triggers NickServ's password reset email. Works over RPC with an EMPTY
 * source, because RESETPASS takes the target nick as an explicit command
 * parameter (unlike REGISTER, which has no nickname parameter at all) and
 * calls AllowUnregistered(true) itself. See ns_resetpass.cpp.
 */

require_once __DIR__ . '/../lib/rpc.php';
require_once __DIR__ . '/../lib/layout.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    render_page('Forgot your password?', <<<HTML
<form method="post" action="request-reset.php">
    <label>Nickname: <input type="text" name="nick" required></label>
    <label>Email on file: <input type="email" name="email" required></label>
    <button type="submit">Send reset email</button>
</form>
HTML
    );
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    render_page('Forgot your password?', '<p class="error">Method not allowed.</p>');
    exit;
}

$nick = trim($_POST['nick'] ?? '');
$email = trim($_POST['email'] ?? '');

if ($nick === '' || $email === '') {
    http_response_code(400);
    render_page('Forgot your password?', '<p class="error">Missing nick or email.</p>');
    exit;
}

try {
    warden_rpc_command('', 'NickServ', ['RESETPASS', $nick, $email]);
} catch (WardenRpcException $e) {
    // Fall through to the generic message below either way.
}

// Always show a generic success message regardless of what Warden actually
// did (nick not found / email mismatch), so this endpoint can't be used to
// enumerate which nicks exist or which email is on file for an account.
render_page('Forgot your password?', '<p>If that nickname and email match an account on file, a password reset email has been sent.</p>');
