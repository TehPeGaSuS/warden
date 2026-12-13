<?php
require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/layout.php';

$nick = require_login();

$message = null;
$messageIsError = false;
// Memo shown in the popup: ['num', 'sender', 'date', 'text'], or a delete
// confirmation: ['num', 'sender', 'date', 'confirm' => true].
$popup = null;

/**
 * Parses MemoServ LIST into rows of ['num', 'unread', 'sender', 'date', 'ago'].
 * Data lines look like "  1     sender  Sun Dec 13 12:07:01 2026 (5 minutes ago)",
 * with a "*" before the number for unread memos.
 */
function parse_memo_list(array $lines): array
{
    $memos = [];
    foreach ($lines as $line) {
        if (preg_match('/^\s*(\*?)\s*(\d+)\s+(\S+)\s+(.+?)(?:\s+\((.+)\))?\s*$/', $line, $m)) {
            $memos[(int)$m[2]] = [
                'num'    => (int)$m[2],
                'unread' => $m[1] === '*',
                'sender' => $m[3],
                'date'   => $m[4],
                'ago'    => $m[5] ?? '',
            ];
        }
    }
    return $memos;
}

/**
 * Parses MemoServ READ: "Memo N from SENDER (DATE).", then the
 * "To delete, type: ..." hint (dropped: the page has its own button), then
 * the memo text.
 */
function parse_memo_read(array $lines): ?array
{
    if (!$lines || !preg_match('/^Memo (\d+) from (\S+) \((.*)\)\.$/', $lines[0], $m)) {
        return null;
    }
    $text = array_slice($lines, 1);
    if ($text && str_starts_with($text[0], 'To delete')) {
        array_shift($text);
    }
    $date = preg_replace('/\s+\([^()]*\)$/', '', $m[3]);
    return ['num' => (int)$m[1], 'sender' => $m[2], 'date' => $date, 'text' => implode("\n", $text)];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $num = trim($_POST['num'] ?? '');

    try {
        if ($action === 'send') {
            $target = trim($_POST['target'] ?? '');
            $text = trim($_POST['text'] ?? '');
            $reply = warden_rpc_command($nick, 'MemoServ', ['SEND', $target, $text]);
            $message = implode(' ', $reply);
        } elseif ($action === 'read' && ctype_digit($num)) {
            $reply = warden_rpc_command($nick, 'MemoServ', ['READ', $num]);
            $popup = parse_memo_read($reply);
            if (!$popup) {
                $message = implode(' ', $reply);
                $messageIsError = true;
            }
        } elseif ($action === 'askdel' && ($num === 'ALL' || ctype_digit($num))) {
            $popup = ['num' => $num, 'confirm' => true];
        } elseif ($action === 'del' && ($num === 'ALL' || ctype_digit($num))) {
            $reply = warden_rpc_command($nick, 'MemoServ', ['DEL', $num]);
            $message = implode(' ', $reply);
        }
    } catch (WardenRpcException $e) {
        $message = $e->getMessage();
        $messageIsError = true;
    }
}

$csrf = htmlspecialchars(csrf_token());
$memos = [];
try {
    $list = warden_rpc_command($nick, 'MemoServ', ['LIST']);
    $memos = parse_memo_list($list);
    if (!$memos) {
        $listHtml = '<p class="note">' . htmlspecialchars(implode(' ', $list)) . '</p>';
    } else {
        $rows = '';
        foreach ($memos as $memo) {
            $n = $memo['num'];
            $rows .= '<tr' . ($memo['unread'] ? ' class="unread"' : '') . '>'
                . '<td class="num">' . $n . '</td>'
                . '<td>' . htmlspecialchars($memo['sender']) . ($memo['unread'] ? ' <span class="badge">new</span>' : '') . '</td>'
                . '<td>' . htmlspecialchars($memo['date'])
                . ($memo['ago'] !== '' ? '<br><span class="note">' . htmlspecialchars($memo['ago']) . '</span>' : '') . '</td>'
                . '<td class="actions">' . render_row_buttons('memos.php', ['num' => $n], ['read' => ['Read', ''], 'askdel' => ['Delete', 'danger']]) . '</td></tr>';
        }
        $listHtml = '<table class="list"><tr><th>#</th><th>From</th><th>Date</th><th></th></tr>' . $rows . '</table>'
            . '<form method="post" action="memos.php" class="below-list"><input type="hidden" name="csrf" value="' . $csrf . '">'
            . '<input type="hidden" name="num" value="ALL">'
            . '<button type="submit" name="action" value="askdel" class="danger">Delete all memos</button></form>';
    }
} catch (WardenRpcException $e) {
    $listHtml = '<p class="error">' . htmlspecialchars($e->getMessage()) . '</p>';
}

$popupHtml = '';
if ($popup) {
    $num = (string)$popup['num'];
    if (!empty($popup['confirm'])) {
        $memo = $memos[(int)$num] ?? null;
        $what = $num === 'ALL'
            ? 'Delete <strong>all</strong> your memos?'
            : 'Delete memo ' . htmlspecialchars($num) . ($memo ? ' from <strong>' . htmlspecialchars($memo['sender']) . '</strong>' : '') . '?';
        $popupHtml = render_confirm_popup($what, 'memos.php', 'memos.php', ['action' => 'del', 'num' => $num]);
    } else {
        $popupHtml = render_popup(
            '<div class="popup-title">' . htmlspecialchars($popup['sender']) . '</div>'
            . '<div class="note">' . htmlspecialchars($popup['date']) . '</div>'
            . '<div class="popup-text">' . htmlspecialchars($popup['text']) . '</div>'
            . '<div class="popup-actions"><a class="pill" href="memos.php">Close</a>'
            . render_row_buttons('memos.php', ['num' => $num], ['askdel' => ['Delete', 'danger']]) . '</div>',
            'memos.php');
    }
}

$messageHtml = $message
    ? '<p class="' . ($messageIsError ? 'error' : 'success') . '">' . htmlspecialchars($message) . '</p>'
    : '';

render_panel_page('Memos', $nick, <<<HTML
{$messageHtml}
<h2>Your memos</h2>
{$listHtml}

<h2>Send a memo</h2>
<form method="post" action="memos.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="action" value="send">
    <label>To (nick or channel): <input type="text" name="target" required></label>
    <label>Message: <input type="text" name="text" required></label>
    <button type="submit">Send</button>
</form>
{$popupHtml}
HTML
);
