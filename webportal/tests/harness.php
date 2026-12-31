<?php
/**
 * Web portal end-to-end checks. Run through tests/run.sh, which starts
 * Warden and the PHP server and sets the environment this expects.
 *
 * Every check here exists because the portal reads Warden's replies as human
 * text: a reworded notice in Warden silently breaks a page, and nothing else
 * in CI notices. Each failure prints what was expected and what Warden
 * actually said, so the fix is usually obvious from the report alone.
 *
 * Exit status: 0 if every check passed, 1 if any failed.
 */

$work = getenv('HARNESS_WORK');
$base = getenv('HARNESS_BASE');
if (!$work || !$base) {
    fwrite(STDERR, "harness: HARNESS_WORK and HARNESS_BASE must be set (run tests/run.sh)\n");
    exit(2);
}

require_once $work . '/lib/rpc.php';

$checks = 0;
$failures = [];

/** Records the outcome of one check and prints it in TAP-ish form. */
function check(string $name, bool $ok, string $detail = ''): bool
{
    global $checks, $failures;

    $checks++;
    if ($ok) {
        printf("ok %d - %s\n", $checks, $name);
        return true;
    }

    printf("not ok %d - %s\n", $checks, $name);
    if ($detail !== '') {
        foreach (explode("\n", rtrim($detail)) as $line) {
            printf("    %s\n", $line);
        }
    }
    $failures[] = $name;
    return false;
}

/** Formats reply lines for a failure report. */
function reply_detail(string $expected, array $lines): string
{
    $out = "the page parses " . $expected . "; Warden replied:\n";
    foreach ($lines as $line) {
        $out .= "  | " . str_replace(["\x02", "\x1f", "\x03"], ['', '', ''], $line) . "\n";
    }
    return $out;
}

function fatal(string $message): void
{
    fwrite(STDERR, "harness: " . $message . "\n");
    exit(2);
}

// ------------------------------------------------------------- HTTP ------

/**
 * Fetches a portal page. Each $jar is one browser: pass the same file to
 * stay logged in across requests.
 */
function http(string $path, ?array $post = null, ?string $jar = null): array
{
    global $base;

    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 20,
    ]);
    if ($jar !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $jar);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $jar);
    }
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    }

    $raw = curl_exec($ch);
    if ($raw === false) {
        fatal("could not fetch " . $path . ": " . curl_error($ch));
    }
    $headerLength = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return [
        'status' => $status,
        'headers' => substr($raw, 0, $headerLength),
        'body' => substr($raw, $headerLength),
    ];
}

/** Pulls the CSRF token out of a rendered form. */
function csrf(string $body): string
{
    if (!preg_match('/name="csrf"\s+value="([^"]+)"/', $body, $m)) {
        fatal("no CSRF token in the page; the portal did not render a form");
    }
    return $m[1];
}

/** Strips tags and collapses whitespace, for matching rendered text. */
function text(string $body): string
{
    return preg_replace('/\s+/', ' ', strip_tags($body));
}

// ------------------------------------------------------------- seed ------

$user = 'ciowner';
$other = 'cimember';
$pass = 'harness-password-1';
$chan = '#ciharness';
$flagged = 'ciflagged';

/** Registers and confirms an account, returning its reply lines. */
function seed_account(string $nick, string $pass): array
{
    $reply = warden_rpc_command($nick, 'NickServ', ['REGISTER', $pass, $nick . '@example.com']);

    // The same pattern public/register.php uses to offer a Confirm button.
    $text = implode(' ', $reply);
    if (!preg_match('/CONFIRM REGISTER\s+(\S+)/i', $text, $m)) {
        return $reply; // Reported by the caller's check.
    }
    $code = rtrim(str_replace("\x02", '', $m[1]), '.');
    warden_rpc_command($nick, 'NickServ', ['CONFIRM', 'REGISTER', $code]);

    return $reply;
}

$reply = seed_account($user, $pass);
check(
    'NickServ REGISTER still offers a confirmation code the way register.php reads it',
    (bool) preg_match('/CONFIRM REGISTER\s+(\S+)/i', implode(' ', $reply)),
    reply_detail('a line containing "CONFIRM REGISTER <code>"', $reply)
);

seed_account($other, $pass);
seed_account($flagged, $pass);

$reply = warden_rpc_command($user, 'ChanServ', ['REGISTER', $chan]);
check(
    'ChanServ REGISTER succeeds for a confirmed account',
    (bool) preg_match('/registered/i', implode(' ', $reply)),
    reply_detail('a confirmation that ' . $chan . ' was registered', $reply)
);

