<?php
/**
 * Shared HTML wrapper/theme so every public-facing page carries Warden's
 * own branding (the Warden logo, also used by webcpanel's
 * default template) instead of being raw unstyled text.
 */

function render_theme_css(): string
{
    return <<<CSS
    :root {
        color-scheme: dark;
        --bg: #14161a;
        --bg-card: #1c1f26;
        --bg-input: #101317;
        --bg-pre: #10131a;
        --border: #2c313c;
        --text: #e4e6eb;
        --text-dim: #9aa1ad;
        --accent: #42b992;
        --accent-hover: #56d3a9;
        --on-accent: #0b0d10;
        --pill: #263041;
        --pill-hover: #30405a;
        --error: #ff6b6b;
        --success: #42b992;
        --danger-bg: #3a2226;
        --danger-border: #5a2e34;
        --danger-hover: #4a272c;
        --brand: #8fb3ff;
    }
    /* Light colours: chosen with the toggle (cookie), or by the system
       setting when nothing was chosen. */
    :root[data-theme="light"] { color-scheme: light;
        --bg: #eef0f3; --bg-card: #ffffff; --bg-input: #ffffff; --bg-pre: #f5f6f8;
        --border: #d5d9e0; --text: #1d2129; --text-dim: #5d6573;
        --accent: #2a9a76; --accent-hover: #23845f; --on-accent: #ffffff;
        --pill: #e4e8ef; --pill-hover: #d6dce6;
        --error: #c62f36; --success: #1f8a66;
        --danger-bg: #fdecee; --danger-border: #f1c2c6; --danger-hover: #fadadd;
        --brand: #1f3f8a; }
    @media (prefers-color-scheme: light) { :root:not([data-theme]) { color-scheme: light;
        --bg: #eef0f3; --bg-card: #ffffff; --bg-input: #ffffff; --bg-pre: #f5f6f8;
        --border: #d5d9e0; --text: #1d2129; --text-dim: #5d6573;
        --accent: #2a9a76; --accent-hover: #23845f; --on-accent: #ffffff;
        --pill: #e4e8ef; --pill-hover: #d6dce6;
        --error: #c62f36; --success: #1f8a66;
        --danger-bg: #fdecee; --danger-border: #f1c2c6; --danger-hover: #fadadd;
        --brand: #1f3f8a; } }
    * { box-sizing: border-box; }
    body {
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        margin: 0;
        background: var(--bg);
        color: var(--text);
        line-height: 1.5;
    }
    h1, h2, h3 { color: var(--text); font-weight: 600; }
    h2 { font-size: 1.15em; margin: 1.8em 0 0.6em; border-bottom: 1px solid var(--border); padding-bottom: 0.4em; }
    h2:first-child { margin-top: 0; }
    a { color: var(--accent); }
    a:hover { color: var(--accent-hover); }
    .card {
        background: var(--bg-card);
        border: 1px solid var(--border);
        border-radius: 10px;
        padding: 1.4em 1.6em;
        margin-bottom: 1.4em;
    }
    input, button, select {
        font-size: 1em;
        padding: 0.55em 0.7em;
        margin: 0.4em 0;
        width: 100%;
        box-sizing: border-box;
        background: var(--bg-input);
        color: var(--text);
        border: 1px solid var(--border);
        border-radius: 6px;
    }
    input:focus, select:focus { outline: none; border-color: var(--accent); }
    label { display: block; text-align: left; margin-top: 1em; color: var(--text-dim); font-size: 0.92em; }
    button {
        background: var(--accent);
        color: var(--on-accent);
        border: none;
        font-weight: 600;
        cursor: pointer;
        margin-top: 0.9em;
    }
    button:hover { background: var(--accent-hover); }
    table { width: 100%; border-collapse: collapse; margin: 0.6em 0; }
    th, td { text-align: left; padding: 0.5em 0.6em; border-bottom: 1px solid var(--border); vertical-align: top; }
    td:first-child { color: var(--text-dim); white-space: nowrap; width: 1%; padding-right: 1.5em; }
    pre {
        background: var(--bg-pre);
        border: 1px solid var(--border);
        border-radius: 6px;
        padding: 1em;
        overflow-x: auto;
        white-space: pre-wrap;
        word-break: break-word;
        color: var(--text);
    }
    .error { color: var(--error); }
    .success { color: var(--success); }
    .note { color: var(--text-dim); margin: 0.4em 0; }
    /* register.php's honeypot: never shown to a person, only present in
       the HTML for something that fills in every field it finds. */
    .hp { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
    /* Replacements for inline style attributes: a strict Content-Security-
       Policy can allow a <style> block by nonce, but never a style="..."
       attribute, so the portal has none. */
    .card-left { text-align: left; }
    .mb1 { margin-bottom: 1em; }
    .check { display: flex; align-items: center; gap: 0.6em; margin-top: 0.7em; }
    .check input { width: auto; margin: 0; }
    .hcaptcha-frame { border: 0; }
    .pills { display: flex; flex-wrap: wrap; gap: 0.5em; margin: 0.6em 0 1.2em; }
    .pill {
        display: inline-block;
        padding: 0.4em 0.9em;
        border-radius: 999px;
        background: var(--pill);
        color: var(--text);
        text-decoration: none;
        font-size: 0.92em;
        border: 1px solid var(--border);
    }
    .pill:hover { background: var(--pill-hover); color: var(--text); }
    .pill.active { background: var(--accent); color: var(--on-accent); border-color: var(--accent); font-weight: 600; }
    .theme-toggle a { display: inline-flex; align-items: center; justify-content: center; width: 2em; height: 2em;
        border-radius: 999px; border: 1px solid var(--border); background: var(--pill); color: var(--text);
        text-decoration: none; font-size: 1em; line-height: 1; }
    .theme-toggle a:hover { background: var(--pill-hover); color: var(--text); }
    .theme-toggle .to-dark { display: none; }
    :root[data-theme="light"] .theme-toggle .to-light { display: none; }
    :root[data-theme="light"] .theme-toggle .to-dark { display: inline-flex; }
    @media (prefers-color-scheme: light) {
        :root:not([data-theme]) .theme-toggle .to-light { display: none; }
        :root:not([data-theme]) .theme-toggle .to-dark { display: inline-flex; }
    }
    .brand { display: flex; align-items: center; justify-content: center; gap: 12px; margin: 10px 0 20px;
        color: var(--brand); font-size: 26px; font-weight: 600; text-decoration: none; }
    .brand:hover { color: var(--brand); }
    .brand img { width: 56px; height: 56px; }
    .navbrand { display: flex; align-items: center; gap: 0.5em; color: var(--text); font-weight: 600;
        text-decoration: none; white-space: nowrap; }
    .navbrand:hover { color: var(--text); }
    .navbrand img { width: 24px; height: 24px; }
    table.list td { vertical-align: middle; }
    table.list td:first-child { color: inherit; white-space: normal; width: auto; padding-right: 0.6em; }
    table.list td.num { width: 1%; color: var(--text-dim); white-space: nowrap; }
    tr.unread td { font-weight: 600; }
    .badge { background: var(--accent); color: var(--on-accent); border-radius: 999px; padding: 0.05em 0.55em; font-size: 0.75em; margin-left: 0.4em; font-weight: 600; }
    .badge.dim { background: var(--pill); color: var(--text-dim); }
    .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 0.9em; word-break: break-all; }
    td.actions { width: 1%; white-space: nowrap; text-align: right; }
    td.actions form { display: flex; gap: 0.4em; margin: 0; justify-content: flex-end; }
    td.actions button { width: auto; margin: 0; padding: 0.35em 0.8em; }
    button.danger { background: var(--danger-bg); color: var(--error); border: 1px solid var(--danger-border); }
    button.danger:hover { background: var(--danger-hover); }
    form.below-list { text-align: right; }
    form.below-list button { width: auto; }
    .overlay { position: fixed; inset: 0; background: rgba(0, 0, 0, 0.6); z-index: 10; }
    .popup { position: fixed; z-index: 11; top: 50%; left: 50%; transform: translate(-50%, -50%);
        width: min(560px, 92vw); max-height: 85vh; overflow-y: auto;
        background: var(--bg-card); border: 1px solid var(--border); border-radius: 10px; padding: 1.4em 1.6em; }
    .popup-title { font-weight: 600; font-size: 1.1em; }
    .popup-text { margin-top: 1em; padding-top: 1em; border-top: 1px solid var(--border); white-space: pre-wrap; word-break: break-word; }
    .popup-actions { display: flex; justify-content: flex-end; align-items: center; gap: 0.6em; margin-top: 1.4em; }
    .popup-actions button { width: auto; margin: 0; }
CSS;
}

/** The network name shown next to the logo, like webcpanel's "title". */
function portal_title(): string
{
    return defined('PORTAL_TITLE') ? PORTAL_TITLE : 'Warden IRC Services';
}

/** The theme picked with the toggle, or '' to follow the system setting. */
function current_theme(): string
{
    $theme = $_COOKIE['theme'] ?? '';
    return in_array($theme, ['light', 'dark'], true) ? $theme : '';
}

/** <html> opening tag carrying the chosen theme, if any. */
function render_html_tag(): string
{
    $theme = current_theme();
    return '<html lang="en"' . ($theme !== '' ? ' data-theme="' . $theme . '"' : '') . '>';
}

/**
 * Light/dark toggle. Both links are rendered and CSS shows the one that
 * switches away from the theme in effect, which also works when that
 * theme comes from the system setting, so no JavaScript is needed.
 */
function render_theme_toggle(): string
{
    $back = urlencode($_SERVER['REQUEST_URI'] ?? '');
    return '<span class="theme-toggle">'
        . '<a class="to-light" href="theme.php?set=light&amp;back=' . $back . '" title="Switch to light mode" aria-label="Switch to light mode">&#9728;</a>'
        . '<a class="to-dark" href="theme.php?set=dark&amp;back=' . $back . '" title="Switch to dark mode" aria-label="Switch to dark mode">&#9790;</a>'
        . '</span>';
}

/**
 * A per-request nonce, so the portal's own <style> block can be allowed by
 * the Content-Security-Policy without allowing inline styles in general.
 */
function style_nonce(): string
{
    static $nonce = null;
    if ($nonce === null) {
        $nonce = base64_encode(random_bytes(16));
    }
    return $nonce;
}

/**
 * Response headers for every page that renders HTML. Must run before any
 * output, so both render_page() and render_panel() call it first.
 *
 * The portal needs no JavaScript of its own, so the policy is as close to
 * nothing-allowed as a working page gets: no scripts, no frames, no
 * outside requests, and the only inline style is the nonce'd block below.
 * Enabling hCaptcha necessarily opens the holes it needs, and nothing more.
 */
function portal_security_headers(): void
{
    if (headers_sent()) {
        return;
    }

    $nonce = style_nonce();
    $csp = [
        "default-src 'none'",
        "img-src 'self'",
        "style-src 'nonce-{$nonce}'",
        "form-action 'self'",
        "base-uri 'none'",
        "frame-ancestors 'none'",
    ];

    if (function_exists('hcaptcha_enabled') && hcaptcha_enabled()) {
        // The widget loads its own script, frames the challenge and styles
        // itself inline, none of which it lets us nonce.
        $csp[1] = "img-src 'self' https://*.hcaptcha.com";
        $csp[2] = "style-src 'nonce-{$nonce}' 'unsafe-inline' https://*.hcaptcha.com";
        $csp[] = "script-src https://js.hcaptcha.com https://*.hcaptcha.com";
        $csp[] = "frame-src https://*.hcaptcha.com https://hcaptcha.com";
        $csp[] = "connect-src https://*.hcaptcha.com";
    }

    header('Content-Security-Policy: ' . implode('; ', $csp));
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY'); // For anything too old for frame-ancestors.
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');

    // These pages carry account details, memos and confirmation codes, so
    // they must not be left in a shared browser's cache or in a proxy.
    header('Cache-Control: no-store, max-age=0');

    // Nothing here is PHP-specific information a client needs.
    header_remove('X-Powered-By');
}

function render_page(string $title, string $bodyHtml): void
{
    portal_security_headers();
    $css = render_theme_css();
    ?>
<!DOCTYPE html>
<?= render_html_tag() ?>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($title . ' - ' . portal_title()) ?></title>
<link rel="icon" href="assets/warden-logo.svg" type="image/svg+xml">
<style nonce="<?= htmlspecialchars(style_nonce()) ?>">
<?= $css ?>
    body { display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 1em; }
    .wrap { width: 100%; max-width: 420px; text-align: center; }
    .corner { position: fixed; top: 1em; right: 1em; }
</style>
</head>
<body>
<div class="wrap">
<span class="corner"><?= render_theme_toggle() ?></span>
<a class="brand" href="index.php"><img src="assets/warden-logo.svg" alt=""><span><?= htmlspecialchars(portal_title()) ?></span></a>
<div class="card card-left"><?= $bodyHtml ?></div>
</div>
</body>
</html>
    <?php
}

/**
 * Wrapper for the logged-in dashboard: adds a top nav bar (with the
 * logged-in nick + logout link) instead of the centered single-purpose
 * layout used by the emailed-link pages above.
 */
function render_panel_page(string $title, string $nick, string $bodyHtml): void
{
    portal_security_headers();
    $navItems = [
        'dashboard.php'          => 'Account',
        'cert.php'               => 'Certificates',
        'memos.php'              => 'Memos',
        'hostserv-request.php'   => 'Vhost',
        'access.php'             => 'Channel access',
        'akick.php'              => 'Channel akick',
        'channel-settings.php'   => 'Channel settings',
        'channel-modes.php'      => 'Channel modes',
        'akill.php'              => 'AKILL (oper)',
        'drop.php'               => 'Drop',
    ];
    $current = basename($_SERVER['SCRIPT_NAME']);
    $navHtml = '';
    foreach ($navItems as $href => $label) {
        $activeClass = $href === $current ? ' class="active"' : '';
        $navHtml .= '<a href="' . htmlspecialchars($href) . '"' . $activeClass . '>' . htmlspecialchars($label) . '</a>';
    }
    $css = render_theme_css();
    ?>
<!DOCTYPE html>
<?= render_html_tag() ?>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($title . ' - ' . portal_title()) ?></title>
<link rel="icon" href="assets/warden-logo.svg" type="image/svg+xml">
<style nonce="<?= htmlspecialchars(style_nonce()) ?>">
<?= $css ?>
    header {
        display: flex;
        align-items: center;
        gap: 1.5em;
        padding: 0.75em 1.5em;
        background: var(--bg-card);
        border-bottom: 1px solid var(--border);
        flex-wrap: wrap;
    }
    nav { flex: 1; display: flex; gap: 1.2em; flex-wrap: wrap; }
    nav a { color: var(--text-dim); text-decoration: none; font-size: 0.92em; }
    nav a.active, nav a:hover { color: var(--text); }
    header .whoami { color: var(--text-dim); font-size: 0.92em; white-space: nowrap; }
    header .whoami strong { color: var(--text); }
    main { max-width: 720px; margin: 2em auto; padding: 0 1em; }
</style>
</head>
<body>
<header>
<a class="navbrand" href="dashboard.php"><img src="assets/warden-logo.svg" alt=""><span><?= htmlspecialchars(portal_title()) ?></span></a>
<nav><?= $navHtml ?></nav>
<span class="whoami">Logged in as <strong><?= htmlspecialchars($nick) ?></strong> &middot; <a href="logout.php">Log out</a></span>
<?= render_theme_toggle() ?>
</header>
<main>
<div class="card"><?= $bodyHtml ?></div>
</main>
</body>
</html>
    <?php
}

/**
 * Channel picker: fetches NickServ ALIST (the channels the logged-in
 * account has any access on -- founder, successor, or a real access
 * entry) and renders them as clickable pills linking to the current page
 * with ?channel=X, mirroring webcpanel's channel-button row.
 *
 * ALIST's output shape depends on the ACCOUNT'S OWN "nickserv/set/layout"
 * preference (FLEXIBLE/FIXED/MONOSPACE -- see ListFormatter::SendTo() in
 * src/misc.cpp), not something we control:
 *  - FLEXIBLE: "1: #channel = Founder" (one templated line per entry)
 *  - FIXED/MONOSPACE: a padded, aligned multi-column table with its own
 *    header row instead, entirely different shape.
 * Rather than parsing three different formats, just pull out any
 * "#channel"-shaped token from each line -- channel names always appear
 * as "#name" regardless of layout, so this works across all three
 * without caring which one the account uses.
 */
/**
 * Fetches NickServ ALIST and extracts channel names, optionally limited
 * to ones the account founders (line contains the word "Founder" --
 * works across FLEXIBLE/FIXED/MONOSPACE since that word appears in the
 * access portion of the line regardless of layout).
 *
 * @return string[]
 */
function warden_alist_channels(string $nick, bool $founderOnly = false): array
{
    try {
        $lines = warden_rpc_command($nick, 'NickServ', ['ALIST']);
    } catch (WardenRpcException $e) {
        return [];
    }

    $channels = [];
    foreach ($lines as $line) {
        if ($founderOnly && !preg_match('/\bFounder\b/i', $line)) {
            continue;
        }
        if (preg_match('/(#\S+)/', $line, $m)) {
            $channels[] = rtrim($m[1], '.,;:');
        }
    }
    return $channels;
}

function render_channel_picker(string $nick, string $currentChannel = ''): string
{
    $channels = warden_alist_channels($nick);

    if (empty($channels)) {
        return '<p class="note">You don\'t have access on any channels yet.</p>';
    }

    $current = basename($_SERVER['SCRIPT_NAME']);
    $html = '<div class="pills">';
    foreach ($channels as $chan) {
        $activeClass = strcasecmp($chan, $currentChannel) === 0 ? ' active' : '';
        $html .= '<a class="pill' . $activeClass . '" href="' . $current . '?channel=' . urlencode($chan) . '">'
            . htmlspecialchars($chan) . '</a>';
    }
    return $html . '</div>';
}

/**
 * Sub-nav shown at the top of every channel-scoped page (access, akick,
 * settings, modes, drop), preserving the currently selected channel
 * across them -- mirrors webcpanel's per-channel sidebar.
 */
function render_channel_subnav(string $channel): string
{
    if ($channel === '') {
        return '';
    }
    $items = [
        'channel-settings.php' => 'Settings',
        'access.php'           => 'Access',
        'akick.php'            => 'Akick',
        'channel-modes.php'    => 'Modes',
        'drop.php'             => 'Drop',
    ];
    $current = basename($_SERVER['SCRIPT_NAME']);
    $channelParam = urlencode($channel);
    $html = '<p class="note mb1">Channel: <strong>' . htmlspecialchars($channel) . '</strong> &mdash; ';
    $links = [];
    foreach ($items as $href => $label) {
        if ($href === $current) {
            $links[] = '<strong>' . htmlspecialchars($label) . '</strong>';
        } else {
            $links[] = '<a href="' . $href . '?channel=' . $channelParam . '">' . htmlspecialchars($label) . '</a>';
        }
    }
    return $html . implode(' &middot; ', $links) . '</p>';
}

/**
 * Renders Warden's INFO-style "Label: value" reply lines as an actual
 * table instead of a raw <pre> dump. Lines that don't match the
 * "Label: value" shape (e.g. the leading "Information about nick X:"
 * header, or a freeform sentence) are rendered as plain notes instead,
 * in their original position -- consecutive matching lines are grouped
 * into a single table.
 */
function render_info_lines(array $lines): string
{
    $html = '';
    $rows = [];

    $flushRows = function () use (&$rows, &$html) {
        if (empty($rows)) {
            return;
        }
        $html .= '<table>';
        foreach ($rows as [$label, $value]) {
            $html .= '<tr><td>' . htmlspecialchars($label) . '</td><td>' . htmlspecialchars($value) . '</td></tr>';
        }
        $html .= '</table>';
        $rows = [];
    };

    foreach ($lines as $line) {
        if (preg_match('/^\s*([A-Za-z][A-Za-z0-9 ]{1,40}):\s+(.+)$/', $line, $m)) {
            $rows[] = [$m[1], $m[2]];
        } else {
            $flushRows();
            if (trim($line) !== '') {
                $html .= '<p class="note">' . htmlspecialchars($line) . '</p>';
            }
        }
    }
    $flushRows();

    return $html;
}

/**
 * Parses a column-aligned list reply (ACCESS VIEW, AKICK VIEW, AKILL
 * VIEW, ...): columns are separated by two or more spaces and data rows
 * start with the entry number. Long rows wrap onto indented continuation
 * lines (where depends on the column widths), so those are joined back
 * onto their row. Returns one array of cells per row.
 */
function parse_list_rows(array $lines): array
{
    $rows = [];
    $inRows = false;
    foreach ($lines as $line) {
        if (preg_match('/^\s*\d+\s{2,}/', $line)) {
            $rows[] = preg_split('/\s{2,}/', trim($line));
            $inRows = true;
        } elseif ($inRows && preg_match('/^\s+\S/', $line)) {
            $last = array_key_last($rows);
            $rows[$last] = array_merge($rows[$last], preg_split('/\s{2,}/', trim($line)));
        } elseif (!preg_match('/^\s/', $line)) {
            $inRows = false;
        }
    }
    return $rows;
}

/** A modal popup; clicking outside it goes to $closeHref. */
function render_popup(string $bodyHtml, string $closeHref): string
{
    return '<a class="overlay" href="' . htmlspecialchars($closeHref) . '" aria-label="Close"></a>'
        . '<div class="popup" role="dialog" aria-modal="true">' . $bodyHtml . '</div>';
}

/**
 * A confirmation popup: $questionHtml, then Cancel (back to $closeHref)
 * and a red button posting $fields to $actionUrl.
 */
function render_confirm_popup(string $questionHtml, string $closeHref, string $actionUrl, array $fields, string $button = 'Delete'): string
{
    $hidden = '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token()) . '">';
    foreach ($fields as $name => $value) {
        $hidden .= '<input type="hidden" name="' . htmlspecialchars($name) . '" value="' . htmlspecialchars($value) . '">';
    }
    return render_popup('<p>' . $questionHtml . ' This cannot be undone.</p>'
        . '<form method="post" action="' . htmlspecialchars($actionUrl) . '" class="popup-actions">' . $hidden
        . '<a class="pill" href="' . htmlspecialchars($closeHref) . '">Cancel</a>'
        . '<button type="submit" class="danger">' . htmlspecialchars($button) . '</button></form>', $closeHref);
}

/** A small inline form with one button per [action => [label, class]]. */
function render_row_buttons(string $actionUrl, array $fields, array $buttons): string
{
    $html = '<form method="post" action="' . htmlspecialchars($actionUrl) . '">'
        . '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token()) . '">';
    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . htmlspecialchars($name) . '" value="' . htmlspecialchars($value) . '">';
    }
    foreach ($buttons as $action => [$label, $class]) {
        $html .= '<button type="submit" name="action" value="' . htmlspecialchars($action) . '"'
            . ($class ? ' class="' . $class . '"' : '') . '>' . htmlspecialchars($label) . '</button>';
    }
    return $html . '</form>';
}
