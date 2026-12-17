# ThemePlate Tester

Upgrading from 2.x? See [UPGRADE.md](UPGRADE.md).

#### Available commands:
| Name    | Description       |
|---------|-------------------|
| analyse | Analyse the codes |
| dump    | Dump the configs  |
| fix     | Fix the codes     |
| lint    | Lint the codes    |
| setup   | Setup the tests   |
| test    | Run the tests     |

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
- Fix `./vendor/bin/themeplate fix`
- Test `./vendor/bin/themeplate test`

#### Dump the configs for customizations `./vendor/bin/themeplate dump`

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
