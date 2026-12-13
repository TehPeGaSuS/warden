<?php
/**
 * HostServ REQUEST <vhost> queues a vhost request for oper approval
 * (unless the network auto-activates requests) -- it does not set the
 * vhost immediately itself. Separate from hs_nethost (the automatic
 * account-name-based vhost module), this is for users who want a custom
 * vhost different from what hs_nethost would generate.
 */

require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/layout.php';

$nick = require_login();

$message = null;
$messageIsError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $vhost = trim($_POST['vhost'] ?? '');

    try {
        $reply = warden_rpc_command($nick, 'HostServ', ['REQUEST', $vhost]);
        $message = implode(' ', $reply);
    } catch (WardenRpcException $e) {
        $message = $e->getMessage();
        $messageIsError = true;
    }
}

// Current vhost isn't its own RPC method -- pull it out of NickServ INFO's
// "VHost: ..." line, the same source the account info table already reads.
$currentVhost = null;
try {
    $info = warden_rpc_command($nick, 'NickServ', ['INFO']);
    foreach ($info as $line) {
        if (preg_match('/^\s*VHost:\s+(.+)$/', $line, $m)) {
            $currentVhost = $m[1];
            break;
        }
    }
} catch (WardenRpcException $e) {
    // Not fatal -- just skip showing a current vhost.
}

$currentVhostHtml = $currentVhost
    ? '<table><tr><td>Current vhost</td><td>' . htmlspecialchars($currentVhost) . '</td></tr></table>'
    : '<p class="note">You do not currently have a vhost set.</p>';

$messageHtml = $message
    ? '<p class="' . ($messageIsError ? 'error' : 'success') . '">' . htmlspecialchars($message) . '</p>'
    : '';
$csrf = htmlspecialchars(csrf_token());

render_panel_page('Request a vhost', $nick, <<<HTML
{$messageHtml}
{$currentVhostHtml}
<form method="post" action="hostserv-request.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <label>Requested vhost: <input type="text" name="vhost" required></label>
    <button type="submit">Request</button>
</form>
<p>Requests may require staff approval before they take effect.</p>
HTML
);
