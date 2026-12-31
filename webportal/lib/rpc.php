<?php
/**
 * Minimal JSON-RPC client for Warden's rpc_user module.
 *
 * The bearer token stays server-side in config.php and is never exposed to
 * the browser. Nothing in this file should be reachable directly by a
 * client; it's included by the public/*.php endpoints.
 */

require_once __DIR__ . '/config.php';

class WardenRpcException extends Exception
{
    public $rpcCode;

    public function __construct($message, $rpcCode)
    {
        parent::__construct($message);
        $this->rpcCode = $rpcCode;
    }
}

/**
 * Calls warden.command as the given nick, or as an anonymous client if
 * $sourceNick is empty.
 *
 * @param string $sourceNick The nick to run the command as, or empty for an
 *                            anonymous client. A nick that is not registered
 *                            yet runs the command as that nick with no
 *                            account, like an unidentified user, which is how
 *                            public/register.php calls NickServ REGISTER.
 *                            Warden answers -32099 only for a nick it would
 *                            not accept at all, or an unknown account id.
 * @param string $service    e.g. "NickServ"
 * @param array  $args       Command name + params, e.g. ["CONFIRM", "REGISTER", $code]
 * @return array The array of reply lines from Warden.
 * @throws WardenRpcException on any RPC-level error.
 */
function warden_rpc_command(string $sourceNick, string $service, array $args): array
{
    $params = array_merge([$sourceNick, $service], $args);
    return warden_rpc_call('warden.command', $params);
}

/**
 * Verifies a nick + password against Warden via warden.checkCredentials.
 * This is the actual login primitive -- unlike warden.command's "source"
 * parameter (which just needs an account to EXIST, no password check),
 * this genuinely verifies the password.
 *
 * @return array{account:string,confirmed:bool,uniqueid:int} on success.
 * @throws WardenRpcException with code -32099 (no such account),
 *         -32098 (wrong password), or -32097 (account suspended) on failure.
 */
function warden_rpc_check_credentials(string $nick, string $password): array
{
    return warden_rpc_call('warden.checkCredentials', [$nick, $password]);
}

function warden_rpc_call(string $method, array $params)
{
    $payload = json_encode([
        'jsonrpc' => '2.0',
        'method'  => $method,
        'params'  => $params,
        'id'      => 1,
    ]);

    $ch = curl_init(WARDEN_RPC_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . base64_encode(WARDEN_RPC_TOKEN),
        ],
    ]);

    $body = curl_exec($ch);
    if ($body === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new WardenRpcException('RPC transport error: ' . $err, 0);
    }
    curl_close($ch);

    $data = json_decode($body, true);
    if (!is_array($data)) {
        throw new WardenRpcException('RPC returned invalid JSON', 0);
    }

    if (isset($data['error'])) {
        throw new WardenRpcException($data['error']['message'] ?? 'Unknown RPC error', $data['error']['code'] ?? 0);
    }

    $result = $data['result'] ?? [];

    // Some Warden replies (e.g. CONFIRM_DROP in language.h) embed raw
    // control bytes as word separators, meant for real IRC clients that
    // render mIRC formatting codes specially. Warden's own RPC-side
    // RemoveFormatting() only strips *known* mIRC codes (bold/color/
    // underline/etc.), not arbitrary control bytes like ESC (0x1B), so
    // they pass through untouched and render as unprintable-glyph boxes
    // in a browser. Clean them up centrally here so every page benefits,
    // rather than each page needing to remember to sanitize.
    if (is_array($result) && array_is_list($result)) {
        $result = array_map(
            fn($line) => is_string($line) ? warden_clean_text($line) : $line,
            $result
        );
    }

    return $result;
}

function warden_clean_text(string $s): string
{
    // Drop IRC formatting codes (bold, colours, italics, ...), then turn
    // any other control byte (except tab/newline, which multi-line memo
    // bodies may contain) into a space so words don't run together (e.g.
    // "/NS<ESC>DROP<ESC>nick" -> "/NS DROP nick"). Runs of spaces are
    // kept: list replies align their columns with them, and the list
    // pages split on them. Leading spaces mark wrapped continuation lines.
    $s = preg_replace('/\x03(\d{1,2}(,\d{1,2})?)?|\x04([0-9a-fA-F]{6}(,[0-9a-fA-F]{6})?)?|[\x02\x0F\x11\x16\x1D\x1E\x1F]/', '', $s);
    $s = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', ' ', $s);
    return rtrim($s, " \t");
}

/**
 * Warden replies with human-readable lines, not machine-readable success
 * flags, so we match against known substrings the same way the Python panel
 * does. Adjust these if your Warden locale/strings differ.
 */
function warden_reply_contains(array $lines, string $needle): bool
{
    foreach ($lines as $line) {
        if (stripos($line, $needle) !== false) {
            return true;
        }
    }
    return false;
}
