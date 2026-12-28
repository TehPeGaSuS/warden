<?php
/**
 * Abuse controls for register.php, the only page that acts for a nick
 * nobody has authenticated as. Every other page is either behind
 * require_login() or driven by a code from an email.
 *
 * Deliberately self-contained: no JavaScript, no images, no third-party
 * service, and no state outside the session and one directory.
 */

require_once __DIR__ . '/session.php';

/** Attempts allowed per address, and the window they are counted over. */
function register_limit(): int
{
    return defined('PORTAL_REGISTER_LIMIT') ? max(1, (int)PORTAL_REGISTER_LIMIT) : 5;
}

function register_window(): int
{
    return defined('PORTAL_REGISTER_WINDOW') ? max(60, (int)PORTAL_REGISTER_WINDOW) : 3600;
}

function portal_state_dir(): string
{
    $dir = defined('PORTAL_STATE_DIR') ? PORTAL_STATE_DIR : sys_get_temp_dir() . '/warden-portal';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir;
}

/**
 * The question shown on the form. Held in the session so the answer never
 * travels with the page, and reused until it is answered correctly, so
 * reloading the form does not hand out a fresh question each time.
 */
function captcha_question(): string
{
    session_boot();
    if (empty($_SESSION['captcha_q'])) {
        $a = random_int(2, 9);
        $b = random_int(2, 9);
        $_SESSION['captcha_q'] = sprintf('What is %d + %d?', $a, $b);
        $_SESSION['captcha_a'] = $a + $b;
    }
    return $_SESSION['captcha_q'];
}

function captcha_check(string $answer): bool
{
    session_boot();
    if (!isset($_SESSION['captcha_a'])) {
        return false;
    }
    $ok = ctype_digit($answer) && (int)$answer === (int)$_SESSION['captcha_a'];
    if ($ok) {
        // One question, one use: a correct answer is not a free pass for
        // every later submission in the same session.
        unset($_SESSION['captcha_q'], $_SESSION['captcha_a']);
    }
    return $ok;
}

/* ------------------------------------------------------------------ *
 * Attempt counting
 *
 * One file per bucket under PORTAL_STATE_DIR, holding the timestamps
 * still inside the window. Buckets are hashed, so the directory does not
 * become a list of who did what from where.
 * ------------------------------------------------------------------ */

function rate_file(string $bucket): string
{
    return portal_state_dir() . '/' . hash('sha256', $bucket);
}

/** The attempts in this bucket still inside $window seconds. */
function rate_attempts(string $bucket, int $window): array
{
    $file = rate_file($bucket);
    if (!is_file($file)) {
        return [];
    }
    $cutoff = time() - $window;
    $stamps = array_map('intval', array_filter(explode("\n", (string)@file_get_contents($file))));
    return array_values(array_filter($stamps, static fn(int $t): bool => $t > $cutoff));
}

/** True while this bucket has attempts left. Records nothing. */
function rate_ok(string $bucket, int $limit, int $window): bool
{
    return count(rate_attempts($bucket, $window)) < $limit;
}

/** Records one attempt in this bucket. */
function rate_record(string $bucket, int $window): void
{
    $stamps = rate_attempts($bucket, $window);
    $stamps[] = time();
    $file = rate_file($bucket);
    @file_put_contents($file, implode("\n", $stamps) . "\n", LOCK_EX);
    @chmod($file, 0600);
}

/** Forgets a bucket, e.g. after the password finally was right. */
function rate_clear(string $bucket): void
{
    @unlink(rate_file($bucket));
}

function client_ip(): string
{
    // Behind Cloudflare or any other proxy this is only right if the web
    // server rewrites it (mod_remoteip / realip); see deploy/.
    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}

/* ------------------------------------------------------------------ *
 * Registration limit
 * ------------------------------------------------------------------ */

/** True while this address may still register. Records nothing. */
function register_rate_ok(): bool
{
    return rate_ok('reg|' . client_ip(), register_limit(), register_window());
}

/**
 * Records one registration attempt, successful or not: what is being
 * limited is how often an address can make Warden create an account or
 * send mail.
 */
function register_rate_record(): void
{
    rate_record('reg|' . client_ip(), register_window());
}

/* ------------------------------------------------------------------ *
 * Login limit
 *
 * Counted two ways: by address, so one source cannot work through a list
 * of accounts, and by account, so a spread-out attack cannot work through
 * a list of passwords for one account. Only failures count, and a
 * successful login forgets both, so normal use never meets the limit.
 *
 * Warden itself does not throttle warden.checkCredentials, so without
 * this a password could be guessed at HTTP speed.
 * ------------------------------------------------------------------ */

/** Failures allowed for one account before it is refused for a while. */
function login_limit(): int
{
    return defined('PORTAL_LOGIN_LIMIT') ? max(1, (int)PORTAL_LOGIN_LIMIT) : 10;
}

/**
 * Failures allowed from one address. Higher than the per-account limit on
 * purpose: a university, a mobile carrier or anything behind one NAT shares
 * an address, and a handful of people mistyping passwords must not lock the
 * rest out.
 */
function login_ip_limit(): int
{
    return defined('PORTAL_LOGIN_IP_LIMIT') ? max(1, (int)PORTAL_LOGIN_IP_LIMIT) : 30;
}

function login_window(): int
{
    return defined('PORTAL_LOGIN_WINDOW') ? max(60, (int)PORTAL_LOGIN_WINDOW) : 900;
}

