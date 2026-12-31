<?php
/**
 * Session/login helpers for the logged-in panel (as opposed to the
 * one-click emailed-link endpoints in public/*.php, which never touch
 * sessions at all).
 *
 * Login itself uses warden.checkCredentials (a real password check),
 * NOT warden.command's "source" parameter -- source only needs an account
 * to exist, it never checks a password. Once logged in, every subsequent
 * warden.command call in this session uses source = $_SESSION['nick'],
 * the same "source just needs to exist" mechanism we use elsewhere, now
 * gated behind having actually authenticated first.
 */

require_once __DIR__ . '/rpc.php';

function session_boot(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => !empty($_SERVER['HTTPS']),
        ]);
        session_start();
    }
}

function current_nick(): ?string
{
    session_boot();
    return $_SESSION['nick'] ?? null;
}

function require_login(): string
{
    $nick = current_nick();
    if ($nick === null) {
        header('Location: login.php');
        exit;
    }
    return $nick;
}

/**
 * @throws WardenRpcException on bad credentials (see warden_rpc_check_credentials).
 */
function do_login(string $nick, string $password): void
{
    $result = warden_rpc_check_credentials($nick, $password);
    session_boot();
    session_regenerate_id(true);
    $_SESSION['nick'] = $result['account'] ?? $nick;
}

function do_logout(): void
{
    session_boot();
    $_SESSION = [];
    session_destroy();
}

/** CSRF token helpers -- every state-changing form in the panel must use these. */
function csrf_token(): string
{
    session_boot();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): void
{
    session_boot();
    $expected = $_SESSION['csrf'] ?? '';
    $token = $_POST['csrf'] ?? '';

    // An empty expected token must never match an absent one: a visitor with
    // no session yet (or one that has not rendered a form) would otherwise
    // have every POST accepted, which is the case that matters most for
    // login.php, where there is nothing else to establish a session first.
    if ($expected === '' || !is_string($token) || !hash_equals($expected, $token)) {
        http_response_code(400);
        exit('Invalid or expired form submission, please go back and try again.');
    }
}
