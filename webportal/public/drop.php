<?php
/**
 * NickServ DROP and ChanServ DROP are two-step: the first call (target
 * only) drops nothing and replies with a one-time code ("... with
 * /NICKSERV DROP nick CODE"); calling again with that code drops. Here the
 * first call happens when the user presses Drop, and the code goes into a
 * confirmation popup, so the drop only happens when they press Confirm.
 * If the code can't be read from the reply, the reply is shown with a
 * field to type it in, as on IRC.
 */

require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/layout.php';

$nick = require_login();

$message = null;
$messageIsError = false;
$popupHtml = '';
$manual = null; // ['kind' => 'nick'|'channel', 'target' => ...] when the code has to be typed

/** The drop code from a DROP reply for $target, or '' if not found. */
function find_drop_code(array $reply, string $target): string
{
    foreach ($reply as $line) {
        if (preg_match('/\bDROP\s+' . preg_quote($target, '/') . '\s+(\S+?)\.?$/i', $line, $m)) {
            return $m[1];
        }
    }
    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $channel = trim($_POST['channel'] ?? '');

    try {
        if ($action === 'ask_nick' || ($action === 'ask_channel' && $channel !== '')) {
            $isNick = $action === 'ask_nick';
            $target = $isNick ? $nick : $channel;
            $reply = warden_rpc_command($nick, $isNick ? 'NickServ' : 'ChanServ', ['DROP', $target]);
            $code = find_drop_code($reply, $target);
            if ($code === '') {
                // Refused (no access, ...) or a reply we can't read.
                $message = implode(' ', $reply);
                $messageIsError = !warden_reply_contains($reply, 'confirm');
                if (!$messageIsError) {
                    $manual = ['kind' => $isNick ? 'nick' : 'channel', 'target' => $target];
                }
            } else {
                $question = $isNick
                    ? 'Drop your account <strong>' . htmlspecialchars($nick) . '</strong>? Your nicknames, memos and settings are deleted, and channels you founded go to their successor or are dropped.'
                    : 'Drop the channel <strong>' . htmlspecialchars($channel) . '</strong>? Its access list, akicks and settings are deleted.';
                $popupHtml = render_confirm_popup($question, 'drop.php', 'drop.php', $isNick
                    ? ['action' => 'drop_nick', 'code' => $code]
                    : ['action' => 'drop_channel', 'channel' => $channel, 'code' => $code], 'Drop');
            }
        } elseif ($action === 'drop_nick') {
            $reply = warden_rpc_command($nick, 'NickServ', ['DROP', $nick, trim($_POST['code'] ?? '')]);
            if (warden_reply_contains($reply, 'has been dropped')) {
                do_logout();
                header('Location: login.php');
                exit;
            }
            $message = implode(' ', $reply);
            $messageIsError = true;
        } elseif ($action === 'drop_channel' && $channel !== '') {
            $reply = warden_rpc_command($nick, 'ChanServ', ['DROP', $channel, trim($_POST['code'] ?? '')]);
            $message = implode(' ', $reply);
            $messageIsError = !warden_reply_contains($reply, 'has been dropped');
        }
    } catch (WardenRpcException $e) {
        $message = $e->getMessage();
        $messageIsError = true;
    }
}

$messageHtml = $message
    ? '<p class="' . ($messageIsError ? 'error' : 'success') . '">' . htmlspecialchars($message) . '</p>'
    : '';
$csrf = htmlspecialchars(csrf_token());
$nickEsc = htmlspecialchars($nick);

$manualHtml = '';
if ($manual) {
    $isNick = $manual['kind'] === 'nick';
    $manualHtml = '<form method="post" action="drop.php">'
        . '<input type="hidden" name="csrf" value="' . $csrf . '">'
        . '<input type="hidden" name="action" value="' . ($isNick ? 'drop_nick' : 'drop_channel') . '">'
        . ($isNick ? '' : '<input type="hidden" name="channel" value="' . htmlspecialchars($manual['target']) . '">')
        . '<label>Confirmation code (from the message above): <input type="text" name="code" required></label>'
        . '<button type="submit" class="danger">Confirm and drop ' . htmlspecialchars($manual['target']) . '</button></form>';
}

// Channels you founded, offered as suggestions. Opers with chanserv/drop
// can drop any channel, so the field takes any name.
$options = '';
foreach (warden_alist_channels($nick, founderOnly: true) as $chan) {
    $options .= '<option value="' . htmlspecialchars($chan) . '">';
}

render_panel_page('Drop account or channel', $nick, <<<HTML
{$messageHtml}
{$manualHtml}
<h2>Drop your account ({$nickEsc})</h2>
<p class="note">This permanently deletes your account. You will be asked to confirm.</p>
<form method="post" action="drop.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="action" value="ask_nick">
    <button type="submit" class="danger">Drop my account</button>
</form>

<h2>Drop a channel</h2>
<p class="note">This permanently deletes a channel registration. Founders can drop their channels; services operators with the permission can drop any channel. You will be asked to confirm.</p>
<form method="post" action="drop.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="action" value="ask_channel">
    <label>Channel: <input type="text" name="channel" list="founded" placeholder="#channel" required></label>
    <datalist id="founded">{$options}</datalist>
    <button type="submit" class="danger">Drop channel</button>
</form>
{$popupHtml}
HTML
);