/** The delay added to every failed login, to slow a guessing run down. */
function login_failure_delay(): float
{
    return defined('PORTAL_LOGIN_DELAY') ? max(0, (float)PORTAL_LOGIN_DELAY) : 1.0;
}

/**
 * Both buckets for a login attempt: the account (keyed on the lower-cased
 * nick, since that is what was typed) and the address.
 *
 * @return array<string, int> bucket => its limit
 */
function login_buckets(string $nick): array
{
    return [
        'login-nick|' . strtolower($nick) => login_limit(),
        'login-ip|' . client_ip()         => login_ip_limit(),
    ];
}

function login_rate_ok(string $nick): bool
{
    foreach (login_buckets($nick) as $bucket => $limit) {
        if (!rate_ok($bucket, $limit, login_window())) {
            return false;
        }
    }
    return true;
}

function login_rate_record_failure(string $nick): void
{
    foreach (array_keys(login_buckets($nick)) as $bucket) {
        rate_record($bucket, login_window());
    }

    // A wrong password always costs a moment, limit reached or not: it makes
    // a guessing run slow long before it is refused outright.
    $delay = login_failure_delay();
    if ($delay > 0) {
        usleep((int)($delay * 1000000));
    }
}

/** Forgets both buckets once the password was right. */
function login_rate_clear(string $nick): void
{
    foreach (array_keys(login_buckets($nick)) as $bucket) {
        rate_clear($bucket);
    }
}

/* ------------------------------------------------------------------ *
 * Honeypot and dwell time
 *
 * A field real people never see (hidden with CSS, named like something a
 * form would plausibly ask for) and the time the form was handed out.
 * A human leaves the field empty, because their browser does not draw it,
 * and takes more than a moment to fill the rest in. Neither is a puzzle
 * for the user to solve, and neither stops a bot written for this page in
 * particular -- they stop the bulk kind that fills in every input it finds.
 * ------------------------------------------------------------------ */

/** The seconds a form must have been on screen before it may be sent. */
function form_min_seconds(): int
{
    return defined('PORTAL_FORM_MIN_SECONDS') ? max(0, (int)PORTAL_FORM_MIN_SECONDS) : 5;
}

/** The hidden field and the timestamp, to put inside the form. */
function render_honeypot(): string
{
    session_boot();
    $_SESSION['form_shown'] = time();

    // aria-hidden and tabindex keep it away from screen readers and from
    // anyone tabbing through the form, so only something reading the HTML
    // itself ever finds it.
    return '<div class="hp" aria-hidden="true">'
        . '<label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>'
        . '</div>';
}

/** False when the submission looks automated. */
function honeypot_ok(): bool
{
    session_boot();
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        return false;
    }

    $shown = (int)($_SESSION['form_shown'] ?? 0);
    return $shown > 0 && (time() - $shown) >= form_min_seconds();
}

/* ------------------------------------------------------------------ *
 * Captcha
 *
 * Two kinds. The default is an arithmetic question answered from the
 * session: no JavaScript, no third-party service, nothing to configure.
 * With PORTAL_HCAPTCHA_SITEKEY and PORTAL_HCAPTCHA_SECRET set, hCaptcha is
 * used instead, with its documented noscript fallback so the page still
 * works with JavaScript off. reCAPTCHA is deliberately not supported: it
 * has no no-JavaScript path at all.
 *
 * Either way the check happens on this server; nothing trusts the browser.
 * ------------------------------------------------------------------ */

function hcaptcha_enabled(): bool
{
    return defined('PORTAL_HCAPTCHA_SITEKEY') && defined('PORTAL_HCAPTCHA_SECRET')
        && PORTAL_HCAPTCHA_SITEKEY !== '' && PORTAL_HCAPTCHA_SECRET !== '';
}

/** The captcha markup to put inside the form. */
function render_captcha(): string
{
    if (!hcaptcha_enabled()) {
        return '<label>' . htmlspecialchars(captcha_question())
            . ' <input type="text" name="captcha" inputmode="numeric" autocomplete="off" required></label>';
    }

    $key = htmlspecialchars(PORTAL_HCAPTCHA_SITEKEY);
    return '<div class="h-captcha" data-sitekey="' . $key . '"></div>'
        . '<script src="https://js.hcaptcha.com/1/api.js" async defer></script>'
        . '<noscript>'
        . '<iframe src="https://hcaptcha.com/captcha/v1/' . $key . '/challenge?nojs=true"'
        . ' height="422" width="302" class="hcaptcha-frame" title="hCaptcha"></iframe>'
        . '<textarea name="h-captcha-response" rows="3" cols="40"'
        . ' placeholder="Paste the code the box above gives you"></textarea>'
        . '</noscript>';
}

/** Verifies whatever the form sent back. */
function captcha_verify(): bool
{
    if (!hcaptcha_enabled()) {
        return captcha_check(trim((string)($_POST['captcha'] ?? '')));
    }

    $response = trim((string)($_POST['h-captcha-response'] ?? ''));
    if ($response === '') {
        return false;
    }

    $ch = curl_init('https://api.hcaptcha.com/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'secret'   => PORTAL_HCAPTCHA_SECRET,
            'response' => $response,
            'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $body = curl_exec($ch);
    curl_close($ch);

    if ($body === false) {
        // hCaptcha unreachable: refuse rather than let everything through.
        return false;
    }

    $data = json_decode((string)$body, true);
    return is_array($data) && !empty($data['success']);
}

/** What to tell the user when the captcha did not pass. */
function captcha_error(): string
{
    return hcaptcha_enabled()
        ? 'The captcha was not completed, please try it again.'
        : 'That answer was not right, please try the question again.';
}
