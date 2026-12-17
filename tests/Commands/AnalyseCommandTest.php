<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Commands;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use ThemePlate\Tester\AnalyseCommand;
use PHPUnit\Framework\TestCase;

class AnalyseCommandTest extends TestCase {
	public function testExecute(): void {
		$command = new AnalyseCommand();
		$tester  = new CommandTester( $command );

		( new Application() )->add( $command );
		ob_start();
		$tester->execute( array() );
		$this->assertIsString( ob_get_clean() );
		$tester->assertCommandIsSuccessful();
	}


	public function test_passes_tool_option_on_default_path(): void {

		$command   = new class() extends AnalyseCommand {
			use CapturesProcessArguments;
		};
		$arguments = $command->run_in_application( array( 'analyse', '--error-format=raw' ) );

		$this->assertSame( array( '.', '--error-format=raw' ), array_slice( $arguments, 4 ) );

	}


	public function test_passes_tool_option_after_path(): void {

		$command   = new class() extends AnalyseCommand {
			use CapturesProcessArguments;
		};
		$arguments = $command->run_in_application( array( 'analyse', 'src', '--error-format=raw' ) );

		$this->assertSame( array( 'src', '--error-format=raw' ), array_slice( $arguments, 4 ) );

	}


	public function test_keeps_path_then_double_dash_form(): void {

		$command   = new class() extends AnalyseCommand {
			use CapturesProcessArguments;
		};
		$arguments = $command->run_in_application( array( 'analyse', 'src', '--', '--error-format=raw' ) );

		$this->assertSame( array( 'src', '--error-format=raw' ), array_slice( $arguments, 4 ) );

	}


	public function test_routes_without_application(): void {

		$command = new class() extends AnalyseCommand {
			use CapturesProcessArguments;
		};

		$this->assertSame( array( 'src', '--level=5' ), array_slice( $command->run_directly( array( 'analyse', 'src', '--', '--level=5' ) ), 4 ) );
		$this->assertSame( array( '.', '--level=5' ), array_slice( $command->run_directly( array( 'analyse', '--level=5' ) ), 4 ) );

	}


	public function test_routes_direct_run_of_command_in_application(): void {

		$command = new class() extends AnalyseCommand {
			use CapturesProcessArguments;
		};

		( new Application() )->add( $command );

		$this->assertSame( array( '.', '--level=5' ), array_slice( $command->run_directly( array( 'analyse', '--level=5' ) ), 4 ) );

	}
}
