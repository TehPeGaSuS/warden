<?php
/**
 * NickServ SET <option> personal toggles. Same RPC-only limitation as
 * channel-settings.php: no RPC method returns these as real booleans, so
 * we parse them out of NickServ INFO's "Options: X, Y, Z" line (built
 * from each module's InfoFormatter::AddOption() call -- see
 * modules/nickserv/ns_set_op.cpp, ns_set_keepmodes.cpp, ns_set_protect.cpp,
 * ns_list.cpp), whose wording does not always match either the SET
 * command word OR webcpanel's own hardcoded UI label. Verified against a
 * live webcpanel instance for the exact wording to match.
 *
 * SET MESSAGE and SET GREET are deliberately not exposed here: MESSAGE is
 * commented out (disabled) in Warden's own default nickserv.example.conf,
 * and GREET is actually a BotServ-provided command (see
 * data/botserv.example.conf) that requires the botserv module, not
 * something safe to assume is loaded.
 */

require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/layout.php';

$nick = require_login();

// SET command word => [display label (matches webcpanel's own UI text), INFO "Options:" line label]
const TOGGLE_OPTIONS = [
    'AUTOOP'    => ['Auto op', 'Auto op'],
    'KEEPMODES' => ['Keep modes', 'Keep modes'],
    'NEVEROP'   => ['Never op', 'Never op'],
    'PRIVATE'   => ['Private', 'Private'],
    'PROTECT'   => ['Protect', 'Protection'],
];

$message = null;
$messageIsError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'set_email') {
            $email = trim($_POST['email'] ?? '');
            $reply = warden_rpc_command($nick, 'NickServ', ['SET', 'EMAIL', $email]);
            $message = implode(' ', $reply);
        } elseif ($action === 'set_password') {
            $password = (string)($_POST['password'] ?? '');
            if (strlen($password) < 10) {
                throw new WardenRpcException('Password must be at least 10 characters.', 0);
            }
            $reply = warden_rpc_command($nick, 'NickServ', ['SET', 'PASSWORD', $password]);
            $message = implode(' ', $reply);
        } elseif ($action === 'save_toggles') {
            $replies = [];
            foreach (array_keys(TOGGLE_OPTIONS) as $option) {
                $checked = isset($_POST['opt_' . $option]);
                if ($option === 'PROTECT') {
                    // SET PROTECT takes ONE combined param: ON, OFF, or a
                    // numeric delay (which implies ON) -- there's no
                    // separate "set the delay" call (see ns_set_protect.cpp).
                    $delay = trim($_POST['protect_delay'] ?? '');
                    $value = !$checked ? 'OFF' : ($delay !== '' ? $delay : 'ON');
                } else {
                    $value = $checked ? 'ON' : 'OFF';
                }
                $reply = warden_rpc_command($nick, 'NickServ', ['SET', $option, $value]);
                $replies[] = implode(' ', $reply);
            }
            $message = implode(' / ', $replies);
        }
    } catch (WardenRpcException $e) {
        $message = $e->getMessage();
        $messageIsError = true;
    }
}

try {
    $info = warden_rpc_command($nick, 'NickServ', ['INFO']);
} catch (WardenRpcException $e) {
    $info = ['Could not load account info: ' . $e->getMessage()];
}

$activeOptions = [];
foreach ($info as $line) {
    if (preg_match('/^\s*Options:\s+(.+)$/', $line, $m)) {
        $activeOptions = array_map('trim', explode(',', $m[1]));
    }
}

$infoHtml = render_info_lines($info);
$messageHtml = $message
    ? '<p class="' . ($messageIsError ? 'error' : 'success') . '">' . htmlspecialchars($message) . '</p>'
    : '';
$csrf = htmlspecialchars(csrf_token());

$checkboxesHtml = '';
foreach (TOGGLE_OPTIONS as $option => [$displayLabel, $infoLabel]) {
    $checked = in_array($infoLabel, $activeOptions, true) ? ' checked' : '';
    $checkboxesHtml .= '<label style="display:flex;align-items:center;gap:0.6em;margin-top:0.7em;">'
        . '<input type="checkbox" name="opt_' . htmlspecialchars($option) . '" style="width:auto;margin:0;"' . $checked . '> '
        . htmlspecialchars($displayLabel)
        . '</label>';
}

render_panel_page('Account', $nick, <<<HTML
{$messageHtml}
<h2>Account info</h2>
{$infoHtml}

<h2>Account settings</h2>
<form method="post" action="dashboard.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="action" value="save_toggles">
    {$checkboxesHtml}
    <label>Protection delay (seconds, optional -- only used if Protect is checked): <input type="text" name="protect_delay" placeholder="e.g. 60"></label>
    <button type="submit">Save settings</button>
</form>

<h2>Change email</h2>
<form method="post" action="dashboard.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="action" value="set_email">
    <label>New email: <input type="email" name="email" required></label>
    <button type="submit">Update email</button>
</form>

<h2>Change password</h2>
<form method="post" action="dashboard.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="action" value="set_password">
    <label>New password: <input type="password" name="password" required minlength="10"></label>
    <button type="submit">Update password</button>
</form>
HTML
);
