<?php
/**
 * GET/POST /register.php (nick, password, password2, email, captcha)
 *
 * Registers a new nickname. warden.command's "source" accepts a nick that
 * is not registered yet, as long as the IRCd considers it valid, and
 * rpc_user.cpp then runs the command as that nick with no account, like an
 * unidentified user (anope/anope#615). NickServ REGISTER takes its nick
 * from source.GetNick(), so that is the whole mechanism.
 *
 * This is the only page that acts for a nick nobody has authenticated as,
 * so it carries a captcha and a per-IP limit of its own. Everything after
 * the register call is Warden's own reply: the page never decides what the
 * network's nickserv:registration policy is.
 */

require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/layout.php';
require_once __DIR__ . '/../lib/abuse.php';

if (current_nick() !== null) {
    header('Location: dashboard.php');
    exit;
}

$error = null;
$done = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $nick = trim($_POST['nick'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $password2 = (string)($_POST['password2'] ?? '');
    $email = trim($_POST['email'] ?? '');

    if (!honeypot_ok()) {
        // Looks automated: a field only something reading the HTML can see
        // was filled in, or the form came back too fast to have been typed.
        // Say nothing specific about why.
        $error = 'Your registration could not be processed. Please try again.';
    } elseif (!captcha_verify()) {
        $error = captcha_error();
    } elseif ($nick === '' || $password === '') {
        $error = 'Please fill in a nickname and a password.';
    } elseif ($password !== $password2) {
        $error = 'The two passwords do not match.';
    } elseif (!register_rate_ok()) {
        // Counted before Warden is called, so a flood can't make it send mail.
        $error = 'Too many registrations have been attempted from your address. Please try again later.';
    } else {
        try {
            $args = ['REGISTER', $password];
            if ($email !== '') {
                $args[] = $email;
            }
            $reply = warden_rpc_command($nick, 'NickServ', $args);
            register_rate_record();
            $done = ['nick' => $nick, 'lines' => array_map('warden_clean_text', $reply)];
        } catch (WardenRpcException $e) {
            register_rate_record();
            $error = match ($e->rpcCode) {
                -32099 => 'That nickname cannot be used on this network.',
                default => 'Registration failed: ' . $e->getMessage(),
            };
        }
    }
}

if ($done !== null) {
    $text = implode(' ', $done['lines']);

    // With registration = "disable", ns_register is not loaded, so Warden
    // answers "Unknown command <the whole line>" -- which includes the
    // password the user just typed. Never put that on the page.
    if (warden_reply_contains($done['lines'], 'Unknown command')) {
        render_page('Register', '<p class="error">Registration is not available on this network.</p>');
        exit;
    }

    $already = warden_reply_contains($done['lines'], 'already registered');
    $registered = !$already && warden_reply_contains($done['lines'], 'registered.');

    $body = '';
    foreach ($done['lines'] as $line) {
        if (trim($line) !== '') {
            $body .= '<p>' . htmlspecialchars($line) . '</p>';
        }
    }

    if ($registered) {
        // registration = "code": the code is in the reply, since over RPC
        // there is no user for NickServ to message it to. Carry it to the
        // confirm page instead of asking the user to retype it.
        if (preg_match('/CONFIRM REGISTER\s+(\S+)/i', $text, $m)) {
            $body .= '<form method="get" action="confirm-register.php">'
                . '<input type="hidden" name="nick" value="' . htmlspecialchars($done['nick']) . '">'
                . '<input type="hidden" name="code" value="' . htmlspecialchars($m[1]) . '">'
                . '<button type="submit">Confirm registration</button></form>';
        } elseif (warden_reply_contains($done['lines'], 'emailed to you')) {
            $body .= '<p>Didn\'t get it? <a href="resend-confirmation.php">Send it again</a>.</p>';
        } elseif (!warden_reply_contains($done['lines'], 'must be confirmed')) {
            // Nothing left to confirm (registration = "none").
            $body .= '<p><a href="login.php">Log in</a></p>';
        }
        // registration = "admin": nothing for the user to do but wait, and
        // Warden's reply already says so.
    } elseif ($already) {
        $body .= '<p>Is it yours? <a href="login.php">Log in</a>, or <a href="request-reset.php">reset the password</a>.</p>';
    } else {
        // A refusal from Warden (a nick it will not register, a password it
        // rejected, read-only mode): its reply is shown above.
        $body .= '<p><a href="register.php">Back to the form</a></p>';
    }

    render_page('Register', $body);
    exit;
}

$errorHtml = $error ? '<p class="error">' . htmlspecialchars($error) . '</p>' : '';
$csrf = htmlspecialchars(csrf_token());
$captchaHtml = render_captcha();
$honeypot = render_honeypot();
$nickValue = htmlspecialchars($_POST['nick'] ?? '');
$emailValue = htmlspecialchars($_POST['email'] ?? '');

render_page('Register', $errorHtml . <<<HTML
<form method="post" action="register.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <label>Nickname: <input type="text" name="nick" value="{$nickValue}" required autofocus></label>
    <label>Password: <input type="password" name="password" required></label>
    <label>Repeat password: <input type="password" name="password2" required></label>
    <label>Email: <input type="email" name="email" value="{$emailValue}"></label>
    {$captchaHtml}
    {$honeypot}
    <button type="submit">Register</button>
</form>
<p>Already have an account? <a href="login.php">Log in</a>.</p>
HTML
);
