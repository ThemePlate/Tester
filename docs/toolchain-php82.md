# Toolchain version compatibility on PHP 8.2+

Researched 2026-12-07 from Packagist metadata (`require` fields of each release), upstream repositories and official docs. Versions are those current on that date.

## Summary

| Tool | Supported range on PHP 8.2+ | Notes |
| --- | --- | --- |
| PHPUnit with the WordPress test library | `^9.6` (PHPUnit 9 on every PHP 8.2+) | WP core's own suite is still PHPUnit 8/9 with polyfills 1.x; PHPUnit 10+ is not supported by the WP test library |
| yoast/phpunit-polyfills | `^1.1` for WP integration tests | WP core pins `^1.1.0`; 2.x/3.x/4.x only matter for PHPUnit 10+ |
| PHPUnit for unit tests only (no WP library) | `^11.5` (PHP >= 8.2), `^12.5` (PHP >= 8.3) | PHPUnit 13 needs PHP >= 8.4.1 |
| rector/rector | `^2.0` (PHP `^7.4 \| ^8.0`) with phpstan `^2` | Each 2.x minor raises its phpstan floor; 1.x pairs with phpstan 1 |
| phpstan/phpstan | `^2.1` (PHP `^7.4 \| ^8.0`) | 1.12 is the last 1.x |
| szepeviktor/phpstan-wordpress | `^2.0` (phpstan `^2.0`, PHP `^7.4 \| ^8.0`) | `^1.3` is for phpstan 1 only |
| wp-coding-standards/wpcs | `^3.0` .. `3.4` (PHP >= 7.2 from 3.3) | Needs squizlabs/php_codesniffer `^3.x` (PHPCS 4 not accepted) |
| phpcompatibility/phpcompatibility-wp | `^2.1` (stable) | `testVersion 8.2-` is accepted syntactically, but the 9.x sniffs know nothing past PHP 7.4 |
| symfony/console, symfony/process | `^7.0` (PHP >= 8.2); 7.4 is the newest 7.x | `#[AsCommand]` works; `$defaultName`/`$defaultDescription` removed in 7.0 |

## PHPUnit and the WordPress test library

- The WordPress core handbook table "PHPUnit Compatibility and WordPress Versions" (last modified Aug 2026) lists PHPUnit 9 as the version for PHP 8.0 to 8.5 for every WordPress release from 6.5 through 7.1. Source: https://make.wordpress.org/core/handbook/references/phpunit-compatibility-and-wordpress-versions/
- WP core's `composer.json` requires only `yoast/phpunit-polyfills: ^1.1.0` (dev) on branches 6.5, 6.6, 6.7, 6.8, 6.9, 7.0 and trunk, and takes PHPUnit transitively from it. Source: https://github.com/WordPress/wordpress-develop/blob/trunk/composer.json (and the same file on each release branch).
- Polyfills 1.1.x requires `phpunit/phpunit: ^4.8.36 || ... || ^9.0`, so PHPUnit 9.6 is the ceiling in core. Source: https://packagist.org/packages/yoast/phpunit-polyfills (1.1.5 `require`).
- The test library's adapter class extends the Polyfills `TestCase` and documents "polyfills for assertions and expectation methods added between PHPUnit 4.8 - 9.6". Source: https://github.com/WordPress/wordpress-develop/blob/trunk/tests/phpunit/includes/phpunit-adapter-testcase.php
- Core's bootstrap only enforces a minimum (`5.7.21`) and loads the Polyfills autoloader (or `WP_TESTS_PHPUNIT_POLYFILLS_PATH`); it has no maximum check, but the library code itself targets PHPUnit <= 9.6 (see the trac ticket below). Source: https://github.com/WordPress/wordpress-develop/blob/trunk/tests/phpunit/includes/bootstrap.php
- Core trac ticket 62004 ("Test suite: update the tests for PHPUnit 10/11 and get ready for PHPUnit 12") states: "At this moment, the WP Core PHPUnit tests are run on PHPUnit 8 and 9 with the PHPUnit Polyfills 1.x." It is an open meta ticket; the plan is to skip PHPUnit 10 and 11.0, support 11.3.3+ later, and move to polyfills 3 or 4 only when that work lands. Source: https://core.trac.wordpress.org/ticket/62004
- Ticket 60551 ("WordPress test lib isn't compatible with latest phpunit") is a concrete failure: PHPUnit 11.0.3 on PHP 8.2 breaks the test library because `parseTestMethodAnnotations()` no longer exists. Source: https://core.trac.wordpress.org/ticket/60551
- Yoast PHPUnit Polyfills README, "PHPUnit support": 1.x covers PHPUnit 4.8-9.x; 2.x covers 5.7-10.x; 3.x covers 6.4-11.x; 4.x covers 7.5-12.x; 3.x and 4.x "don't support running tests on PHPUnit 10". Polyfills 4.0.0 (PHP >= 7.1) requires `phpunit/phpunit ^7.5 || ^8.0 || ^9.0 || ^11.0 || ^12.0`. Sources: https://github.com/Yoast/PHPUnit-Polyfills/blob/4.x/README.md and https://github.com/Yoast/PHPUnit-Polyfills/blob/4.x/CHANGELOG.md
- PHPUnit PHP requirements (Packagist `require.php` of the latest of each major, and the official table): 9.6 `>=7.3`; 10.5 `>=8.1`; 11.5 `>=8.2`; 12.5 `>=8.3`; 13.5 `>=8.4.1`. Status on 2026-12-07: 13 and 12 bugfix support, 11 and 9 life support. Sources: https://phpunit.de/supported-versions.html and https://packagist.org/packages/phpunit/phpunit

