<?php
/**
 * Copy this to config.php (which is gitignored) and fill in real values.
 * config.php must never be committed or made web-accessible.
 */

define('WARDEN_RPC_URL', 'http://127.0.0.1:12345/jsonrpc');
define('WARDEN_RPC_TOKEN', 'YOUR_REAL_TOKEN_HERE'); // raw token; base64-encoded automatically by lib/rpc.php

// Network name shown next to the logo (like webcpanel's "title" setting).
define('PORTAL_TITLE', 'Warden IRC Services');
