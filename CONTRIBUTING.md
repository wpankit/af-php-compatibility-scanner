# Contributing to ApplyFilters PHP Upgrade Readiness

Thanks for helping improve the plugin. This guide explains how to report problems, suggest features and send code.

## Questions and support

Please ask on the [WordPress.org support forum](https://wordpress.org/support/plugin/applyfilters-php-upgrade-readiness/). GitHub issues are for bugs and feature ideas.

## Reporting a bug

Search the [open issues](https://github.com/wpankit/applyfilters-php-upgrade-readiness/issues) first. If the bug is new, open a [bug report](https://github.com/wpankit/applyfilters-php-upgrade-readiness/issues/new?template=bug_report.yml) with the steps to reproduce it and your plugin, WordPress and PHP versions.

A wrong result is a bug too: something reported that is fine on the target PHP version, or old code that the scan missed. Please include the lines of code involved.

Found a security issue? Please don't open an issue; follow [SECURITY.md](SECURITY.md) instead.

## Suggesting a feature

Open a [feature request](https://github.com/wpankit/applyfilters-php-upgrade-readiness/issues/new?template=feature_request.yml) and describe the problem it would solve.

## Translating

Translations are managed on [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/applyfilters-php-upgrade-readiness/).

## Contributing code

### Set up

1. Run WordPress locally, for example with [Local](https://localwp.com/), [wp-env](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-env/) or [DDEV](https://ddev.com/).
2. Fork this repository and clone your fork into `wp-content/plugins/applyfilters-php-upgrade-readiness`.
3. Run `composer install` to get the coding standards tools.
4. Activate the plugin; the scanner is under **Tools → PHP Readiness**.

### Make your change

- Create a branch from `main`. `main` is protected, so every change arrives through a pull request.
- Keep each pull request to one topic.
- Follow the [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/). `composer lint` must pass; `composer format` fixes most issues.
- The code must keep working on PHP 7.2 and WordPress 6.0. The scanner itself must run the same on every PHP version from 7.2 to the newest, because sites check before they upgrade.
- Prefix new functions, classes, options and hooks with `afpcs_` / `AFPCS_`, and use the `applyfilters-php-upgrade-readiness` text domain.
- Escape output, sanitize input, and check capabilities and nonces.
- New rules come from the official [PHP migration guides](https://www.php.net/manual/en/appendices.php). Add a test for each one, and raise `version` in `rules/rules.php`.

### Test it

- `composer test` runs the engine tests. Run them on the oldest and newest PHP versions you have.
- For changes to the admin screen, background scanning or the abilities, try a full scan, Stop and Continue, and a reload in the middle of a scan.

### Open the pull request

Fill in the template: what changed, why, and how you tested it. The checks (Coding Standards, PHP Lint, Tests and Plugin Check) must pass before the pull request is merged.

## Code of Conduct

This project follows the [Contributor Covenant](CODE_OF_CONDUCT.md). By taking part, you agree to follow it.

## License

By contributing, you agree that your contributions are licensed under the [GPL-2.0-or-later](LICENSE) license.