### Verdict: PHPUnit 9 vs 11 for integration tests

Integration tests that load the WordPress test library (WP 6.5 through current) must run on PHPUnit 9.6 with yoast/phpunit-polyfills 1.x, on every PHP from 7.3 to 8.5. PHPUnit 11 is not a supported combination for the WP test library: core itself has not migrated, and a PHPUnit 11 run of the library fails at least on removed annotation APIs (ticket 60551).

PHPUnit 11 (and 12 on PHP >= 8.3) is viable only for unit tests that do not load the WordPress test library (Brain Monkey style). A tester that offers both types therefore cannot use a single PHPUnit major for both on PHP 8.2+: either pin `^9.6` overall (simplest, matches the existing `^9.5|^11.0` intent but should drop `^11.0` for integration), or keep the constraint `^9.6 || ^11.5` and have integration runs resolve to 9.6 (Composer will pick 11.5 on PHP 8.2+ by default, so this needs an explicit pin or a separate install for integration tests).

For polyfills, `^1.1` is the only line that WP core exercises; `^3.1 || ^4.0` only pairs with PHPUnit 11/12 unit-only setups.

## rector, PHPStan 2 and szepeviktor/phpstan-wordpress

- phpstan/phpstan 2.x (2.0.4 .. 2.4.0): `php ^7.4|^8.0`. 1.12.34 is the last 1.x (`php ^7.2|^8.0`). Source: https://packagist.org/packages/phpstan/phpstan
- szepeviktor/phpstan-wordpress v2.0.x (latest 2.0.4): `php ^7.4 || ^8.0`, `phpstan/phpstan ^2.0`, `php-stubs/wordpress-stubs >=6.6.2`. v1.3.5 is the last release for phpstan 1 (`^1.10.31`). Source: https://packagist.org/packages/szepeviktor/phpstan-wordpress
- rector/rector 2.x (2.0.19 .. 2.9.3): `php ^7.4|^8.0`, and it requires `phpstan/phpstan` with a rising floor per minor: 2.0 `^2.1.17`, 2.1 `^2.1.18`, 2.2 `^2.1.33`, 2.3 `^2.1.40`, 2.4 `^2.2.2`, 2.5 `^2.2.6`, 2.6 `^2.2.14`, 2.7 `^2.3.0`, 2.8 `^2.3.5`, 2.9 `^2.4`. rector 1.x requires phpstan `^1.x`. Rector also declares `conflict` with the rector-* extension packages. Source: https://packagist.org/packages/rector/rector
- Pairing: rector `^2.0` with phpstan `^2.1` and szepeviktor `^2.0` resolves together; mixing rector 2 with phpstan 1 or szepeviktor 1.x does not. Since rector's floor moves with each minor, constrain tester to `phpstan/phpstan ^2.1` and let rector (if added) pull the floor it needs.
- Current tester constraint `phpstan/phpstan ^1.6|^2.0` plus `szepeviktor/phpstan-wordpress ^1.3|^2.0` allows a mixed resolve in principle (Composer will keep both on the same major because szepeviktor 1.x needs phpstan 1.x and 2.x needs 2.x); on PHP 8.2+ narrow both to `^2`.

