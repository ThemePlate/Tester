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
	use TemporaryProject;

	public function testExecute(): void {
		$command = new FixCommand();
		$tester  = new CommandTester( $command );

		( new Application() )->add( $command );
		ob_start();
		$tester->execute( array() );
		$this->assertIsString( ob_get_clean() );
		$tester->assertCommandIsSuccessful();
	}


	public function test_adds_no_basepath_with_a_project_ruleset(): void {

		$command = new class() extends FixCommand {
			/** @return array<int, string> */
			public function get_process_arguments( InputInterface $input ): array {

				return $this->create_process_arguments( $input );

			}
		};
		$input   = new ArrayInput( array(), $command->getDefinition() );

		$this->assertSame(
			array( './vendor/bin/phpcbf', '--standard=' . getcwd() . '/phpcs.xml', '.' ),
			$command->get_process_arguments( $input )
		);

	}


	public function test_adds_basepath_after_forwarded_options_without_a_ruleset(): void {

		$this->enter_project( array() );

		$command = new class() extends FixCommand {
			use CapturesProcessArguments;
		};

		$this->assertSame(
			array( './vendor/bin/phpcbf', '--standard=' . dirname( __DIR__, 2 ) . '/phpcs.xml', 'src', '--basepath=', '--basepath=.' ),
			$command->run_in_application( array( 'fix', 'src', '--', '--basepath=' ) )
		);

	}


	public function test_passes_tool_option_on_default_path(): void {

		$command   = new class() extends FixCommand {
			use CapturesProcessArguments;
		};
		$arguments = $command->run_in_application( array( 'fix', '--report=summary' ) );

		$this->assertSame( array( '.', '--report=summary' ), array_slice( $arguments, 2 ) );

	}


	/** @return array<string, array{list<string>, string}> */
	public function basepaths(): array {

		return array(
			'none given'     => array( array(), 'src/style.php' ),
			'empty given'    => array( array( '--basepath=' ), '{project}/src/style.php' ),
			'a folder given' => array( array( '--basepath=src' ), 'style.php' ),
		);

	}


	/**
	 * @dataProvider basepaths
	 * @param list<string> $extra
	 */
	public function test_fixes_a_project_without_a_ruleset( array $extra, string $shown ): void {

		$project = $this->enter_project( array( 'src/style.php' => "<?php\n\$x=1;\n" ) );
		$tester  = new CommandTester( new FixCommand() );
		$status  = $tester->execute(
			array(
				'path'  => 'src/style.php',
				'extra' => $extra,
			)
		);

		$this->assertSame( 0, $status, $tester->getDisplay() );
		$this->assertStringEqualsFile( 'src/style.php', "<?php\n\$x = 1;\n" );
		$this->assertMatchesRegularExpression( '/^' . preg_quote( str_replace( '{project}', $project, $shown ), '/' ) . ' +3 +0\r?$/m', $tester->getDisplay() );

	}


	/** @dataProvider rulesets_including_testers */
	public function test_fixes_a_project_whose_ruleset_includes_testers( string $ruleset, string $shown ): void {

		$project = $this->enter_project(
			array(
				'phpcs.xml'     => $ruleset,
				'src/style.php' => "<?php\n\$x=1;\n",
			)
		);
		$tester  = new CommandTester( new FixCommand() );
		$status  = $tester->execute( array( 'path' => 'src/style.php' ) );

		$this->assertSame( 0, $status, $tester->getDisplay() );
		$this->assertStringEqualsFile( 'src/style.php', "<?php\n\$x = 1;\n" );
		$this->assertMatchesRegularExpression( '/^' . preg_quote( str_replace( '{project}', $project, $shown ), '/' ) . ' +3 +0\r?$/m', $tester->getDisplay() );

	}
}
