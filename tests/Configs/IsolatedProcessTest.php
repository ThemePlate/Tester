<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Configs;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class IsolatedProcessTest extends TestCase {

	protected string $folder;


	protected function setUp(): void {

		$this->folder = sys_get_temp_dir() . '/themeplate-isolated-' . bin2hex( random_bytes( 4 ) );

		mkdir( $this->folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir

	}


	protected function tearDown(): void {

		$files = glob( $this->folder . '/*' );

		array_map( unlink( ... ), false === $files ? array() : $files ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		rmdir( $this->folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

	}


	protected function write_fixture( string $name, string $parent_class, string $methods ): string {

		$path = $this->folder . '/' . $name . '.php';

		file_put_contents( $path, "<?php\n\nclass {$name} extends {$parent_class} {\n{$methods}\n}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		return $path;

	}


	/**
	 * @param array<int, string> $options
	 * @param string|false       $preset_handoff The THEMEPLATE_TESTER_WP value to start with, false to remove it.
	 */
	protected function run_phpunit( array $options, string $fixture, $preset_handoff ): Process {

		$tester  = dirname( __DIR__, 2 );
		$process = new Process(
			array( PHP_BINARY, $tester . '/vendor/bin/phpunit', '--configuration', $tester . '/phpunit.xml', '--colors=never', ...$options, $fixture ),
			$tester,
			array( 'THEMEPLATE_TESTER_WP' => $preset_handoff )
		);

		$process->setTimeout( null )->run();

		return $process;

	}


	/** @return array<string, array{string}> */
	public function wordpress_suites(): array {

		return array(
			'default'     => array( 'default' ),
			'integration' => array( 'integration' ),
		);

	}


	/** @dataProvider wordpress_suites */
	public function test_isolated_integration_test_loads_wordpress( string $suite ): void {

		$fixture = $this->write_fixture(
			'IsolatedWordPressProbe',
			'WP_UnitTestCase',
			<<<'PHP'
				/**
				 * @runInSeparateProcess
				 * @preserveGlobalState disabled
				 */
				public function test_isolated(): void {
					$this->assertTrue( function_exists( 'wp_insert_post' ) );
				}
			PHP
		);

		$process = $this->run_phpunit( array( '--testsuite', $suite ), $fixture, false );

		$this->assertSame( 0, $process->getExitCode(), $process->getOutput() );
		$this->assertStringContainsString( 'OK (1 test, 1 assertion)', $process->getOutput() );

	}


	/**
	 * Covers zend.exception_ignore_args in phpunit.xml: the WordPress 7.2 test library keeps a Closure on the
	 * test object, which a failure's trace args make unserializable (Trac 67006). Remove both together.
	 */
	public function test_isolated_comparison_failure_reports_its_diff(): void {

		$fixture = $this->write_fixture(
			'IsolatedFailureProbe',
			'WP_UnitTestCase',
			<<<'PHP'
				/**
				 * @runInSeparateProcess
				 * @preserveGlobalState disabled
				 */
				public function test_isolated(): void {
					$this->assertSame( '', 'x' );
				}
			PHP
		);

		$process = $this->run_phpunit( array( '--testsuite', 'integration' ), $fixture, false );
		$output  = $process->getOutput();

		$this->assertSame( 1, $process->getExitCode(), $output );
		$this->assertStringContainsString( 'Failed asserting that two strings are identical.', $output );
		$this->assertStringContainsString( "-''\n+'x'", $output );

	}


	/** @return array<string, array{array<int, string>}> */
	public function runs_without_wordpress(): array {

		return array(
			'unit suite' => array( array( '--testsuite', 'unit' ) ),
			'no suite'   => array( array() ),
		);

	}


	/**
	 * @dataProvider runs_without_wordpress
	 * @param array<int, string> $options
	 */
	public function test_run_without_wordpress_ignores_a_preset_handoff( array $options ): void {

		$fixture = $this->write_fixture(
			'UnitProbe',
			\PHPUnit\Framework\TestCase::class,
			<<<'PHP'
				public function test_plain(): void {
					$this->assertFalse( function_exists( 'wp_insert_post' ) );
				}

				/**
				 * @runInSeparateProcess
				 * @preserveGlobalState disabled
				 */
				public function test_isolated(): void {
					$this->assertFalse( function_exists( 'wp_insert_post' ) );
				}
			PHP
		);

		$process = $this->run_phpunit( $options, $fixture, '1' );

		$this->assertSame( 0, $process->getExitCode(), $process->getOutput() );
		$this->assertStringContainsString( 'OK (2 tests, 2 assertions)', $process->getOutput() );

	}

}
