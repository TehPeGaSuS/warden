# Warden web portal

A PHP port of webcpanel, backed by Warden's JSON-RPC (`rpc_user` module) instead of Warden's own C++ webcpanel module. Two halves:

- **One-click emailed-link endpoints** (`public/confirm-register.php`, `confirm-email.php`, `request-reset.php`, `reset-password.php`, `resend-confirmation.php`) — no login, driven entirely by a code from an email.
- **A logged-in panel** — real password-based login via `warden.checkCredentials`, PHP sessions, CSRF-protected forms. Full parity with webcpanel.

## Setup

1. In the installed copy (`<install dir>/data/webportal`), `cp lib/config.example.php lib/config.php` and fill in `WARDEN_RPC_URL` (your `jsonrpc` module's httpd endpoint, e.g. `http://127.0.0.1:12345/jsonrpc`) and `WARDEN_RPC_TOKEN` (the raw, un-encoded token from your `token { token = "..."; }` block — `lib/rpc.php` base64-encodes it itself, since Warden's `CanExecute()` base64-decodes the `Authorization: Bearer` header before comparing).
2. Serve `public/` as the webroot (`<install dir>/data/webportal/public`; `make install` puts it there and replaces the code on upgrade, leaving your `config.php` alone). Example vhosts are in `deploy/`: `deploy/apache.conf` (mod_php, no PHP-FPM needed — matches the pattern used elsewhere in this deployment) and `deploy/nginx.conf` (nginx has no in-process PHP handler like mod_php, so it always needs PHP-FPM/FastCGI regardless). `lib/` must **never** be web-accessible — `lib/.htaccess` denies it for Apache (only if `AllowOverride` permits it, which `deploy/apache.conf` also denies explicitly regardless), but **nginx does not read `.htaccess` at all** — `deploy/nginx.conf`'s `root` simply points at `public/` only, which is sufficient on its own as long as you never point `root` at the project root by mistake.
3. In the `jsonrpc` module's `token` block, the `methods` line must allow the
   two methods the portal calls: **`warden.checkCredentials`** (the login
   password check) and **`warden.command`** (everything else -- every page
   works by running a services command). The example config ships a read-only
   list that allows neither, so following it gives
   `No authorization for method: warden.checkCredentials` on login. The
   minimum is `methods = "warden.checkCredentials warden.command"`. Note that
   the same error is also what a *wrong token* produces -- `CanExecute()`
   cannot tell the two apart -- so if the methods are right, check the token
   value next. `warden.command` is a broad grant (it can run any services
   command as any account), which is why `lib/config.php` must not be readable
   by other local users and the RPC port must stay on localhost.
4. In Warden's `modules.conf`, load `jsonrpc` and `rpc_user` (it is commented out in the example; without it nothing works, and the anti-enumeration pages still say "sent" so it fails silently), and add a `token` block to the `jsonrpc` module. Optionally add `PORTAL_TITLE` to `config.php` for the network name next to the logo.
3a. In `warden.conf`, set `weburl` in the `mail` block to the portal's address and leave webcpanel unloaded: registration, email change and password reset emails then carry a link to this portal's pages next to the IRC command.
5. Serve everything over HTTPS. Sessions use `httponly`/`SameSite=Lax` cookies and mark them `secure` automatically when `$_SERVER['HTTPS']` is set (`lib/session.php`) — over plain HTTP the session cookie won't be marked secure, which is fine for local testing but never deploy the login panel without TLS in front of it.

### File permissions

