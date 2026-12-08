# ApplyFilters PHP Upgrade Readiness

[![Coding Standards](https://github.com/wpankit/applyfilters-php-upgrade-readiness/actions/workflows/coding-standards.yml/badge.svg)](https://github.com/wpankit/applyfilters-php-upgrade-readiness/actions/workflows/coding-standards.yml)
[![Tests](https://github.com/wpankit/applyfilters-php-upgrade-readiness/actions/workflows/tests.yml/badge.svg)](https://github.com/wpankit/applyfilters-php-upgrade-readiness/actions/workflows/tests.yml)
[![Plugin Check](https://github.com/wpankit/applyfilters-php-upgrade-readiness/actions/workflows/plugin-check.yml/badge.svg)](https://github.com/wpankit/applyfilters-php-upgrade-readiness/actions/workflows/plugin-check.yml)
[![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](LICENSE)

![ApplyFilters PHP Upgrade Readiness](.wordpress-org/banner-1544x500.png)

Check your plugins and themes before you change your site's PHP version. The scanner reads the code (it never runs it) and lists everything that PHP 8.1 to 8.6 removed or deprecated, with the file, the line and how to fix it.

## Features

- **Every plugin and theme:** active or not, picked one by one or all at once.
- **Any target version:** check for PHP 8.1 up to 8.6, and switch the version without scanning again.
- **Never hangs the site:** the scan works in short steps, can be stopped at any time, and keeps everything found so far.
- **Keeps going when you leave:** the scan carries on in the background with WP-Cron.
- **Fewer false alarms:** code behind `function_exists()`, `extension_loaded()`, `defined()` or a PHP version check is marked low risk, not an error.
- **WP-CLI:** `wp af-php-scan run --target=8.5`.
- **AI agents:** start a scan and read the results through the WordPress Abilities API (WordPress 6.9 and later).

Every feature is free.

## Requirements

- WordPress 6.0 or later
- PHP 7.2 or later

## Development

Clone the repository into a WordPress site's plugins folder and install the coding standards tools:

```bash
cd wp-content/plugins
git clone https://github.com/wpankit/applyfilters-php-upgrade-readiness.git
cd applyfilters-php-upgrade-readiness
composer install
```

| Command | What it does |
|---|---|
| `composer lint` | Checks the code against the WordPress Coding Standards and PHP 7.2+ compatibility, using `phpcs.xml.dist`. |
| `composer format` | Fixes the issues that can be fixed automatically. |
| `composer test` | Runs the engine tests in `tests/run.php`: plain PHP, no WordPress or PHPUnit needed. |

`php tests/scan-folder.php /path/to/wp-content/plugins 8.5` scans a whole plugins folder without WordPress, which is handy for checking the rules against real code.

### Project layout

| Path | Contents |
|---|---|
| `applyfilters-php-upgrade-readiness.php` | Plugin header, constants and bootstrap |
| `rules/rules.php` | The rules, as data: what each PHP version removed or deprecated, and how to fix it |
| `includes/` | Scanner, file listing, the time-boxed scan runner, background mode, admin screen, WP-CLI and abilities |
| `assets/` | Admin screen script and styles (plain JavaScript, no build step) |
| `tests/` | Engine tests and the folder-scan tool (command line only, never shipped) |
| `.wordpress-org/` | Icon, banners and screenshots for the WordPress.org listing |

Development files are marked `export-ignore` in `.gitattributes`, so they never reach the plugin zip. `.pcpignore` keeps them out of local Plugin Check runs too.

When a rule or the scanner's logic changes, raise `version` in `rules/rules.php`: the admin screen then marks older results as out of date.

### Checks on every pull request

- **Coding Standards:** PHPCS with the WordPress Coding Standards and PHPCompatibilityWP.
- **PHP Lint:** every PHP file must parse on PHP 7.2 through 8.5.
- **Tests:** the engine tests on PHP 7.2 through 8.5.
- **Plugin Check:** the official WordPress.org Plugin Check, run on the plugin as it ships.

## Releasing

For maintainers:

1. In a pull request, set the new version in the plugin header, in `AFPCS_VERSION` and in the `Stable tag` of `readme.txt`, and add the changelog entry.
2. Merge it, then get the plugin zip from the **Build plugin zip** workflow:
   - run it by hand from `main` (Actions > Build plugin zip > Run workflow) and download the zip under **Artifacts** on the run's page, or
   - [publish a release](https://github.com/wpankit/applyfilters-php-upgrade-readiness/releases/new) from `main` with the tag `X.Y.Z` or `vX.Y.Z`, and the zip is attached to the release.

   The workflow first checks that the three version numbers match (and the release tag, for a release). Don't use GitHub's "Source code (zip)" download: its folder name can differ from the plugin slug, so WordPress would install it as a second plugin.
3. Commit the release to the WordPress.org SVN repository by hand: the zip's files to `tags/X.Y.Z` and `trunk`, and `.wordpress-org/` to `assets/` when the listing images change. Nothing in this repository has WordPress.org credentials.

## Contributing

Bug reports, ideas and pull requests are welcome. Please read [CONTRIBUTING.md](CONTRIBUTING.md) first; everyone taking part follows the [Code of Conduct](CODE_OF_CONDUCT.md).

## Security

Please report security issues privately, as described in [SECURITY.md](SECURITY.md).

## License

[GPL-2.0-or-later](LICENSE). Made by [ApplyFilters](https://applyfilters.com/).
