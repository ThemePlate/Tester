<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Commands;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use ThemePlate\Tester\SetupCommand;
use PHPUnit\Framework\TestCase;

class SetupCommandTest extends TestCase {
	public function testExecute(): void {
		$command = new SetupCommand();
		$tester  = new CommandTester( $command );

		( new Application() )->add( $command );
		ob_start();
		$tester->execute( array( '--db-creation' => 'false' ) );
		$this->assertIsString( ob_get_clean() );
		$tester->assertCommandIsSuccessful();
	}


	public function test_uses_defaults_when_database_options_have_no_value(): void {

		$command = new class() extends SetupCommand {
			/** @return array<int, string> */
			public function get_process_arguments( InputInterface $input ): array {

				return $this->create_process_arguments( $input );

			}
		};
		$input   = new ArrayInput( array( '--db-name' => null ), $command->getDefinition() );

		$this->assertSame(
			array( 'local', 'root', 'root', 'localhost', 'latest', 'true' ),
			array_slice( $command->get_process_arguments( $input ), 2 )
		);

	}
}
