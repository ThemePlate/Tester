<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Commands;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use ThemePlate\Tester\LintCommand;
use PHPUnit\Framework\TestCase;

class LintCommandTest extends TestCase {
	public function testExecute(): void {
		$command = new LintCommand();
		$tester  = new CommandTester( $command );

		( new Application() )->add( $command );
		ob_start();
		$tester->execute( array() );
		$this->assertIsString( ob_get_clean() );
		$tester->assertCommandIsSuccessful();
	}


	public function test_passes_option_after_double_dash_on_default_path(): void {

		$command   = new class() extends LintCommand {
			use CapturesProcessArguments;
		};
		$arguments = $command->run_in_application( array( 'lint', '--', '-n' ) );

		$this->assertSame( array( '.', '-n' ), array_slice( $arguments, 2 ) );

	}


	public function test_passes_short_cluster_with_unknown_shortcut(): void {

		$command   = new class() extends LintCommand {
			use CapturesProcessArguments;
		};
		$arguments = $command->run_in_application( array( 'lint', '-np' ) );

		$this->assertSame( array( '.', '-np' ), array_slice( $arguments, 2 ) );

	}
}
