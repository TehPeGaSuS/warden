<?php
/**
 * The OP/DEOP/VOICE/DEVOICE/etc commands all dispatch to chanserv/modes
 * (see data/chanserv.example.conf), distinguished by the multi-word
 * command name itself, with a fixed set/unset mode baked into each config
 * block -- not something we pick with a parameter. So we send the literal
 * command word (e.g. "OP") as args[0], same as any other multi-word
 * command dispatch.
 */

require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/layout.php';

$nick = require_login();

const MODE_COMMANDS = ['OP', 'DEOP', 'HALFOP', 'DEHALFOP', 'VOICE', 'DEVOICE', 'PROTECT', 'DEPROTECT', 'OWNER', 'DEOWNER'];

$message = null;
$messageIsError = false;
$channel = trim($_REQUEST['channel'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $command = strtoupper(trim($_POST['command'] ?? ''));
    $target = trim($_POST['target'] ?? '');

    if (!in_array($command, MODE_COMMANDS, true)) {
        $message = 'Unknown command.';
        $messageIsError = true;
    } else {
        try {
            $args = [$command, $channel];
            if ($target !== '') {
                $args[] = $target;
            }
            $reply = warden_rpc_command($nick, 'ChanServ', $args);
            $message = implode(' ', $reply);
        } catch (WardenRpcException $e) {
            $message = $e->getMessage();
            $messageIsError = true;
        }
    }
}

$messageHtml = $message
    ? '<p class="' . ($messageIsError ? 'error' : 'success') . '">' . htmlspecialchars($message) . '</p>'
    : '';
$channelEsc = htmlspecialchars($channel);
$csrf = htmlspecialchars(csrf_token());
$modeOptions = implode('', array_map(fn($m) => "<option value=\"$m\">$m</option>", MODE_COMMANDS));
$pickerHtml = render_channel_picker($nick, $channel);
$subnavHtml = render_channel_subnav($channel);

render_panel_page('Channel status modes', $nick, <<<HTML
{$messageHtml}
{$pickerHtml}
{$subnavHtml}
<form method="post" action="channel-modes.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <label>Channel: <input type="text" name="channel" value="{$channelEsc}" placeholder="#channel" required></label>
    <label>Command: <select name="command">{$modeOptions}</select></label>
    <label>Target nick (leave empty to target yourself): <input type="text" name="target"></label>
    <button type="submit">Apply</button>
</form>
HTML
);
