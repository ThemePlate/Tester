# Upgrade guide

## From 2.x to 3.0

> Draft: this section is incomplete until v3.0.0 is tagged.

### Requirements

- PHP 8.2 or later.
- WordPress 6.5 or later. The shipped `phpcs.xml` sets `minimum_supported_wp_version` to `6.5`.
- `themeplate/cli` `^3`.
- The tools Tester installs: `phpunit/phpunit` `^9.6`, `yoast/phpunit-polyfills` `^4.0`, `phpstan/phpstan` `^2.0`, `szepeviktor/phpstan-wordpress` `^2.0`, `wp-coding-standards/wpcs` `^3.0`, `symfony/process` `^7.0` and `rector/rector` `^2.0`.

### Breaking changes

#### PHPCompatibility is no longer installed

- Affects: projects whose `phpcs.xml` references `PHPCompatibilityWP` or `PHPCompatibility`, or sets `testVersion`.
- If not migrated: a `PHPCompatibilityWP` or `PHPCompatibility` rule reference makes phpcs stop with an error, because the referenced standard is not installed.
- Migrate: remove whichever of the two rules your `phpcs.xml` references, and remove the `testVersion` config wherever it appears:

  ```xml
  <config name="testVersion" value="7.4-" />
  <rule ref="PHPCompatibilityWP" />
  ```

#### PHPUnit 11 is no longer allowed

- Affects: projects whose tests ran on PHPUnit 11 under Tester 2, which allowed `phpunit/phpunit` `^9.5|^11.0`.
- If not migrated: Composer cannot install Tester 3 next to a `phpunit/phpunit` constraint of your own that excludes 9.6. Without one, tests run on PHPUnit 9.6, which reads no attributes. A test that takes its data from `#[DataProvider]` runs without arguments and errors, a method marked only with `#[Test]` is not run, and calls to methods added in PHPUnit 10, such as `name()`, fail.
- Migrate: change a `phpunit/phpunit` constraint of your own to `^9.6`, use the PHPUnit 9 schema in `phpunit.xml`, turn attributes into annotations, and call `getName( false )` instead of `name()`:

  ```php
  // 2.x on PHPUnit 11
  #[DataProvider( 'values' )]
  public function test_value( string $value ): void {}
  // 3.0
  /** @dataProvider values */
  public function test_value( string $value ): void {}
  ```

#### `dump` run from code needs a string path

- Affects: code that runs `DumpCommand` itself, with an input it builds, such as `ArrayInput`, and passes an int, float or bool as `path`. Running `themeplate dump` from a shell is not affected.
- If not migrated: the command throws a `TypeError` instead of converting the value, and copies nothing. Tester 2 dumped into a folder named after the converted value: `5` gave a folder named `5`, `1.5` one named `1.5`, and `true` one named `1`.
- Migrate: pass the path as a string, for example `'path' => (string) $path`.

### Behaviour changes

#### `lint` checks files in folders named `cache`

- Affects: projects that lint with Tester's default `phpcs.xml`, or with a copy made by `themeplate dump`, and have PHP files in a folder named `cache`, including a project whose own folder is named `cache`.
- If not migrated: the default `phpcs.xml` now reports errors in those files, which it skipped before, so `lint` can fail. A copy made by `themeplate dump` keeps the old pattern and keeps skipping them.
- Migrate: fix the reported files, or exclude the folder in your own `phpcs.xml`. In a dumped copy, replace the old pattern:

  ```xml
  <!-- 2.x -->
  <exclude-pattern>.cache</exclude-pattern>
  <!-- 3.0 -->
  <exclude-pattern>/\.cache/*</exclude-pattern>
  ```

#### The default `phpstan.neon` analyses as PHP 8.2

- Affects: projects that analyse with Tester's default `phpstan.neon`, with no `phpstan.neon` of their own.
- If not migrated: PHPStan assumes PHP 8.2 whatever PHP it runs on, so code that needs a later PHP version can raise static-analysis errors.
- Migrate: no change for code that supports PHP 8.2. A project with a higher floor sets `phpVersion` in its own `phpstan.neon`.

#### `setup` no longer adds `wp-content/db.php`

- Affects: test suites that rely on the `wp-content/db.php` drop-in in the WordPress test install, or use that file as one that always exists.
- If not migrated: nothing fails during setup. In a fresh install the file is missing, and a test that reads it gets no file. An install that Tester 2 made keeps its `db.php` until `.cache` is recreated.
- Migrate: point such tests at a file every WordPress install has. To match a fresh install, delete `.cache` and run `themeplate setup` again.

#### `setup` with `latest` installs the release the version check offers

- Affects: anyone running `themeplate setup` with `--wp-version=latest`, the default.
- If not migrated: setup installs the release that the WordPress version check marks as the upgrade, with the test library from that release's tag, also for a first release such as 7.2. Setup stops with an error when the version check returns no such offer, more than one, or one with an invalid version.
- Migrate: no code change. Pass an explicit `--wp-version` to pin a release.
