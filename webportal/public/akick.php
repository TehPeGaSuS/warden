<?php
require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/layout.php';

$nick = require_login();

$message = null;
$confirmDel = null;
$messageIsError = false;
$channel = trim($_REQUEST['channel'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add') {
            $mask = trim($_POST['mask'] ?? '');
            $reason = trim($_POST['reason'] ?? '');
            $args = ['AKICK', $channel, 'ADD', $mask];
            if ($reason !== '') {
                $args[] = $reason;
            }
            $reply = warden_rpc_command($nick, 'ChanServ', $args);
            $message = implode(' ', $reply);
        } elseif ($action === 'askdel') {
            $confirmDel = trim($_POST['mask'] ?? '');
        } elseif ($action === 'del') {
            $mask = trim($_POST['mask'] ?? '');
            $reply = warden_rpc_command($nick, 'ChanServ', ['AKICK', $channel, 'DEL', $mask]);
            $message = implode(' ', $reply);
        }
    } catch (WardenRpcException $e) {
        $message = $e->getMessage();
        $messageIsError = true;
    }
}

$listHtml = '';
if ($channel !== '') {
    try {
        // VIEW also gives who added each entry, when, and when it last hit.
        $list = warden_rpc_command($nick, 'ChanServ', ['AKICK', $channel, 'VIEW']);
        $rows = parse_list_rows($list);
        if (!$rows) {
            $listHtml = '<p class="note">' . htmlspecialchars(implode(' ', $list)) . '</p>';
        } else {
            $here = 'akick.php?channel=' . urlencode($channel);
            $listHtml = '<table class="list"><tr><th>#</th><th>Mask</th><th>Added</th><th>Last used</th><th></th></tr>';
            foreach ($rows as $row) {
                [$num, $mask, $creator, $created, $used] = array_pad($row, 5, '');
                $reason = implode('  ', array_slice($row, 5));
                $listHtml .= '<tr><td class="num">' . htmlspecialchars($num) . '</td>'
                    . '<td>' . htmlspecialchars($mask)
                    . ($reason !== '' ? '<br><span class="note">' . htmlspecialchars($reason) . '</span>' : '') . '</td>'
                    . '<td>' . htmlspecialchars($created) . '<br><span class="note">by ' . htmlspecialchars($creator) . '</span></td>'
                    . '<td>' . htmlspecialchars($used) . '</td>'
                    . '<td class="actions">' . render_row_buttons($here, ['mask' => $mask], ['askdel' => ['Remove', 'danger']]) . '</td></tr>';
            }
            $listHtml .= '</table>';
        }
    } catch (WardenRpcException $e) {
        $listHtml = '<p class="error">' . htmlspecialchars($e->getMessage()) . '</p>';
    }
}

$messageHtml = $message
    ? '<p class="' . ($messageIsError ? 'error' : 'success') . '">' . htmlspecialchars($message) . '</p>'
    : '';
$channelEsc = htmlspecialchars($channel);
$channelUrl = htmlspecialchars(urlencode($channel));
$csrf = htmlspecialchars(csrf_token());
$popupHtml = $confirmDel !== null && $channel !== ''
    ? render_confirm_popup('Remove <strong>' . htmlspecialchars($confirmDel) . '</strong> from the ' . htmlspecialchars($channel) . ' auto-kick list?',
        'akick.php?channel=' . urlencode($channel), 'akick.php?channel=' . urlencode($channel),
        ['action' => 'del', 'mask' => $confirmDel], 'Remove')
    : '';
$pickerHtml = render_channel_picker($nick, $channel);
$subnavHtml = render_channel_subnav($channel);

render_panel_page('Auto-kick list', $nick, <<<HTML
{$messageHtml}
{$pickerHtml}
<form method="get" action="akick.php">
    <label>Channel: <input type="text" name="channel" value="{$channelEsc}" placeholder="#channel" required></label>
    <button type="submit">View AKICK list</button>
</form>

{$subnavHtml}
{$listHtml}

<h2>Add auto-kick entry</h2>
<form method="post" action="akick.php?channel={$channelUrl}">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="action" value="add">
    <label>Nick or mask: <input type="text" name="mask" required></label>
    <label>Reason (optional): <input type="text" name="reason"></label>
    <button type="submit">Add</button>
</form>

{$popupHtml}
HTML
);
