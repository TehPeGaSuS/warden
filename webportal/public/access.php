<?php
/**
 * ChanServ ACCESS LIST/ADD/DEL for a channel. We don't pre-check whether
 * the logged-in nick actually has rights on the given channel -- ACCESS
 * itself replies "Access denied." if they don't, same as it would over
 * real IRC, so there's nothing extra to enforce here.
 */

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
            $level = trim($_POST['level'] ?? '');
            $reply = warden_rpc_command($nick, 'ChanServ', ['ACCESS', $channel, 'ADD', $mask, $level]);
            $message = implode(' ', $reply);
        } elseif ($action === 'askdel') {
            $confirmDel = trim($_POST['mask'] ?? '');
        } elseif ($action === 'del') {
            $mask = trim($_POST['mask'] ?? '');
            $reply = warden_rpc_command($nick, 'ChanServ', ['ACCESS', $channel, 'DEL', $mask]);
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
        // VIEW also gives who added each entry and when it was last used.
        //
        // The mask and ALL are both required: ACCESS VIEW hides entries that
        // belong to another access system (cs_access.cpp checks
        // provider->name != "access/access"), so on a channel whose entries
        // were added with FLAGS or XOP a bare VIEW lists nothing at all. ALL
        // must be the fourth parameter, hence the "*" mask in front of it.
        $list = warden_rpc_command($nick, 'ChanServ', ['ACCESS', $channel, 'VIEW', '*', 'ALL']);
        $rows = parse_list_rows($list);
        if (!$rows) {
            $listHtml = '<p class="note">' . htmlspecialchars(implode(' ', $list)) . '</p>';
        } else {
            $here = 'access.php?channel=' . urlencode($channel);
            $listHtml = '<table class="list"><tr><th>#</th><th>Mask</th><th>Level</th><th>Added by</th><th>Last seen</th><th></th></tr>';
            foreach ($rows as $row) {
                [$num, $level, $mask, $creator, $seen] = array_pad($row, 5, '');
                $listHtml .= '<tr><td class="num">' . htmlspecialchars($num) . '</td>'
                    . '<td>' . htmlspecialchars($mask) . '</td>'
                    . '<td>' . htmlspecialchars($level) . '</td>'
                    . '<td>' . htmlspecialchars($creator) . '</td>'
                    . '<td>' . htmlspecialchars($seen) . '</td>'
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
    ? render_confirm_popup('Remove <strong>' . htmlspecialchars($confirmDel) . '</strong> from the ' . htmlspecialchars($channel) . ' access list?',
        'access.php?channel=' . urlencode($channel), 'access.php?channel=' . urlencode($channel),
        ['action' => 'del', 'mask' => $confirmDel], 'Remove')
    : '';
$pickerHtml = render_channel_picker($nick, $channel);
$subnavHtml = render_channel_subnav($channel);

render_panel_page('Channel access', $nick, <<<HTML
{$messageHtml}
{$pickerHtml}
<form method="get" action="access.php">
    <label>Channel: <input type="text" name="channel" value="{$channelEsc}" placeholder="#channel" required></label>
    <button type="submit">View access list</button>
</form>

{$subnavHtml}
{$listHtml}

<h2>Add access entry</h2>
<form method="post" action="access.php?channel={$channelUrl}">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="action" value="add">
    <label>Mask (nick or account): <input type="text" name="mask" required></label>
    <label>Level: <input type="text" name="level" placeholder="e.g. AOP, SOP, or a number" required></label>
    <button type="submit">Add</button>
</form>

{$popupHtml}
HTML
);