The web server runs as its own user (`www-data` on Debian and Ubuntu; `nginx`
or `apache` elsewhere, and PHP-FPM pools may use a different one again -- check
`user` in your pool's `.conf`). If the portal lives under a home directory,
that user cannot normally reach it at all: `/home/<user>` is usually `0750`, so
even reading `public/index.php` fails with a 403 before PHP is ever involved.

**Grant the web server user access where the portal already is, with an ACL.**
That is the recommended fix: it is a handful of commands, it keeps the portal
inside the git checkout so `git pull` is the whole update, and it grants one
named user exactly what it needs rather than opening the home directory to
everybody.

On Debian and Ubuntu it needs the `acl` package (`sudo apt install acl`; ext4,
XFS and btrfs all support ACLs out of the box, no mount option needed). Other
systems have their own equivalents -- `setfacl` is POSIX, so the commands below
usually transfer, but the package name and the web server's user do not. All of
it assumes root, which anyone running IRC services already has.

Two alternatives, if an ACL is not available or not wanted:

* **Move the portal out of the home directory** -- `/var/www/warden-portal` or
  `/srv/warden-portal`, owned by root with the web server's group. It is where
  most admins expect to find a site and it needs no extra packages, but it is a
  copy, so `public/` and `lib/` have to be synced there after every `git pull`.
* **Run a PHP-FPM pool as the account that owns the files** (`user = ircd` in
  the pool's `.conf`). PHP then opens them itself and the web server never
  reads them at all -- see the commented-out block in `deploy/apache.conf`.
  This does not work with mod_php, where PHP runs inside the web server.

What you will find suggested elsewhere, and should not use here, is
`chmod o+x /home/<user>`. It works, and it opens traversal of that home
directory to every local account on the machine. An ACL does the same job for
one named user.

`make install` puts the portal in `<install dir>/data/webportal`, next to the
rest of Warden -- serve it from there, not from the git checkout, so an upgrade
is `make install` and nothing else. With Warden installed in `/home/ircd/warden`
and served as `www-data`:

    # Traverse (x only -- not read) every directory on the way in. Nothing
    # here lets www-data list these directories, only pass through them --
    # which matters for data/, since that is also where the databases and
    # backups live. Never give the web server r or R on data/ itself.
    sudo setfacl -m u:www-data:x /home/ircd /home/ircd/warden \
        /home/ircd/warden/data /home/ircd/warden/data/webportal

    # The webroot: read, and traverse directories (capital X does directories
    # only, so files do not become executable).
    sudo setfacl -R -m u:www-data:rX /home/ircd/warden/data/webportal/public
    sudo setfacl -R -d -m u:www-data:rX /home/ircd/warden/data/webportal/public

    # lib/ is read by PHP, never by the browser: the vhost denies it over
    # HTTP, which is a separate thing from filesystem access.
    sudo setfacl -R -m u:www-data:rX /home/ircd/warden/data/webportal/lib
    sudo setfacl -R -d -m u:www-data:rX /home/ircd/warden/data/webportal/lib

The two `-d` lines set *default* ACLs, so files added later -- by a `git pull`,
or a new page -- inherit the access instead of silently 404ing until someone
re-runs `setfacl`. An inherited file shows as `user:www-data:r-x` with
`#effective:r--` in `getfacl`: that is the default entry meeting the file's own
mode, it is not executable, and it does not need fixing.

`config.php` holds the RPC token, so keep it off-limits to other local users
and let only the web server read it:

    sudo chmod 0640 /home/ircd/warden/data/webportal/lib/config.php
    sudo setfacl -m u:www-data:r /home/ircd/warden/data/webportal/lib/config.php

`PORTAL_STATE_DIR` is the one place the web server must be able to *write* --
the registration and login counters live there, and without write access the
limits silently stop persisting, so every attempt looks like the first:

    sudo install -d -o www-data -g www-data -m 0750 /var/lib/warden-portal

Then set `DocumentRoot` (Apache) or `root` (nginx) to the `public/` directory
and reload. To check the result rather than assume it:

    # Does the web server user actually reach the files? This is the test
    # that matters -- the rest only explain a "no".
    sudo -u www-data test -r /home/ircd/warden/data/webportal/public/index.php && echo webroot ok
    sudo -u www-data test -r /home/ircd/warden/data/webportal/lib/config.php && echo config ok
    sudo -u www-data test -w /var/lib/warden-portal && echo state dir ok

    getfacl /home/ircd/warden/data/webportal/public
    namei -l /home/ircd/warden/data/webportal/public/index.php

A 403 on every page almost always means a missing `x` on one directory of the
path. `namei -l` lists the mode of each component in order, which is where to
look -- but note it shows only the mode bits, not ACLs, so a directory you have
granted access to still prints `drwxr-x---`. `ls -ld` marks ACLs with a
trailing `+`, and `getfacl` shows the entries themselves. A 403 on `assets/`
alone means the `-R` was left off.

Both deployments keep `lib/` unreachable over HTTP (`deploy/apache.conf` denies
it, `deploy/nginx.conf` simply never points `root` at the project root). The
ACLs above do not change that: they grant the web server *process* access to
read the PHP it includes, which is not the same as serving it.

### Behind Cloudflare

If the domain is proxied through Cloudflare, `$_SERVER['REMOTE_ADDR']` (and your Apache/nginx access logs) will otherwise show Cloudflare's edge IP for every visitor instead of their real IP. `deploy/fetch-cloudflare-ips.sh` fetches Cloudflare's current IPv4/IPv6 ranges (`cloudflare.com/ips-v4`/`ips-v6`) and generates `deploy/cloudflare-apache.conf` (`mod_remoteip`, needs `a2enmod remoteip`) and `deploy/cloudflare-nginx.conf` (`ngx_http_realip_module`, built into most distro nginx packages) — both trust only Cloudflare's ranges as proxies and read the real IP from the `CF-Connecting-IP` header. `Include`/`include` the generated file from the matching vhost (commented-out line already in both `deploy/apache.conf` and `deploy/nginx.conf`). The generated files aren't committed (Cloudflare's ranges do change occasionally) — re-run the script periodically, e.g. via a weekly cron job, and reload the webserver after.

## Endpoints

- `GET /confirm-register.php?nick=X&code=Y` — confirms a pending nickname registration.
- `GET /confirm-email.php?nick=X&code=Y` — confirms a pending email address change.
- `POST /request-reset.php` (`nick`, `email`) — triggers NickServ's password reset email.
- `GET /reset-password.php?nick=X&code=Y` then `POST` (`nick`, `code`, `new_password`) — validates the reset code and sets a new password, in one atomic step (see below for why it can't be split further).
- `POST /resend-confirmation.php` (`nick`) — re-sends a registration confirmation email.
- `GET/POST /register.php` (`nick`, `password`, `email`) — registers a new nickname (see below).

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

## Registration

`public/register.php` registers a new nickname. This works because `warden.command`'s `source` parameter accepts a nick that is **not yet registered**, as long as the IRCd considers it a valid nickname: `rpc_user.cpp` then runs the command as that nick with no account, like an unidentified user, so `NickServ REGISTER` behaves as it does on IRC (anope/anope#615). An invalid nick, or an unknown numeric id, still gets `-32099 "No such account"`.

It is the only page that acts for a nick nobody has authenticated as, so it is also the only page with abuse controls of its own:

- **A captcha**. By default a small arithmetic question held in the session: no JavaScript, no third-party service, no images, nothing to configure. Set `PORTAL_HCAPTCHA_SITEKEY` and `PORTAL_HCAPTCHA_SECRET` to use hCaptcha instead — its documented `<noscript>` fallback (an iframe challenge plus an `h-captcha-response` textarea) keeps the page working with JavaScript off, and the answer is checked server-side against `api.hcaptcha.com/siteverify`. If hCaptcha cannot be reached the submission is refused rather than let through. reCAPTCHA is deliberately not supported: v2 needs its JavaScript widget and v3 is pure JavaScript scoring, so neither has a no-JavaScript path.
- **A honeypot and a dwell check**: a field hidden with CSS (`.hp`, also `aria-hidden` and `tabindex="-1"`, so screen readers and tabbing skip it) that only something reading the HTML will fill in, and the time the form was handed out — a reply faster than `PORTAL_FORM_MIN_SECONDS` (default 5) was not typed by a person. Either one failing gives a deliberately vague message and never calls Warden.
- **A per-IP limit**: `PORTAL_REGISTER_LIMIT` attempts per `PORTAL_REGISTER_WINDOW` seconds (default 5 per hour), counted in `PORTAL_STATE_DIR`. Reached, the page says so and never calls Warden, so a flood cannot make Warden send mail.

Only hCaptcha makes the page load anything from a third party; with the default captcha the portal still makes no outside requests at all.

Whatever `nickserv:registration` is set to, the page shows Warden's own reply rather than guessing the network's policy:

- `mail`: Warden sends the confirmation email; the page says so and links to `resend-confirmation.php`.
- `code`: the code is in Warden's reply (over RPC there is no user to message), so the page shows a **Confirm registration** button that carries it to `confirm-register.php`.
- `admin`: the page shows that an administrator must confirm.
- `none`: the account is usable at once and the page links to `login.php`.
- `disable`: `ns_register` refuses to load at all, so there is no REGISTER command to run; see below.

If `ns_register` is not loaded at all (which is what `registration = "disable"` does), Warden replies "Unknown command" **followed by the whole command line, password included** — `src/command.cpp` echoes what it was sent. The page never prints that reply; it says registration is not available here instead.

Registering reveals that a nickname is taken ("Nickname X is already registered"), exactly as `/NS REGISTER` does on IRC. That is unavoidable for a registration form and is why the limit above is per-IP rather than per-nick.

## Why `reset-password.php` is a single combined GET-then-POST flow, not split into "validate" + "set"

`NickServ CONFIRM RESETPASS <nick> <code>` is single-use: Warden unsets the pending reset request (`reset.Unset(nc)`) the instant the code check passes, *before* returning success — so calling it once "just to check the link is valid" burns the code, and a later "actually set the password" call would fail with "no pending reset." The code can only be validated **at the same moment** it's used, meaning `CONFIRM RESETPASS` and the follow-up `SET PASSWORD` call must happen back-to-back in the same POST request. The `GET` request only renders the "choose a new password" form; it does not touch Warden at all.

## Response headers

`portal_security_headers()` (`lib/layout.php`) runs at the top of both page renderers, so every page that renders HTML sends:

```
Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'nonce-...'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
Referrer-Policy: no-referrer
Permissions-Policy: accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()
Cross-Origin-Opener-Policy: same-origin
Cross-Origin-Resource-Policy: same-origin
Cache-Control: no-store, max-age=0
```

The portal has no JavaScript of its own, so the policy allows **no scripts at all**, no frames and no outside requests. The only inline style is the pages' own `<style>` block, allowed by a per-request nonce from `style_nonce()`.

A nonce can allow a `<style>` element but never a `style="..."` attribute, so the portal has none: `.card-left`, `.mb1`, `.check` and `.hcaptcha-frame` exist to keep it that way. **Do not add a `style="..."` attribute anywhere** — it would silently not apply under the policy. Add a class to the CSS in `render_theme_css()` instead.

`Cache-Control: no-store` is there because these pages carry account details, memos and confirmation codes, which must not stay in a shared browser's cache or a proxy.

With hCaptcha enabled the policy additionally allows its script, its frame, its connections and the inline styles it injects — it offers no way to nonce them — and nothing else.

`deploy/apache.conf` and `deploy/nginx.conf` set the non-CSP headers for what the web server serves on its own (`assets/`), scoped so they do not duplicate what PHP sends: Apache uses `Header always setifempty`, nginx a `location /assets/` block, because `add_header` adds a second copy of a header rather than replacing it. Never set a Content-Security-Policy for the PHP pages in the vhost as well: two policies apply as the intersection of both, which would break the nonce. Both files carry a commented-out `Strict-Transport-Security` line to turn on once the site is HTTPS-only.

## Login throttle

Warden does not throttle `warden.checkCredentials`, so without this a password could be guessed at HTTP speed. `login.php` counts **failures** in two buckets (`lib/abuse.php`), checked before Warden is called and both cleared the moment a login succeeds:

| Bucket | Default | Setting |
|---|---|---|
| One account (the lower-cased nick that was typed) | 10 failures / 15 min | `PORTAL_LOGIN_LIMIT`, `PORTAL_LOGIN_WINDOW` |
| One address | 30 failures / 15 min | `PORTAL_LOGIN_IP_LIMIT` |
| Delay added to every failure | 1 s | `PORTAL_LOGIN_DELAY` |

The per-address limit is higher on purpose: a university, a mobile carrier or anything behind one NAT shares an address, and a few people mistyping passwords must not lock out everyone else. Behind a proxy it is only meaningful if the web server rewrites the client address (see **Behind Cloudflare** above), otherwise every visitor shares the proxy's.

A transport error (RPC code 0, i.e. Warden unreachable) does not count as a failure, so an outage cannot lock everyone out as services come back.

The tradeoff of any account lockout: someone can deliberately keep one account locked by sending wrong passwords for it. The window is short and both limits are configurable; the alternative, never refusing and only delaying, leaves online guessing open indefinitely.

The counts live in `PORTAL_STATE_DIR` as one file per bucket, named by hash so the directory is not a list of who logged in from where. PHP's web server user must be able to write there.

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

## Why PHP, and would a single binary be better?

The portal is PHP because the web server you already run can serve it, and
because an admin can edit a page without a toolchain. The cost is that it needs
a web server, a PHP runtime and the file permissions above -- where `webcpanel`
needed only a module block and a `ProxyPass`.

A single static binary (Go, say) would restore that: one process on
`127.0.0.1`, one proxy line, no PHP and no filesystem access for the web
server. It is not planned, because it would mean maintaining the same 22 pages
twice or dropping PHP outright, and nobody has asked for it yet. If the current
setup is a problem on your network, say so in
[discussion #10](https://github.com/TehPeGaSuS/warden/discussions/10) -- that
is the thing that would change the decision.

## License

GPL-2.0-only, as part of Warden. See docs/LICENSE.txt.
