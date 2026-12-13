<?php
/**
 * ChanServ SET <option> <channel> <value>. Each option dispatches to its
 * own command class (e.g. "SET DESCRIPTION" -> chanserv/set/description),
 * same multi-word dispatch pattern as NickServ SET EMAIL/PASSWORD. Warden
 * itself rejects options the caller isn't allowed to change (e.g.
 * SUCCESSOR requires being founder), so no extra client-side gating needed.
 *
 * There's no RPC method that returns these toggles as real booleans
 * (warden.channel only covers live IRC channel state -- modes/users/topic
 * -- not the ChanServ registration record's extension flags; confirmed
 * against a live test instance). The only place they show up over RPC is
 * ChanServ INFO's aggregated "Options: X, Y, Z" line, built from each
 * module's InfoFormatter::AddOption() call (see modules/chanserv/cs_set.cpp,
 * cs_list.cpp, cs_topic.cpp).
 *
 * IMPORTANT: that INFO wording is NOT the same text Warden's own webcpanel
 * shows on its Settings page -- webcpanel has direct C++ access to the
 * ci->HasExt() flags and uses its own hardcoded UI labels, a completely
 * separate code path from InfoFormatter. Verified against a live
 * webcpanel instance: INFO says "Topic retention" / "Restricted access" /
 * "Secure ops" where webcpanel's own checkboxes say "Keep topic" /
 * "Restricted" / "Secure Ops". We show webcpanel's wording (DISPLAY_LABEL)
 * since that's the familiar, user-facing text, but must search for
 * INFO's different wording (INFO_LABEL) since that's the only signal RPC
 * actually gives us.
 */

require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/layout.php';

$nick = require_login();

// SET command word => [display label (matches webcpanel's own UI text), INFO "Options:" line label]
const TOGGLE_OPTIONS = [
    'PRIVATE'    => ['Private', 'Private'],
    'KEEPTOPIC'  => ['Keep topic', 'Topic retention'],
    'SECUREOPS'  => ['Secure Ops', 'Secure ops'],
    'RESTRICTED' => ['Restricted', 'Restricted access'],
    'PEACE'      => ['Peace', 'Peace'],
    'TOPICLOCK'  => ['Topic Lock', 'Topic lock'],
    'SIGNKICK'   => ['Signed kicks', 'Signed kicks'],
    'KEEPMODES'  => ['Keep modes', 'Keep modes'],
];
const TEXT_OPTIONS = ['DESCRIPTION', 'SUCCESSOR', 'FOUNDER', 'BANTYPE', 'URL'];

$message = null;
$messageIsError = false;
$channel = trim($_REQUEST['channel'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save_toggles') {
            $replies = [];
            foreach (array_keys(TOGGLE_OPTIONS) as $option) {
                $desired = isset($_POST['opt_' . $option]) ? 'ON' : 'OFF';
                // TOPICLOCK is set via TOPIC #chan LOCK/UNLOCK, not SET
                // TOPICLOCK -- there is no such SET command (see cs_topic.cpp).
                $args = $option === 'TOPICLOCK'
                    ? ['TOPIC', $channel, $desired === 'ON' ? 'LOCK' : 'UNLOCK']
                    : ['SET', $option, $channel, $desired];
                $reply = warden_rpc_command($nick, 'ChanServ', $args);
                $replies[] = implode(' ', $reply);
            }
            $message = implode(' / ', $replies);
        } elseif ($action === 'set_text') {
            $option = strtoupper(trim($_POST['option'] ?? ''));
            $value = trim($_POST['value'] ?? '');
            if (!in_array($option, TEXT_OPTIONS, true)) {
                throw new WardenRpcException('Unknown option.', 0);
            }
            $args = ['SET', $option, $channel];
            if ($value !== '') {
                $args[] = $value;
            }
            $reply = warden_rpc_command($nick, 'ChanServ', $args);
            $message = implode(' ', $reply);
        }
    } catch (WardenRpcException $e) {
        $message = $e->getMessage();
        $messageIsError = true;
    }
}

$infoHtml = '';
$activeOptions = [];
if ($channel !== '') {
    try {
        $info = warden_rpc_command($nick, 'ChanServ', ['INFO', $channel]);
        $infoHtml = render_info_lines($info);
        foreach ($info as $line) {
            if (preg_match('/^\s*Options:\s+(.+)$/', $line, $m)) {
                $activeOptions = array_map('trim', explode(',', $m[1]));
            }
        }
    } catch (WardenRpcException $e) {
        $infoHtml = '<p class="error">' . htmlspecialchars($e->getMessage()) . '</p>';
    }
}

$messageHtml = $message
    ? '<p class="' . ($messageIsError ? 'error' : 'success') . '">' . htmlspecialchars($message) . '</p>'
    : '';
$channelEsc = htmlspecialchars($channel);
$channelUrl = htmlspecialchars(urlencode($channel));
$csrf = htmlspecialchars(csrf_token());

$checkboxesHtml = '';
if ($channel !== '') {
    foreach (TOGGLE_OPTIONS as $option => [$displayLabel, $infoLabel]) {
        $checked = in_array($infoLabel, $activeOptions, true) ? ' checked' : '';
        $checkboxesHtml .= '<label style="display:flex;align-items:center;gap:0.6em;margin-top:0.7em;">'
            . '<input type="checkbox" name="opt_' . htmlspecialchars($option) . '" style="width:auto;margin:0;"' . $checked . '> '
            . htmlspecialchars($displayLabel)
            . '</label>';
    }
}

$textOptionsHtml = implode('', array_map(fn($o) => "<option value=\"$o\">$o</option>", TEXT_OPTIONS));
$pickerHtml = render_channel_picker($nick, $channel);
$subnavHtml = render_channel_subnav($channel);

render_panel_page('Channel settings', $nick, <<<HTML
{$messageHtml}
{$pickerHtml}
<form method="get" action="channel-settings.php">
    <label>Channel: <input type="text" name="channel" value="{$channelEsc}" placeholder="#channel" required></label>
    <button type="submit">View channel info</button>
</form>

{$subnavHtml}
{$infoHtml}

HTML
    . ($channel !== '' ? <<<HTML
<h2>Toggle settings</h2>
<form method="post" action="channel-settings.php?channel={$channelUrl}">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="action" value="save_toggles">
    {$checkboxesHtml}
    <button type="submit">Save toggles</button>
</form>

<h2>Text settings</h2>
<form method="post" action="channel-settings.php?channel={$channelUrl}">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="action" value="set_text">
    <label>Option: <select name="option">{$textOptionsHtml}</select></label>
    <label>Value: <input type="text" name="value" placeholder="free text (SUCCESSOR/FOUNDER take a nick, BANTYPE a number)"></label>
    <button type="submit">Apply</button>
</form>
HTML
        : '')
);
