<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Commands;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Tester\CommandTester;
use ThemePlate\Tester\FixCommand;
use PHPUnit\Framework\TestCase;

class FixCommandTest extends TestCase {
	public function testExecute(): void {
		$command = new FixCommand();
		$tester  = new CommandTester( $command );

		( new Application() )->add( $command );
		ob_start();
		$tester->execute( array() );
		$this->assertIsString( ob_get_clean() );
		$tester->assertCommandIsSuccessful();
	}


	public function test_uses_ruleset_basepath(): void {

		$command = new class() extends FixCommand {
			/** @return array<int, string> */
			public function get_process_arguments( InputInterface $input ): array {

				return $this->create_process_arguments( $input );

			}
		};
		$input   = new ArrayInput( array(), $command->getDefinition() );

		$this->assertNotContains( '--basepath=', $command->get_process_arguments( $input ) );

	}


	public function test_passes_tool_option_on_default_path(): void {

		$command   = new class() extends FixCommand {
			use CapturesProcessArguments;
		};
		$arguments = $command->run_in_application( array( 'fix', '--report=summary' ) );

		$this->assertSame( array( '.', '--report=summary' ), array_slice( $arguments, 2 ) );

	}
}
