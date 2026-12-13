<?php
/**
 * Light/dark toggle target: remembers the choice in a cookie for a year,
 * then goes back to the page the toggle was clicked on.
 */
$set = $_GET['set'] ?? '';
if (in_array($set, ['light', 'dark'], true)) {
    setcookie('theme', $set, [
        'expires'  => time() + 365 * 86400,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

// Only ever redirect to a path on this site.
$back = $_GET['back'] ?? '';
if (!is_string($back) || !preg_match('#^/(?![/\\\\])#', $back)) {
    $back = 'index.php';
}
header('Location: ' . $back, true, 303);
