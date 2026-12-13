# Warden web portal

A PHP port of webcpanel, backed by Warden's JSON-RPC (`rpc_user` module) instead of Warden's own C++ webcpanel module. Two halves:

- **One-click emailed-link endpoints** (`public/confirm-register.php`, `confirm-email.php`, `request-reset.php`, `reset-password.php`, `resend-confirmation.php`) — no login, driven entirely by a code from an email.
- **A logged-in panel** — real password-based login via `warden.checkCredentials`, PHP sessions, CSRF-protected forms. Full parity with webcpanel except registration itself (see below).

## Setup

1. `cp lib/config.example.php lib/config.php` and fill in `WARDEN_RPC_URL` (your `jsonrpc` module's httpd endpoint, e.g. `http://127.0.0.1:12345/jsonrpc`) and `WARDEN_RPC_TOKEN` (the raw, un-encoded token from your `token { token = "..."; }` block — `lib/rpc.php` base64-encodes it itself, since Warden's `CanExecute()` base64-decodes the `Authorization: Bearer` header before comparing).
2. Serve `public/` as the webroot. Example vhosts are in `deploy/`: `deploy/apache.conf` (mod_php, no PHP-FPM needed — matches the pattern used elsewhere in this deployment) and `deploy/nginx.conf` (nginx has no in-process PHP handler like mod_php, so it always needs PHP-FPM/FastCGI regardless). `lib/` must **never** be web-accessible — `lib/.htaccess` denies it for Apache (only if `AllowOverride` permits it, which `deploy/apache.conf` also denies explicitly regardless), but **nginx does not read `.htaccess` at all** — `deploy/nginx.conf`'s `root` simply points at `public/` only, which is sufficient on its own as long as you never point `root` at the project root by mistake.
3. In Warden's `modules.conf`, load `jsonrpc` and `rpc_user` (it is commented out in the example; without it nothing works, and the anti-enumeration pages still say "sent" so it fails silently), and add a `token` block to the `jsonrpc` module. Optionally add `PORTAL_TITLE` to `config.php` for the network name next to the logo.
3a. In `warden.conf`, set `weburl` in the `mail` block to the portal's address and leave webcpanel unloaded: registration, email change and password reset emails then carry a link to this portal's pages next to the IRC command.
4. Serve everything over HTTPS. Sessions use `httponly`/`SameSite=Lax` cookies and mark them `secure` automatically when `$_SERVER['HTTPS']` is set (`lib/session.php`) — over plain HTTP the session cookie won't be marked secure, which is fine for local testing but never deploy the login panel without TLS in front of it.

### Behind Cloudflare

