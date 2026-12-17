<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Commands;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;
use ThemePlate\Tester\TestCommand;
use PHPUnit\Framework\TestCase;

class TestCommandTest extends TestCase {
	public function testExecute(): void {
		$command = new TestCommand();
		$tester  = new CommandTester( $command );

		( new Application() )->add( $command );

		$types = array(
			'default',
			'unit',
			'integration',
		);

		if ( defined( 'WP_TESTS_TABLE_PREFIX' ) ) {
			unset( $types[0] );
		}

		foreach ( $types as $type ) {
			ob_start();
			$tester->execute( array( '--type' => $type ) );
			$this->assertIsString( ob_get_clean() );
			$tester->assertCommandIsSuccessful();
		}
	}


	public function test_rejects_unknown_type(): void {

		$command = new TestCommand();
		$tester  = new CommandTester( $command );

		( new Application() )->add( $command );
		$tester->execute( array( '--type' => 'integrations' ) );

		$this->assertNotSame( 0, $tester->getStatusCode() );
		$this->assertStringContainsString( 'Invalid test type', $tester->getDisplay() );

	}


	public function test_keeps_type_given_after_tool_option(): void {

		$command   = new class() extends TestCommand {
			use CapturesProcessArguments;
		};
		$arguments = $command->run_in_application( array( 'test', '--filter=X', '--type', 'unit' ) );

		$this->assertSame( array( '--testsuite', 'unit', './tests/Unit' ), array_slice( $arguments, 1, 3 ) );
		$this->assertSame( array( '--filter=X' ), array_slice( $arguments, 6 ) );

	}


	public function test_passes_option_after_double_dash_with_type(): void {

		$command   = new class() extends TestCommand {
			use CapturesProcessArguments;
		};
		$arguments = $command->run_in_application( array( 'test', '--type', 'unit', '--', '--filter=X' ) );

		$this->assertSame( array( '--testsuite', 'unit', './tests/Unit' ), array_slice( $arguments, 1, 3 ) );
		$this->assertSame( array( '--filter=X' ), array_slice( $arguments, 6 ) );

	}


	public function test_passes_bare_token_after_double_dash_that_follows_tool_option(): void {

		$command   = new class() extends TestCommand {
			use CapturesProcessArguments;
		};
		$arguments = $command->run_in_application( array( 'test', '--filter=X', '--', 'suite' ) );

		$this->assertSame( array( '--testsuite', 'default', './tests' ), array_slice( $arguments, 1, 3 ) );
		$this->assertSame( array( '--filter=X', 'suite' ), array_slice( $arguments, 6 ) );

	}


	public function test_keeps_console_option_with_the_console(): void {

		$command   = new class() extends TestCommand {
			use CapturesProcessArguments;
		};
		$arguments = $command->run_in_application( array( 'test', '-v', '--filter=X' ) );

		$this->assertSame( array( '--filter=X' ), array_slice( $arguments, 6 ) );

	}


	public function test_type_still_requires_a_value(): void {

		$command = new class() extends TestCommand {
			use CapturesProcessArguments;
		};

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'The "--type" option requires a value.' );

		$command->run_in_application( array( 'test', '--type', '--filter=X' ) );

	}


	public function test_type_still_requires_a_value_before_command_name(): void {

		$command = new class() extends TestCommand {
			use CapturesProcessArguments;
		};

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'The "--type" option requires a value.' );

		$command->run_in_application( array( '--type', '--filter=X', 'test' ) );

	}
}
