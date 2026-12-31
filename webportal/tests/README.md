# Web portal test harness

`run.sh` starts a throwaway Warden, serves a copy of the portal with PHP's
built-in web server, and checks that every page still understands the replies
Warden gives it.

    webportal/tests/run.sh          # exits 0 if everything passed, 1 if not
    webportal/tests/run.sh --keep   # leave it all running to poke at by hand

Exit status is the whole point: `0` every check passed, `1` a check failed,
`2` the harness could not run at all (no build, port already in use, ...). A
failure prints the check that failed, what the page was expected to produce,
and the reply Warden actually sent, so the report alone is usually enough to
see what changed.

## Why this exists

The portal reads Warden's replies as human text -- `lib/layout.php` recovers
the channel list from `NS ALIST` output with a regular expression, and a
dozen other places parse replies the same way. Reword a notice in Warden and
a page quietly stops working: no error, no log entry, nothing in CI. These
checks are the thing that notices.

So every check must fail when a parse breaks. That is harder than it sounds:
most pages fall back to printing the raw reply when their parse finds
nothing, so looking for a nickname or a channel in the page passes either
way. Assertions here deliberately match the markup only the parser can
produce -- the `<td>` of a parsed table row, a checkbox that comes back
`checked`, the hidden field holding a confirmation code. **A new check is
worth nothing until you have watched it fail**: reword the reply it depends
on in Warden, rebuild that module, and confirm the report points at it.

## What it does not need

No IRCd. Warden serves RPC with no uplink at all -- the harness points the
uplink at a port nothing listens on and lets it retry in the background --
so there is nothing to install and the job stays quick.

## How it is wired up

* The configuration comes from the shipped `data/*.example.conf`, with only
  two changes: the uplink port, and the httpd/jsonrpc/rpc_user/rpc_data
  module blocks appended. So the harness also notices when an example config
  stops working, and does not need updating when a new required setting is
  added.
* `nickserv:registration` stays on its shipped default, `code`. With no user
  for NickServ to message, the confirmation code comes back in the reply --
  which is exactly the path `public/register.php` reads, so it gets tested
  for real.
* The portal is served from a copy in a temporary directory, with a generated
  `lib/config.php`. A real `lib/config.php` in the working tree is never read
  and never overwritten.
* Ports default to 18891 (Warden's httpd) and 18892 (PHP); override with
  `HTTPD_PORT` and `PHP_PORT`. `BUILD_DIR` defaults to `../../build`.

## Adding a check

Put it in `harness.php` next to the others and use `check()`. Name it after
the thing that would break, not the function: the name is what CI shows.
