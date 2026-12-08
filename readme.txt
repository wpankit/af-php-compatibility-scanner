=== ApplyFilters PHP Upgrade Readiness ===
Contributors: ankitmaru
Tags: php, compatibility, php 8, upgrade, scanner
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.2
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Check your plugins and themes before a PHP upgrade. Finds code that breaks or is deprecated on PHP 8.1 to 8.6, without slowing your site.

== Description ==

Your host wants you on a newer PHP version. Will your site survive the switch?

ApplyFilters PHP Upgrade Readiness reads the code of your plugins and themes and lists everything that stops working, or starts showing warnings, on the PHP version you pick. Each problem comes with the file, the line, the code itself and a plain-language fix.

This plugin is made by ApplyFilters. It is not affiliated with or endorsed by the PHP Group.

= What it checks =

* PHP 8.1, 8.2, 8.3, 8.4, 8.5 and 8.6.
* Functions, constants and variables that PHP removed or deprecated, such as `each()`, `create_function()`, `utf8_encode()` and the old `mysql_*` functions.
* Old syntax, such as `"${var}"` string interpolation, curly brace string offsets and typed parameters with a `null` default but no `?` in the type.
* Extensions that are gone, such as mcrypt and mysql.

The rules come from the official PHP migration guides.

= Built not to get in your way =

* **Never hangs your site.** The scan works in short steps of a few seconds each, so no request runs long enough to time out.
* **Stop at any time.** Everything found so far is kept. Continue later from the same file.
* **Close the tab, come back later.** The scan keeps going in the background with WP-Cron, a few seconds at a time.
* **Large plugins are fine.** Memory use is kept low. A file too big to check safely is listed with the reason, never skipped silently.
* **Pick what to scan.** Active plugins and themes, everything, or only the ones you choose.
* **Scan once, check any version.** Switch the PHP version and the results update without scanning again.

= Fewer false alarms =

Many plugins already protect themselves. They check that a function exists before calling it, or ship their own copy for newer PHP. The scanner spots this and marks those findings as **Low risk**, kept apart from real errors.

= Private and safe =

* The scan only reads files. It never runs, changes or uploads your code.
* No account, no API key, no data sent anywhere.
* Results are stored in your own database and removed when you delete the plugin.

= WP-CLI =

Scan from the command line too:

`wp af-php-scan run --target=8.4`

Add `--all` to include inactive plugins and themes, and `--details` to print every finding with its file and line.

= Works with AI agents =

On WordPress 6.9 and newer, the scanner registers three abilities with the WordPress Abilities API:

* `applyfilters-php-upgrade-readiness/start-scan`: start a scan of active plugins and themes, all of them, or the ones you name.
* `applyfilters-php-upgrade-readiness/continue-scan`: scan a few more seconds and report progress.
* `applyfilters-php-upgrade-readiness/get-results`: the results for any PHP version, and the full problem list for one plugin or theme.

Through the WordPress MCP adapter, an AI assistant can then answer "Is this site ready for PHP 8.5?" on its own, and an agency can check many sites the same way. Only administrators can use the abilities, and they are also available in the REST API under `/wp-abilities/v1/`.

= Good to know =

The scanner reads code without running it. It finds the problems listed above, but it cannot see problems that only appear while code runs, such as a value that turns out to be `null` at runtime. Always test on a staging site before you change the PHP version of a live site.

== Installation ==

1. Install the plugin from **Plugins → Add New**, or upload the plugin folder to `/wp-content/plugins/`.
2. Activate it.
3. Go to **Tools → PHP Readiness**.
4. Choose the PHP version you plan to move to, pick what to scan and press **Start scan**.

== Frequently Asked Questions ==

= Will the scan slow down my site? =

No. It runs only after you start a scan, in short steps of a few seconds: on the scanner screen while it is open, and with WP-Cron in the background when you leave. It never runs on its own. Visitors are not affected.

= What do "May break", "Warnings" and "Low risk" mean? =

**May break**: the code calls something that the chosen PHP version removed. When that code runs, PHP stops with a fatal error. Some code only runs in rare cases (an export, a settings screen, an old fallback), so a site can look fine until then.

**Warnings**: the code uses something deprecated. It still works, but PHP logs a notice, and a later version will remove it.

**Low risk**: the code uses something removed or deprecated, but checks for it first or ships its own replacement. Usually safe.

= A plugin shows errors. What should I do? =

First update the plugin; the author may have fixed it already. If the newest version still shows errors, send the author the file names and lines from the report, or look for an alternative plugin.

= Does a clean result mean my site is safe to upgrade? =

It means none of the known problems were found in the code. Some problems only appear while code runs, so test on a staging site before you switch.

= Can it check versions older than PHP 8.1? =

Version 8.1 is the oldest target, but problems removed in earlier versions, such as the `mysql_*` functions from PHP 7.0, are still reported.

= Does it work on large sites? =

Yes. A site with WooCommerce and over 2,900 PHP files was scanned in under 10 seconds in testing. Speed depends on your server.

= Does it change my files? =

No. It only reads them.

== Screenshots ==

1. Choose the PHP version and what to scan.
2. Progress, with a Stop button. Results found so far are always kept.
3. A summary for every plugin and theme.
4. Each problem with its file, line, code and how to fix it.

== Changelog ==

= 0.1.0 =
* First release.
* Checks plugins and themes against PHP 8.1 to 8.6.
* Stop and continue scans, results for any PHP version without scanning again, low-risk detection for guarded code.
* WP-CLI command `wp af-php-scan run`.
* Abilities API support (WordPress 6.9+): start, continue and read scans from AI agents through the MCP adapter, or the REST API.

== Upgrade Notice ==

= 0.1.0 =
First release.