If the domain is proxied through Cloudflare, `$_SERVER['REMOTE_ADDR']` (and your Apache/nginx access logs) will otherwise show Cloudflare's edge IP for every visitor instead of their real IP. `deploy/fetch-cloudflare-ips.sh` fetches Cloudflare's current IPv4/IPv6 ranges (`cloudflare.com/ips-v4`/`ips-v6`) and generates `deploy/cloudflare-apache.conf` (`mod_remoteip`, needs `a2enmod remoteip`) and `deploy/cloudflare-nginx.conf` (`ngx_http_realip_module`, built into most distro nginx packages) — both trust only Cloudflare's ranges as proxies and read the real IP from the `CF-Connecting-IP` header. `Include`/`include` the generated file from the matching vhost (commented-out line already in both `deploy/apache.conf` and `deploy/nginx.conf`). The generated files aren't committed (Cloudflare's ranges do change occasionally) — re-run the script periodically, e.g. via a weekly cron job, and reload the webserver after.

## Endpoints

- `GET /confirm-register.php?nick=X&code=Y` — confirms a pending nickname registration.
- `GET /confirm-email.php?nick=X&code=Y` — confirms a pending email address change.
- `POST /request-reset.php` (`nick`, `email`) — triggers NickServ's password reset email.
- `GET /reset-password.php?nick=X&code=Y` then `POST` (`nick`, `code`, `new_password`) — validates the reset code and sets a new password, in one atomic step (see below for why it can't be split further).
- `POST /resend-confirmation.php` (`nick`) — re-sends a registration confirmation email.

### Panel (login required)

- `GET/POST /login.php` — logs in via `warden.checkCredentials` (a real password check — different from every endpoint above, which only needs an account to *exist*, not a correct password).
- `GET /logout.php`
- `GET/POST /dashboard.php` — shows `NickServ INFO`, and forms for `SET EMAIL` / `SET PASSWORD`.
- `GET/POST /access.php?channel=X` — `ChanServ ACCESS LIST/ADD/DEL` for a channel.
- `GET/POST /akick.php?channel=X` — `ChanServ AKICK LIST/ADD/DEL`.
- `GET/POST /channel-settings.php?channel=X` — `ChanServ SET <option>` (description, private, keeptopic, secureops, restricted, peace, signkick, keepmodes, successor, founder, bantype, url) and `ChanServ INFO`.
- `GET/POST /channel-modes.php` — `ChanServ OP/DEOP/HALFOP/DEHALFOP/VOICE/DEVOICE/PROTECT/DEPROTECT/OWNER/DEOWNER`.
- `GET/POST /cert.php` — `NickServ CERT ADD/DEL/LIST` (your own client certificate fingerprints).
- `GET/POST /memos.php` — `MemoServ LIST/READ/SEND/DEL`.
- `GET/POST /hostserv-request.php` — `HostServ REQUEST` (queues a vhost request for staff approval; separate from the automatic `hs_nethost` vhost).
- `GET/POST /akill.php` — `OperServ AKILL LIST/ADD/DEL`. Oper-only: Warden's own config has `permission = "operserv/akill"` on this command, so `Command::Run()` rejects non-opers with "Access denied." itself — no extra gating needed here either.
- `GET/POST /drop.php` — `NickServ DROP` (your own account) and `ChanServ DROP` (a channel you founder). Both are two-step, request-a-code-then-confirm-with-code flows (see below) since that's how `DROP` itself works, not something we added.

None of the above pre-validate permissions client-side (whether you founder a channel, have `AKICK`/`ACCESS` rights, hold oper status, etc.) — every one of them just calls the RPC command as the logged-in nick and shows Warden's own reply, exactly as if you'd typed the command over real IRC. Warden enforces every permission check itself; this project only enforces *authentication* (that you're logged in as some real account), never *authorization* for what that account can do.

### Every change asks first

Email links open a page with a Confirm button (mail scanners open every link and must not confirm anything). Removing a list entry, deleting memos and dropping an account or channel open a confirmation popup; for drops the portal asks Warden for the drop code and carries it in the popup. No page needs JavaScript; the light/dark toggle uses a cookie (`theme.php`).

## Deliberately NOT included: registration itself

There is no `register.php`. Warden's RPC `source` parameter (`warden.command`'s first param, which controls which account a command runs as) can only ever name an **already-existing** account — passing a brand-new, not-yet-registered nick errors with `-32099 "No such account"` before your command ever runs. `NickServ REGISTER` also has no nickname parameter of its own (`Command(creator, "nickserv/register", 1, 2)`, syntax `<password> [email]`) — the nick always comes from `source.GetNick()`. With an empty `source`, that resolves to the literal placeholder nick `"RPC"`, not whatever the caller wanted. There is currently no combination of `warden.command` parameters that lets RPC register an arbitrary new nickname. This is being discussed with upstream Warden (`#anope-devel`) before deciding whether to patch `rpc_user.cpp` or work around it another way. Registration continues to go through webcpanel (or normal IRC/SASL) until that's resolved.

## Why `reset-password.php` is a single combined GET-then-POST flow, not split into "validate" + "set"

`NickServ CONFIRM RESETPASS <nick> <code>` is single-use: Warden unsets the pending reset request (`reset.Unset(nc)`) the instant the code check passes, *before* returning success — so calling it once "just to check the link is valid" burns the code, and a later "actually set the password" call would fail with "no pending reset." The code can only be validated **at the same moment** it's used, meaning `CONFIRM RESETPASS` and the follow-up `SET PASSWORD` call must happen back-to-back in the same POST request. The `GET` request only renders the "choose a new password" form; it does not touch Warden at all.

## Security note: `SET PASSWORD` has no ownership check of its own

`NickServ SET PASSWORD` never calls `AllowUnregistered(true)`; its only gate (via `Command::Run()`) is that `source.nc` (the account) is set — which happens the instant `warden.command`'s `source` parameter names *any* existing account, with **no code, no proof of ownership, nothing else checked**. This is by design: the RPC bearer token itself is Warden's trust boundary, and it assumes whoever holds that token has already verified the user through some other means before calling it.

Only two files in this project may call `SET PASSWORD`, and only immediately after independently establishing that the caller is who they claim to be in that same request:
- `reset-password.php`, immediately after a successful `CONFIRM RESETPASS` (proves control of the account's email).
- `dashboard.php`, gated by `require_login()` (proves the account's actual password via `warden.checkCredentials` at login time, with a real PHP session since).

Do not add any other endpoint, or any client-facing parameter, that can reach `SET PASSWORD` (or, by the same logic, any other account/channel-mutating command — `channel-settings.php`'s `SET FOUNDER`, `drop.php`, `akill.php`, all of it) without first going through one of these two verification paths — doing so would let anyone holding (or guessing) the RPC token act as any account with zero verification. Every panel page in this project is safe for the same one reason: it's behind `require_login()`, not because Warden validates anything extra about the RPC call itself.

## Branding

Pages use Warden's logo (`public/assets/warden-logo.svg`) with the network name from `PORTAL_TITLE` next to it, like webcpanel's brand header.

## Anti-enumeration

`request-reset.php` and `resend-confirmation.php` always return the same generic success message regardless of whether the nick/email actually matched an account, so they can't be used to check which nicknames are registered or which email is on file for one.

## License

GPL-2.0-only, as part of Warden. See docs/LICENSE.txt.
