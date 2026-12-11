=== Login Attempt Limiter ===
Contributors: mshokry
Tags: security, login, brute force, limit login attempts, lockout
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Temporarily block an IP address after too many failed login attempts.

== Description ==

Protect your login form from brute-force attacks. After a configurable number of failed logins, the visitor's IP address is blocked for a set time.

**Features**

* Configurable allowed attempts, counting window and lockout length
* Overview of IPs locked now, lockouts and failed attempts in the last 24 hours
* Unlock a single IP or all of them with one click
* Allowlist so you can never lock yourself out
* Works for the login form and XML-RPC logins
* IPv4 and IPv6 support; optional reverse-proxy and Cloudflare IP detection
* Atomic counting in a dedicated table, daily automatic cleanup
* Never stores usernames or passwords

**Privacy**

The plugin stores the IP address, number of failed attempts and timestamps of visitors who fail to log in. Data is deleted automatically after the counting window or lockout has passed. Suggested privacy policy text is added to the WordPress privacy policy guide.

= Hooks =

* `lalim_client_ip` (filter) — change the detected client IP.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate it through the **Plugins** screen.
3. Go to **Settings → Login Limiter** to review the rules and add your IP to the allowlist.

== Frequently Asked Questions ==

= I locked myself out. What now? =

Wait for the lockout to end, log in from an allowlisted IP, or remove the row from the `wp_lalim_attempts` table in the database. Add your IP to the allowlist to prevent this.

= My site is behind Cloudflare or a proxy. =

Choose the matching header under Visitor IP. Only do this if the header is set by a proxy you control, otherwise it can be forged.

= Does it block REST or application-password requests? =

It limits logins that go through the standard WordPress authentication flow, including wp-login.php and XML-RPC.

= Is data removed on uninstall? =

Yes. The table, settings and scheduled cleanup are removed when you delete the plugin.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
