<?php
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
            $fingerprint = trim($_POST['fingerprint'] ?? '');
            $reply = warden_rpc_command($nick, 'NickServ', ['CERT', 'ADD', $fingerprint]);
            $message = implode(' ', $reply);
        } elseif ($action === 'askdel') {
            $confirmDel = trim($_POST['fingerprint'] ?? '');
        } elseif ($action === 'del') {
            $fingerprint = trim($_POST['fingerprint'] ?? '');
            $reply = warden_rpc_command($nick, 'NickServ', ['CERT', 'DEL', $fingerprint]);
            $message = implode(' ', $reply);
        }
    } catch (WardenRpcException $e) {
        $message = $e->getMessage();
        $messageIsError = true;
    }
}

try {
    // VIEW adds who added each fingerprint and when. Depending on the
    // account's list style a row may wrap onto indented continuation lines.
    $list = warden_rpc_command($nick, 'NickServ', ['CERT', 'VIEW']);
    $certs = [];
    $current = null;
    foreach ($list as $line) {
        $plain = str_replace("\x02", '', $line);
        if (preg_match('/^Pending:\s+([0-9a-fA-F:]{32,})\s+--\s+(.*)$/', $plain, $m)) {
            $certs[] = ['fp' => $m[1], 'detail' => $m[2], 'pending' => true];
            $current = null;
        } elseif (preg_match('/^([0-9a-fA-F:]{32,})\s*(.*)$/', $plain, $m)) {
            $certs[] = ['fp' => $m[1], 'detail' => trim(preg_replace('/^--\s*/', '', $m[2])), 'pending' => false];
            $current = array_key_last($certs);
        } elseif ($current !== null && preg_match('/^\s+(\S.*)$/', $plain, $m)) {
            $certs[$current]['detail'] = trim($certs[$current]['detail'] . '  ' . $m[1]);
        } else {
            $current = null;
        }
    }
    if (!$certs) {
        $listHtml = '<p class="note">' . htmlspecialchars(implode(' ', $list)) . '</p>';
    } else {
        $listHtml = '<table class="list"><tr><th>Fingerprint</th><th></th></tr>';
        foreach ($certs as $cert) {
            $parts = $cert['detail'] === '' ? [] : preg_split('/\s{2,}/', $cert['detail']);
            // Confirmed entries: creator, then the date it was added.
            $detail = !$cert['pending'] && count($parts) === 2
                ? 'added by ' . $parts[0] . ' on ' . $parts[1]
                : implode(' · ', $parts);
            $listHtml .= '<tr><td><span class="mono">' . htmlspecialchars($cert['fp']) . '</span>'
                . ($cert['pending'] ? ' <span class="badge dim">pending</span>' : '')
                . ($detail !== '' ? '<br><span class="note">' . htmlspecialchars($detail) . '</span>' : '') . '</td>'
                . '<td class="actions">' . render_row_buttons('cert.php', ['fingerprint' => $cert['fp']], ['askdel' => ['Remove', 'danger']]) . '</td></tr>';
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
    ? render_confirm_popup('Remove fingerprint <span class="mono">' . htmlspecialchars($confirmDel) . '</span> from your account?',
        'cert.php', 'cert.php', ['action' => 'del', 'fingerprint' => $confirmDel], 'Remove')
    : '';

render_panel_page('Client certificates', $nick, <<<HTML
{$messageHtml}
<h2>Your certificate fingerprints</h2>
{$listHtml}

<h2>Add fingerprint</h2>
<form method="post" action="cert.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="action" value="add">
    <label>Fingerprint: <input type="text" name="fingerprint" required></label>
    <button type="submit">Add</button>
</form>

{$popupHtml}
HTML
);