## WPCS 3 and PHPCompatibilityWP with `testVersion 8.2-`

- wp-coding-standards/wpcs 3.4.1: `php >=7.2`, `squizlabs/php_codesniffer ^3.13.5`, `phpcsstandards/phpcsutils ^1.2.3`, `phpcsstandards/phpcsextra ^1.5.1`. Its README says sniffs are tested on PHP 7.2 to 8.6. Sources: https://packagist.org/packages/wp-coding-standards/wpcs and https://github.com/WordPress/WordPress-Coding-Standards/blob/develop/README.md
- WPCS README recommends `testVersion 7.2-` for the last three WordPress releases; WordPress 7.0+ itself requires PHP >= 7.4 (core `composer.json`).
- phpcompatibility/phpcompatibility-wp 2.1.8 (stable, 2025-10-18) requires `phpcompatibility/php-compatibility ^9.0` and `squizlabs/php_codesniffer ^3.3`. PHPCompatibility 9.3.5 was released 2019-12-27; its README lists testing on PHP 5.3 to 7.4. `testVersion 8.2-` (open-ended range, supported since 7.1.3) parses, but 9.x has no checks for PHP 8.0+ features or removals. Sources: https://packagist.org/packages/phpcompatibility/phpcompatibility-wp and https://github.com/PHPCompatibility/PHPCompatibility/blob/develop/README.md
- PHP 8.x coverage lives only in PHPCompatibility 10.0.0-alpha1..alpha3 (alpha3 2026-11-17) and PHPCompatibilityWP 3.0.0-alpha1..alpha3, both unstable. 10.0.0-alpha3 requires `squizlabs/php_codesniffer ^4.0.2` and PHP >= 7.2, while WPCS 3.4.1 requires PHPCS `^3.13.5`, so WPCS 3 and PHPCompatibility 10 cannot be installed together. Source: https://github.com/PHPCompatibility/PHPCompatibility/blob/develop/CHANGELOG.md and Packagist `require` for each tag.
- Conclusion: WPCS 3 and phpcompatibility-wp `^2.1` install cleanly on PHP 8.2+ and run with `testVersion 8.2-`, but the compatibility check is effectively a no-op for PHP 8.x issues. Real 8.x checking requires the pre-release PHPCompatibility 10 line and PHPCS 4, which conflicts with WPCS 3.

## symfony/console and symfony/process 7

- symfony/console and symfony/process 7.0 through 7.4 (latest 7.4.24): `php >=8.2`. 8.x needs PHP >= 8.4. 6.4 needs `>=8.1`; 5.4 needs `>=7.2.5`. Source: https://packagist.org/packages/symfony/console and https://packagist.org/packages/symfony/process
- `#[AsCommand]` was added in Symfony 5.3 (console CHANGELOG), `Command::$defaultName` and `$defaultDescription` were deprecated in 6.1 and removed in 7.0 (UPGRADE-7.0), and `getDefaultName()` is deprecated in 7.3. Sources: https://github.com/symfony/symfony/blob/7.4/UPGRADE-7.0.md, https://github.com/symfony/symfony/blob/6.4/UPGRADE-6.1.md, https://github.com/symfony/console/blob/7.4/Command/Command.php
- Tester's commands declare their own `protected static $defaultName` and call `setName(self::$defaultName)` in `configure()`. This keeps working on 7.x because the property is now the class's own, but Symfony no longer reads it for lazy loading. Switching to `#[AsCommand(name: ..., description: ...)]` works on 5.4+ with PHP 8 and is the supported form on 7.
- themeplate/cli 1.6.0 requires `php ^7.4|^8.2`, `symfony/console ^5.4|^7.0`, `symfony/process ^5.4|^7.0`, so a v3 baseline of PHP 8.2 with Symfony `^7.0` is within what cli already allows. Source: https://packagist.org/packages/themeplate/cli

## Suggested v3 constraints on PHP `^8.2`

```
"phpunit/phpunit": "^9.6",            (integration tests; ^11.5 only for unit-only use)
"yoast/phpunit-polyfills": "^1.1",    (WP core's own pin)
"phpstan/phpstan": "^2.1",
"szepeviktor/phpstan-wordpress": "^2.0",
"wp-coding-standards/wpcs": "^3.0",
"phpcompatibility/phpcompatibility-wp": "^2.1",
"squizlabs/php_codesniffer": "^3.13",
"symfony/console": "^7.0",
"symfony/process": "^7.0"
```
