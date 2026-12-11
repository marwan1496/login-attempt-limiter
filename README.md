<p align="center"><img src=".wordpress-org/banner-1544x500.png" alt="Login Attempt Limiter"></p>

# Login Attempt Limiter

[![WordPress](https://img.shields.io/badge/WordPress-6.2%2B-21759b?logo=wordpress&logoColor=white)](https://wordpress.org) [![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php&logoColor=white)](https://www.php.net) [![License](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)](LICENSE) [![CI](https://github.com/marwan1496/login-attempt-limiter/actions/workflows/ci.yml/badge.svg)](https://github.com/marwan1496/login-attempt-limiter/actions/workflows/ci.yml)

Temporarily block an IP address after too many failed login attempts.

Protect your login form from brute-force attacks. After a configurable number of failed logins, the visitor's IP address is blocked for a set time.

## Features

* Configurable allowed attempts, counting window and lockout length
* Overview of IPs locked now, lockouts and failed attempts in the last 24 hours
* Unlock a single IP or all of them with one click
* Allowlist so you can never lock yourself out
* Works for the login form and XML-RPC logins
* IPv4 and IPv6 support; optional reverse-proxy and Cloudflare IP detection
* Atomic counting in a dedicated table, daily automatic cleanup
* Never stores usernames or passwords

## Privacy

The plugin stores the IP address, number of failed attempts and timestamps of visitors who fail to log in. Data is deleted automatically after the counting window or lockout has passed. Suggested privacy policy text is added to the WordPress privacy policy guide.

## Hooks

* `lalim_client_ip` (filter) — change the detected client IP.

## Requirements

* WordPress 6.2 or newer
* PHP 7.4 or newer

## Installation

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate it through the **Plugins** screen.
3. Go to **Settings → Login Limiter** to review the rules and add your IP to the allowlist.

## FAQ

**I locked myself out. What now?**  

Wait for the lockout to end, log in from an allowlisted IP, or remove the row from the `wp_lalim_attempts` table in the database. Add your IP to the allowlist to prevent this.

**My site is behind Cloudflare or a proxy.**  

Choose the matching header under Visitor IP. Only do this if the header is set by a proxy you control, otherwise it can be forged.

**Does it block REST or application-password requests?**  

It limits logins that go through the standard WordPress authentication flow, including wp-login.php and XML-RPC.

**Is data removed on uninstall?**  

Yes. The table, settings and scheduled cleanup are removed when you delete the plugin.

## Development

```bash
composer install
composer lint   # WordPress Coding Standards (phpcs)
composer fix    # auto-fix what can be fixed
```

The plugin follows the [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/). User-facing strings are translatable with the `login-attempt-limiter` text domain.

```
login-attempt-limiter/
|-- login-attempt-limiter.php      # plugin header and bootstrap
|-- includes/       # classes
|-- assets/         # admin CSS/JS
|-- uninstall.php   # removes plugin data
`-- readme.txt      # WordPress.org listing
```

## Release

Bump the version in the plugin header, `readme.txt` (Stable tag and changelog) and the version constant, then push a tag such as `1.0.0`. The workflow in `.github/workflows/deploy-wporg.yml` publishes to WordPress.org when the `SVN_USERNAME` and `SVN_PASSWORD` repository secrets are set. Listing images live in `.wordpress-org/`.

## License

GPL-2.0-or-later. Copyright Marwan Shokry ([@marwan1496](https://github.com/marwan1496)).
