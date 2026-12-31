<?php
require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/layout.php';
require_once __DIR__ . '/../lib/abuse.php';

if (current_nick() !== null) {
    header('Location: dashboard.php');
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Logging in is a state change like any other: without this, a third
    // party can submit this form and log somebody into an account they
    // control, so that whatever the victim does next happens there.
    csrf_check();

    $nick = trim($_POST['nick'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if ($nick === '' || $password === '') {
        $error = 'Please enter both a nickname and a password.';
    } elseif (!login_rate_ok($nick)) {
        // Warden does not throttle warden.checkCredentials, so the limit
        // lives here. Checked before the call, so a guessing run cannot
        // keep asking Warden.
        $error = 'Too many failed logins. Please wait a while and try again.';
    } else {
        try {
            do_login($nick, $password);
            login_rate_clear($nick);
            header('Location: dashboard.php');
            exit;
        } catch (WardenRpcException $e) {
            // A transport error is not a failed password, so it does not
            // count towards the limit: Warden being down must not lock
            // everyone out.
            if ($e->rpcCode !== 0) {
                login_rate_record_failure($nick);
            }
            $error = match ($e->rpcCode) {
                -32099 => 'No such account.',
                -32098 => 'Incorrect password.',
                -32097 => 'This account is suspended.',
                default => 'Login failed: ' . $e->getMessage(),
            };
        }
    }
}

$errorHtml = $error ? '<p class="error">' . htmlspecialchars($error) . '</p>' : '';
$csrf = htmlspecialchars(csrf_token());
render_page('Log in', $errorHtml . <<<HTML
<form method="post" action="login.php">
    <input type="hidden" name="csrf" value="{$csrf}">
    <label>Nickname: <input type="text" name="nick" required autofocus></label>
    <label>Password: <input type="password" name="password" required></label>
    <button type="submit">Log in</button>
</form>
<p><a href="request-reset.php">Forgot your password?</a></p>
<p>No account yet? <a href="register.php">Register</a>.</p>
HTML
);
