<?php
/**
 * Copy this to config.php (which is gitignored) and fill in real values.
 * config.php must never be committed or made web-accessible.
 */

define('WARDEN_RPC_URL', 'http://127.0.0.1:12345/jsonrpc');
define('WARDEN_RPC_TOKEN', 'YOUR_REAL_TOKEN_HERE'); // raw token; base64-encoded automatically by lib/rpc.php

// Network name shown next to the logo (like webcpanel's "title" setting).
define('PORTAL_TITLE', 'Warden IRC Services');

// register.php abuse controls: attempts allowed per address, the window they
// are counted over (seconds), and where that count is kept. The defaults are
// 5 per hour in a warden-portal directory under the system temp directory.
//define('PORTAL_REGISTER_LIMIT', 5);
//define('PORTAL_REGISTER_WINDOW', 3600);
//define('PORTAL_STATE_DIR', '/var/lib/warden-portal');

// register.php uses an arithmetic question by default: no JavaScript, no
// third-party service, nothing to set up. Set both of these to use hCaptcha
// instead; its noscript fallback keeps the page working with JavaScript off.
// (reCAPTCHA is not supported: it has no no-JavaScript path.)
//define('PORTAL_HCAPTCHA_SITEKEY', '');
//define('PORTAL_HCAPTCHA_SECRET', '');

// Seconds the registration form must have been on screen before it is
// accepted. Anything faster was not typed by a person.
//define('PORTAL_FORM_MIN_SECONDS', 5);

// Failed logins allowed before login.php refuses for a while: per account,
// per address (higher, since a NAT or a carrier shares one), the window both
// are counted over in seconds, and the delay added to every failed attempt.
// Only failures count and a successful login clears them.
//define('PORTAL_LOGIN_LIMIT', 10);
//define('PORTAL_LOGIN_IP_LIMIT', 30);
//define('PORTAL_LOGIN_WINDOW', 900);
//define('PORTAL_LOGIN_DELAY', 1.0);
