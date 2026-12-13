<?php
/**
 * OperServ AKILL is permission-gated in Warden's own config
 * (command { ...; permission = "operserv/akill"; }), so Command::Run()
 * rejects non-opers with ACCESS_DENIED itself -- same "let Warden enforce
 * it" approach as access.php/akick.php, just with an oper permission
 * this time instead of a channel-founder check.
 */

require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/layout.php';

$nick = require_login();

$message = null;
$confirmDel = null;
$messageIsError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add') {
            $mask = trim($_POST['mask'] ?? '');
            $reason = trim($_POST['reason'] ?? '');
            $expiry = trim($_POST['expiry'] ?? '');
            $args = ['AKILL', 'ADD'];
            if ($expiry !== '') {
                $args[] = '+' . $expiry;
            }
            $args[] = $mask;
            $args[] = $reason;
            $reply = warden_rpc_command($nick, 'OperServ', $args);
            $message = implode(' ', $reply);
        } elseif ($action === 'askdel') {
            $confirmDel = trim($_POST['mask'] ?? '');
        } elseif ($action === 'del') {
            $mask = trim($_POST['mask'] ?? '');
            $reply = warden_rpc_command($nick, 'OperServ', ['AKILL', 'DEL', $mask]);
            $message = implode(' ', $reply);
        }
    } catch (WardenRpcException $e) {
        $message = $e->getMessage();
        $messageIsError = true;
    }
}

try {
    // VIEW: number, mask, creator, created, expires, ID, reason.
    $list = warden_rpc_command($nick, 'OperServ', ['AKILL', 'VIEW']);
    $akills = parse_list_rows($list);
    if (!$akills) {
        $listHtml = '<p class="note">' . htmlspecialchars(implode(' ', $list)) . '</p>';
    } else {
        $listHtml = '<table class="list"><tr><th>#</th><th>Mask</th><th>Added</th><th>Expires</th><th></th></tr>';
        foreach ($akills as $cells) {
            [$num, $mask, $creator, $created, $expires, $id] = array_pad($cells, 6, '');
            $reason = implode('  ', array_slice($cells, 6));
            $listHtml .= '<tr><td class="num">' . htmlspecialchars($num) . '</td>'
                . '<td>' . htmlspecialchars($mask)
                . ($reason !== '' ? '<br><span class="note">' . htmlspecialchars($reason) . '</span>' : '') . '</td>'
                . '<td>' . htmlspecialchars($created) . '<br><span class="note">by ' . htmlspecialchars($creator) . '</span></td>'
                . '<td>' . htmlspecialchars($expires)
                . ($id !== '' ? '<br><span class="note mono">' . htmlspecialchars($id) . '</span>' : '') . '</td>'
                . '<td class="actions">' . render_row_buttons('akill.php', ['mask' => $mask], ['askdel' => ['Remove', 'danger']]) . '</td></tr>';
        }
        $listHtml .= '</table>';
    }
} catch (WardenRpcException $e) {
    $listHtml = '<p class="error">' . htmlspecialchars($e->getMessage()) . '</p>';
}

$messageHtml = $message
    ? '<p class="' . ($messageIsError ? 'error' : 'success') . '">' . htmlspecialchars($message) . '</p>'
    : '';
$csrf = htmlspecialchars(csrf_token());
$popupHtml = $confirmDel !== null
    ? render_confirm_popup('Remove the AKILL on <strong>' . htmlspecialchars($confirmDel) . '</strong>?',
        'akill.php', 'akill.php', ['action' => 'del', 'mask' => $confirmDel], 'Remove')
    : '';

render_panel_page('AKILL management', $nick, <<<HTML
{$messageHtml}
<h2>Current AKILLs</h2>
{$listHtml}

<h2>Add AKILL</h2>
<form method="post" action="akill.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="action" value="add">
    <label>Mask: <input type="text" name="mask" placeholder="*@1.2.3.4" required></label>
    <label>Expiry (e.g. 1d, 2h; leave empty for the default): <input type="text" name="expiry"></label>
    <label>Reason: <input type="text" name="reason" required></label>
    <button type="submit">Add</button>
</form>

{$popupHtml}
HTML
);