warden_rpc_command($user, 'ChanServ', ['ACCESS', $chan, 'ADD', $other, '5']);
// A second entry owned by cs_flags, not cs_access. ACCESS VIEW hides entries
// from other access systems unless ALL is given, so a channel migrated to
// FLAGS used to show an empty access page; this entry is what proves the
// page asks for every system.
warden_rpc_command($user, 'ChanServ', ['FLAGS', $chan, 'MODIFY', $flagged, '+ov']);
warden_rpc_command($other, 'MemoServ', ['SEND', $user, 'harness memo body']);
warden_rpc_command($user, 'NickServ', ['CERT', 'ADD', str_repeat('ab', 32)]);

// ------------------------------------------------------------ pages ------

$jar = $work . '/cookies.txt';

$res = http('/login.php', null, $jar);
check('login.php renders',
    $res['status'] === 200 && str_contains($res['body'], 'name="password"')
        && str_contains($res['body'], 'name="csrf"'),
    'expected: HTTP 200 with a login form carrying a CSRF token' . "\n" . 'got: HTTP ' . $res['status']);

check('pages send a Content-Security-Policy that allows no scripts',
    (bool) preg_match('/^content-security-policy:.*script-src/mi', $res['headers'])
        || (bool) preg_match("/^content-security-policy:.*default-src 'none'/mi", $res['headers']),
    "expected: a Content-Security-Policy header\ngot headers:\n" . rtrim($res['headers']));

$bare = http('/login.php', ['nick' => $user, 'password' => $pass], $work . '/cookies-bare.txt');
check('a login posted without a CSRF token is refused',
    $bare['status'] === 400,
    "expected: HTTP 400 from csrf_check()\ngot: HTTP " . $bare['status'] . "\n" . substr(text($bare['body']), 0, 200));

$res = http('/login.php', ['csrf' => csrf($res['body']), 'nick' => $user, 'password' => 'wrong-password'], $jar);
check('a wrong password is refused',
    stripos(text($res['body']), 'incorrect') !== false,
    "expected: an \"incorrect password\" message\ngot: " . substr(text($res['body']), 0, 400));

$res = http('/login.php', null, $jar);
$res = http('/login.php', ['csrf' => csrf($res['body']), 'nick' => $user, 'password' => $pass], $jar);
if (!check('the right password logs in',
        $res['status'] === 302,
        "expected: HTTP 302 to the dashboard\ngot: HTTP " . $res['status'] . "\n" . substr(text($res['body']), 0, 400))) {
    fwrite(STDERR, "harness: cannot check the logged-in pages without a login\n");
    printf("\n%d checks, %d failed\n", $checks, count($failures));
    exit(1);
}

$res = http('/dashboard.php', null, $jar);
$dash = text($res['body']);
check('dashboard.php renders for a logged-in account',
    $res['status'] === 200 && stripos($dash, $user) !== false,
    "expected: HTTP 200 mentioning " . $user . "\ngot: HTTP " . $res['status'] . "\n" . substr($dash, 0, 400));

$pick = http('/access.php', null, $jar);
check('the channel picker lists the channels NickServ ALIST reports',
    str_contains($pick['body'], $chan),
    "expected: " . $chan . " in the channel picker (lib/layout.php parses NS ALIST)\n"
    . reply_detail('a table of channels', warden_rpc_command($user, 'NickServ', ['ALIST'])));

$pick = http('/drop.php', null, $jar);
check('the founder-only channel picker keeps channels ALIST marks as Founder',
    str_contains($pick['body'], $chan),
    "expected: " . $chan . " in drop.php's picker, which keeps only Founder rows\n"
    . reply_detail('a table with a Founder column', warden_rpc_command($user, 'NickServ', ['ALIST'])));

check('dashboard.php finds the account details NickServ INFO reports',
    // A parse failure falls back to printing the raw reply, so match the
    // table cell the parser builds, not text that appears either way.
    (bool) preg_match('/<td>Email address<\/td><td>' . preg_quote($user, '/') . '@example\.com<\/td>/', $res['body']),
    "expected: account details parsed out of NS INFO (lib/layout.php key/value parser)\n"
    . reply_detail('a "Field: value" list', warden_rpc_command($user, 'NickServ', ['INFO', $user, 'ALL'])));

check('dashboard.php finds the settings NickServ INFO lists as "Options:"',
    // PRIVATE is on for a fresh account, so its box must come back checked.
    (bool) preg_match('/name="opt_PRIVATE"\s+checked/', $res['body']),
    "expected: at least one setting checkbox parsed from the Options: line\n"
    . reply_detail('a line starting with "Options:"', warden_rpc_command($user, 'NickServ', ['INFO', $user, 'ALL'])));

