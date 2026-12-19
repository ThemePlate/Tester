# ThemePlate Tester

Upgrading from 2.x? See [UPGRADE.md](UPGRADE.md).

#### Available commands:
| Name     | Description        |
|----------|--------------------|
| analyse  | Analyse the codes  |
| dump     | Dump the configs   |
| fix      | Fix the codes      |
| lint     | Lint the codes     |
| refactor | Refactor the codes |
| setup    | Setup the tests    |
| test     | Run the tests      |

## Usage

### composer.json
```json
{
	"name": "my/package",
	"require": {
		"php": "^8.2"
	},
	"require-dev": {
		"themeplate/tester": "*"
	},
	"autoload-dev": {
		"psr-4": {
			"Tests\\": "tests"
		}
	}
}
```

### SampleTest.php
```php
namespace Tests;

use ThemePlate\Tester\Utils;

class SampleTest extends WP_UnitTestCase {
	public function test_sample() {
		$instance = new Class();

		Utils::invoke_inaccessible_method( $instance, 'method_name', array( 'arg1', 'arg2' ) );

		$value = Utils::get_inaccessible_property( $instance, 'property_name' );

		Utils::set_inaccessible_property( $instance, 'wanted_property', $value );

		// Do actual assertions
	}
}
```

### Process-isolated tests
An integration test that runs in its own process needs `@preserveGlobalState disabled`. With global state preserved (PHPUnit's default), PHPUnit serializes the parent's globals for the child, and when WordPress keeps a Closure there, as the WordPress 7.2 test library does, the whole run aborts with `Serialization of 'Closure' is not allowed`.

```php
/**
 * @runInSeparateProcess
 * @preserveGlobalState disabled
 */
public function test_isolated() {
	// ...
}
```

### After `composer install`, run `./vendor/bin/themeplate setup`
- Analyse `./vendor/bin/themeplate analyse`
- Lint `./vendor/bin/themeplate lint`
- Fix `./vendor/bin/themeplate fix`: exits with `0` also when violations phpcbf cannot fix remain, so run `lint` to check for them
- Refactor `./vendor/bin/themeplate refactor` (see [Refactoring](#refactoring))
- Test `./vendor/bin/themeplate test`

#### Dump the configs for customizations `./vendor/bin/themeplate dump`

#### Including Tester's ruleset
A project `phpcs.xml` can build on Tester's ruleset in place of a dumped copy. Tester's ruleset sets no basepath, so set your own:

```xml
<?xml version="1.0"?>
<ruleset name="Project">
	<arg name="basepath" value="." />
	<rule ref="./vendor/themeplate/tester/phpcs.xml" />
</ruleset>
```

The project's own `basepath` arg sets the paths that `lint`, `fix` and `refactor` show, before or after the `<rule ref>`. With none, the paths are absolute.

#### Sample composer scripts
```json
...
    "scripts": {
        "analyse": "themeplate analyse",
        "lint": "themeplate lint",
        "fix": "themeplate fix",
        "test": "themeplate test",
        "test:unit": "themeplate test --type unit",
        "test:integration": "themeplate test --type integration"
    }
...
```

#### Passing tool options
`analyse`, `lint`, `fix` and `test` pass any option they do not define to PHPStan, PHPCS, PHPCBF or PHPUnit. Composer drops the first `--` after the script name.

- On the default path: `composer run analyse -- --error-format=raw`, `composer run test:unit -- --filter=test_name`
- On a path: `composer run analyse -- src --memory-limit=1G`
- A path, then `--`, then the options: `composer run analyse -- . -- --error-format=raw`

Put the path before the first tool option. A path written after one is passed to the tool as an extra argument, next to the default path: `analyse --memory-limit=1G src` gives PHPStan both `.` and `src`.

`test --type` keeps its meaning anywhere before a `--`, as do the console's own options: `-h`, `-q`, `-v`/`-vv`/`-vvv`, `-V`, `--ansi`/`--no-ansi`, `-n`, and `--silent` on symfony/console 7.4. The console also reads a short option group that starts with one of them, so `lint -qs` passes `-qs` to PHPCS but quiets the run. To give the tool one of these options, pass it after a `--`:

- `./vendor/bin/themeplate lint -- -n` or `./vendor/bin/themeplate lint . -- -n`
- `composer run lint -- -- -n` or `composer run lint -- . -- -n`

### Refactoring
`./vendor/bin/themeplate refactor [path] [--dry-run] [--no-fix] [-- <rector args>]` runs Rector with Tester's `rector.php`, or with a `rector.php` in the project root, which replaces it.

Tester's `rector.php`:
- Applies the PHP sets up to the lowest PHP version that `require.php` in the project's `composer.json` allows: `^7.4|^8.2` applies the sets up to PHP 7.4.
- Skips `LongArrayToShortArrayRector`, whose changes WPCS reverts, and `ArrayToFirstClassCallableRector`, whose closures no longer match `has_action()` or `remove_action()` called with the array form of a callback.
- Refactors `src` and `tests`, each when it exists, and the PHP files in the project root other than `rector.php`. It never refactors `vendor`, `dependencies` or `.cache`, also when given `.` as the path.

The command:
- With a path, refactors that path in place of the config's paths. With none, it uses the config's paths.
- Passes the arguments after `--` to Rector, also with no path: `./vendor/bin/themeplate refactor -- --clear-cache`. Unlike `analyse`, `lint`, `fix` and `test`, it passes no option given before `--`. It sets Rector's `--dry-run` (`-n`), `--output-format` and `--config` (`-c`) itself, and fails when one of them is passed after `--`.
- With `--dry-run`, shows Rector's diff and changes nothing. `-n` is not short for it: before `--`, `-n` is the console's `--no-interaction`, so `refactor -n` changes files. It exits with Rector's code: `0` when Rector proposes no change, `2` when it does, and `1` on errors. The diff is in Rector's style, before phpcbf.
- Otherwise, lists the files Rector changed and any errors, then runs phpcbf on exactly those files, with the same `phpcs.xml` lookup as `fix`. `--no-fix` skips phpcbf.
- When phpcbf exits `0` or `1`, checks exactly those files with phpcs, with the same `phpcs.xml` lookup and arguments as `lint`. When phpcs exits non-zero, as warnings make it do under Tester's `phpcs.xml`, it shows phpcs's report and an error line, then exits with `1`. The files keep Rector's and phpcbf's changes. The check counts every violation in them, also one that was there before the run.
- Exits with Rector's code when Rector fails, and phpcbf does not run. When Rector succeeds but its output cannot be read, it shows that output, does not run phpcbf, and exits with `1`: Rector may already have changed files. Exits with `0` when Rector changed nothing, with `--no-fix`, and when the phpcs check passes; with `1` when phpcbf exits `2` or higher, and the check does not run.

The command does not analyse or test the result, and it does not lint files Rector did not change: run those after it, and a second `--dry-run` that exits `0` shows that Rector proposes nothing more.

#### Customizing the rule set
`themeplate dump` does not copy `rector.php`. To change the rule set, add a `rector.php` to the project root that imports Tester's, so it keeps up with Tester's skip list:

```php
<?php

use Rector\Config\RectorConfig;

return RectorConfig::configure()
	->withSets( array( __DIR__ . '/vendor/themeplate/tester/rector.php' ) )
	->withSkip( array( /* ... */ ) );
```

A skip, rule or set added there adds to Tester's. A `withPaths()` that is not empty replaces Tester's paths, the root PHP files included.
