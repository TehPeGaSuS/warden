<?php
require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/layout.php';

if (current_nick() !== null) {
    header('Location: dashboard.php');
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nick = trim($_POST['nick'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if ($nick === '' || $password === '') {
        $error = 'Please enter both a nickname and a password.';
    } else {
        try {
            do_login($nick, $password);
            header('Location: dashboard.php');
            exit;
        } catch (WardenRpcException $e) {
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
render_page('Log in', $errorHtml . <<<HTML
<form method="post" action="login.php">
    <label>Nickname: <input type="text" name="nick" required autofocus></label>
    <label>Password: <input type="password" name="password" required></label>
    <button type="submit">Log in</button>
</form>
<p><a href="request-reset.php">Forgot your password?</a></p>
<p>No account yet? <a href="register.php">Register</a>.</p>
HTML
);