$res = http('/access.php?channel=' . urlencode($chan), null, $jar);
check('access.php lists entries owned by another access system (FLAGS)',
    (bool) preg_match('/<td>' . preg_quote($flagged, '/') . '<\/td>/', $res['body']),
    reply_detail('a row for ' . $flagged . ', which ACCESS VIEW only shows with ALL',
        warden_rpc_command($user, 'ChanServ', ['ACCESS', $chan, 'VIEW', '*', 'ALL'])));

check('access.php parses the ChanServ ACCESS LIST table',
    (bool) preg_match('/<td>' . preg_quote($other, '/') . '<\/td>/', $res['body']),
    "expected: " . $other . " listed as an access entry (lib/layout.php table parser)\n"
    . reply_detail('a numbered table', warden_rpc_command($user, 'ChanServ', ['ACCESS', $chan, 'LIST'])));

$res = http('/memos.php', null, $jar);
check('memos.php parses the MemoServ LIST table',
    (bool) preg_match('/<td>' . preg_quote($other, '/') . '(<span class="badge">new<\/span>|\s)*<\/td>/', $res['body']),
    "expected: a memo from " . $other . " in the list (public/memos.php)\n"
    . reply_detail('a numbered memo list', warden_rpc_command($user, 'MemoServ', ['LIST'])));

$res = http('/memos.php', ['csrf' => csrf($res['body']), 'action' => 'read', 'num' => '1'], $jar);
check('memos.php parses a single memo for reading',
    // The popup only renders when parse_memo_read() understood the reply; the
    // page shows the raw reply either way, so match the popup, not the text.
    (bool) preg_match('/<div class="popup-title">\s*' . preg_quote($other, '/') . '\s*<\/div>/', $res['body'])
        && str_contains($res['body'], 'popup-text'),
    "expected: a popup with " . $other . " as the sender (public/memos.php reads \"Memo N from X (date).\")\n"
    . reply_detail('a memo header line then the body', warden_rpc_command($user, 'MemoServ', ['READ', '1'])));

$res = http('/cert.php', null, $jar);
check('cert.php parses the NickServ CERT LIST output',
    (bool) preg_match('/<span class="mono">' . str_repeat('ab', 32) . '<\/span>/i', $res['body']),
    "expected: the fingerprint in the list (public/cert.php)\n"
    . reply_detail('a fingerprint list', warden_rpc_command($user, 'NickServ', ['CERT', 'LIST'])));

$res = http('/channel-settings.php?channel=' . urlencode($chan), null, $jar);
check('channel-settings.php finds the settings ChanServ INFO lists as "Options:"',
    (bool) preg_match('/name="opt_PEACE"\s+checked/', $res['body']),
    "expected: at least one setting parsed from the Options: line\n"
    . reply_detail('a line starting with "Options:"', warden_rpc_command($user, 'ChanServ', ['INFO', $chan, 'ALL'])));

$res = http('/drop.php', null, $jar);
$res = http('/drop.php', ['csrf' => csrf($res['body']), 'action' => 'ask_channel', 'channel' => $chan], $jar);
check('drop.php finds the confirmation code ChanServ DROP asks for',
    (bool) preg_match('/name="code"\s+value="\S+"/', $res['body']),
    "expected: a confirmation code parsed out of the DROP reply (public/drop.php)\n"
    . reply_detail('a reply naming "DROP <channel> <code>"', warden_rpc_command($user, 'ChanServ', ['DROP', $chan])));

// Registration is the one page that acts for a nick nobody has logged in as.
$fresh = 'cifresh';
$anon = $work . '/cookies-anon.txt';
$res = http('/register.php', null, $anon);
if (check('register.php renders', $res['status'] === 200 && str_contains($res['body'], 'name="csrf"'),
        'expected: HTTP 200 with a registration form' . "\n" . 'got: HTTP ' . $res['status'])) {
    $form = ['csrf' => csrf($res['body']), 'nick' => $fresh, 'email' => $fresh . '@example.com',
             'password' => $pass, 'password2' => $pass, 'website' => ''];
    // The default captcha is an arithmetic question; solve whichever one the
    // page asked, so the harness does not need hCaptcha.
    if (preg_match('/name="captcha"/', $res['body'])
        && preg_match('/What is (\d+) \+ (\d+)\?/', text($res['body']), $m)) {
        $form['captcha'] = (string) ((int) $m[1] + (int) $m[2]);
    }
    $res = http('/register.php', $form, $anon);
    check('register.php registers a nick and offers the confirmation step',
        (bool) preg_match('/action="confirm-register\.php"/', $res['body'])
            && (bool) preg_match('/name="code"\s+value="\S+"/', $res['body']),
        "expected: a page saying the nick was registered\ngot: " . substr(text($res['body']), 0, 500));
}

printf("\n%d checks, %d failed\n", $checks, count($failures));
if ($failures) {
    printf("failed: %s\n", implode('; ', $failures));
    exit(1);
}
exit(0);
