# Changelog

All notable changes to this project are documented here. The format is based on
[Keep a Changelog](https://keepachangelog.com/) and the project adheres to
[Semantic Versioning](https://semver.org/).

## [1.1.5] - 2026-12-06

### Fixed
- Creating a File Scanner baseline failed with HTTP 500 on Linux servers when
  two files differed only in letter case (e.g. `router.php` and `Router.php`
  left behind by an extension update): the `filepath` unique key used a
  case-insensitive collation. The column is now `utf8mb4_bin`
  (`sql/updates/mysql/1.1.5.sql` migrates existing installs).

## [1.1.4] - 2026-12-06

### Fixed
- The File Scanner scope note said vendor folders were excluded, but libraries
  bundled inside extensions (e.g. `com_akeebabackup/vendor`) are scanned. The
  note now says which folders are skipped: the core `libraries` folder (with
  its vendor packages), `media`, and `cache`/`tmp`/`logs`.

## [1.1.3] - 2026-10-31

### Fixed
- File integrity scanner never tracked the site root, so tampering with
  `/index.php`, `/.htaccess`, `configuration.php` or a web shell dropped in the
  root went unnoticed. It now also tracks the files directly in the site and
  administrator root folders, the `includes` folders, and a fixed set of
  critical files (`.htaccess`, `web.config`, `index.php`, `configuration.php`,
  `administrator/.htaccess`, `administrator/index.php`) regardless of the
  configured scan extensions. **Re-create the baseline after updating.**
- Writing or restoring `.htaccess` from the dashboard now refreshes its
  baseline entry, so the dashboard's own change isn't reported as tampering.

## [1.1.2] - 2026-07-12

### Fixed
- Added the required GPL license notice (`@license` docblock tag) to every PHP
  file across the component and both plugins (37 files) — a JED submission
  requirement, verified clean with the actual JED Checker extension.
- Added `<authorUrl>` to all extension manifests.
- `enforceUsernameLockout()` now reads the submitted username via Joomla's
  Input API instead of the raw `$_POST` superglobal.
- Documented (via code comment) why the WAF engine deliberately reads raw
  `$_GET`/`$_POST`/`$_COOKIE` instead of Joomla's filtered Input API: it needs
  to see the exact, unsanitised payload to detect attack signatures.

## [1.1.1] - 2026-07-12

### Fixed
- Malware heuristic scan flagged its own signature list as a "known web shell
  signature string" / "create_function() usage" match — a self-referential
  false positive, since `ScannerModel`'s rule table stores those strings as
  literal source code. The dashboard's own component is now always excluded.
- Same false-positive class affects other security/anti-malware tools that
  store literal malware signatures for their own scanning purposes (e.g. JED
  Checker's JAMSS rules, reported on a live site). Added a new, configurable
  **Malware Scan Exclusions** option (Options → File Scanner) — one path
  prefix per line, skipped by the heuristic scan only (checksum tracking is
  unaffected) — pre-populated with the JED Checker path.

## [1.1.0] - 2026-07-12

### Added
- **.htaccess generator: security headers.** New options to send
  `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, a conservative
  `Permissions-Policy`, `Strict-Transport-Security` (HSTS) and an optional,
  admin-authored `Content-Security-Policy`, all wrapped in a single
  `<IfModule mod_headers.c>` block. HSTS and CSP default to **off** and carry
  in-UI warnings, since either can break a site that isn't fully HTTPS or hasn't
  had its policy tested.
- **File Scanner: malware/web-shell heuristic scan.** A new "Malware Scan" pass
  (chunked AJAX job in the UI, or `ScannerModel::scanMalware()` for automation)
  scans every tracked file's *content* for common web-shell and obfuscation
  patterns (eval+base64/gzinflate chains, `create_function`, the removed
  `preg_replace` `/e` modifier, shell-exec/file-write sinks fed directly from
  request input, known web-shell signature strings, `chr()`-chain and hex-blob
  obfuscation). This is independent of the checksum baseline, so a malicious
  file that was already present when the baseline was taken can still be found.
  Flagged files can be quarantined from the same results list.
- **New `plg_task_jsecdash` task plugin.** Adds a routine to
  System → Scheduled Tasks that runs the file integrity scan (creating the
  baseline automatically on its first run) and, optionally, the malware
  heuristic scan, emailing a report when changes or suspicious files are found.
- **Per-username brute-force lockout.** In addition to the existing per-IP
  lockout, a username that accumulates too many failed attempts *across any
  combination of IP addresses* within the attempt window is now locked out
  directly, closing the gap where an attacker spreads a brute-force attack
  across many IPs to dodge the per-IP threshold. New "Locked Usernames" panel
  on the IP Blocks page to review and manually unlift a lockout (usernames are
  never blocked while a session is already authenticated, and a successful
  login always clears the lockout for that account).

## [1.0.5] - 2026-07-04

### Added
- New `.htaccess` generator option **Canonical domain redirect (301)**: force all
  traffic to non-www or www. The rules are written in a separate managed block
  (`# BEGIN/END JSecDash Redirect`) placed at the **top** of the file — before the
  Joomla SEF rules — so SEF URLs are preserved in the redirect. Serving a site on
  both hosts splits SEO signals and breaks cross-origin admin requests such as the
  Media Manager file listing.

## [1.0.4] - 2026-06-18

### Added
- WAF now inspects selected request headers (Referer, X-Forwarded-For, X-Real-IP,
  X-Forwarded-Host, Origin) and JSON request bodies, not just query/POST/cookies.
- Command-injection rules are now also evaluated against the request URI and headers.
- New option **Trust Logged-in Administrators** (default on) to skip firewall
  inspection for back-end users and avoid false positives on legitimate content.
- New option **Log Retention (days)** (default 30) with automatic pruning of old
  firewall log entries.

### Fixed
- Automatic IP blocks stored the wrong `created` timestamp (equal to the expiry)
  because `Joomla\CMS\Date::add()` mutates the date object in place.
- Block responses now guard against already-sent headers and send
  `X-Content-Type-Options: nosniff`.

## [1.0.3] - 2026-06-18

### Fixed
- Update server manifest now matches Joomla 5.x / 6.x correctly. The
  `targetplatform` version regex escaped the dot (`[56]\.[0-9]+`) instead of
  treating it as a wildcard.

### Changed
- Build script (`build/build.ps1`) is now tracked in the repository and a
  release checklist was added at `docs/RELEASING.md`.

## [1.0.2] - 2026-06-17

### Added
- File Integrity Scanner now runs as a chunked AJAX job with a live progress bar
  showing the percentage and the file currently being hashed. This also avoids PHP
  execution-timeout limits on large sites.

### Changed
- Baseline and scan are driven by new `scanner.start` / `scanner.step` JSON endpoints
  instead of a single blocking request.

## [1.0.1] - 2026-06-17

### Added
- **Web Application Firewall** (system plugin engine + component UI): inspects request
  parameters, URI and User-Agent for SQL injection, XSS, file inclusion / path traversal,
  command injection, bad bots/scanners and known exploit paths.
- WAF modes: Off / Detection-only / Block, per-category toggles and custom regex rules.
- Escalation of repeat WAF offenders to the IP block list.
- New `#__jsecdash_waf_log` table with an incremental schema update so existing installs
  receive it automatically on update.
- WAF dashboard view: 24h summary, category breakdown, top triggered rules and event log.
- Package (`pkg_jsecdash`), build script and GitHub Actions release workflow.
- Declared support for Joomla 5 and Joomla 6.

## [1.0.0] - 2026-06-16

### Added
- Initial release: security dashboard, health check, IP blocking (manual & automatic
  login-lockout), `.htaccess` generator, file integrity scanner with quarantine,
  audit log and database backup.
- System plugin with login-failure tracking, IP enforcement and admin-secret URL hardening.

[1.1.2]: https://github.com/npsaltakis/Joomla-Security-Dashboard/releases/tag/v1.1.2
[1.1.1]: https://github.com/npsaltakis/Joomla-Security-Dashboard/releases/tag/v1.1.1
[1.1.0]: https://github.com/npsaltakis/Joomla-Security-Dashboard/releases/tag/v1.1.0
[1.0.5]: https://github.com/npsaltakis/Joomla-Security-Dashboard/releases/tag/v1.0.5
[1.0.4]: https://github.com/npsaltakis/Joomla-Security-Dashboard/releases/tag/v1.0.4
[1.0.3]: https://github.com/npsaltakis/Joomla-Security-Dashboard/releases/tag/v1.0.3
[1.0.2]: https://github.com/npsaltakis/Joomla-Security-Dashboard/releases/tag/v1.0.2
[1.0.1]: https://github.com/npsaltakis/Joomla-Security-Dashboard/releases/tag/v1.0.1
[1.0.0]: https://github.com/npsaltakis/Joomla-Security-Dashboard/releases/tag/v1.0.0
