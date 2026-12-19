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
	use TemporaryProject;

	/**
	 * @param list<string> $extra
	 * @return list<string> The file keys of phpcs's JSON report.
	 */
	protected function reported_files( array $extra ): array {

		$tester = new CommandTester( new LintCommand() );

		$tester->execute(
			array(
				'path'  => 'src/style.php',
				'extra' => array( '--report=json', '-q', ...$extra ),
			)
		);

		$report = json_decode( trim( $tester->getDisplay() ), true );

		$this->assertIsArray( $report, $tester->getDisplay() );
		$this->assertIsArray( $report['files'] ?? null, $tester->getDisplay() );

		return array_keys( $report['files'] );

	}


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


	public function test_adds_no_basepath_with_a_project_ruleset(): void {

		$command = new class() extends LintCommand {
			use CapturesProcessArguments;
		};

		$this->assertSame(
			array( './vendor/bin/phpcs', '--standard=' . getcwd() . '/phpcs.xml', 'src', '--report=json' ),
			$command->run_in_application( array( 'lint', 'src', '--', '--report=json' ) )
		);

	}


	public function test_adds_basepath_after_forwarded_options_without_a_ruleset(): void {

		$this->enter_project( array() );

		$command = new class() extends LintCommand {
			use CapturesProcessArguments;
		};

		$this->assertSame(
			array( './vendor/bin/phpcs', '--standard=' . dirname( __DIR__, 2 ) . '/phpcs.xml', 'src', '--basepath=', '--basepath=.' ),
			$command->run_in_application( array( 'lint', 'src', '--', '--basepath=' ) )
		);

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
	public function test_reports_project_paths_without_a_ruleset( array $extra, string $shown ): void {

		$project = $this->enter_project( array( 'src/style.php' => "<?php\n\$x=1;\n" ) );

		$this->assertSame( array( str_replace( '{project}', $project, $shown ) ), $this->reported_files( $extra ) );

	}


	/** @dataProvider rulesets_including_testers */
	public function test_reports_paths_set_by_a_project_ruleset_including_testers( string $ruleset, string $shown ): void {

		$project = $this->enter_project(
			array(
				'phpcs.xml'     => $ruleset,
				'src/style.php' => "<?php\n\$x=1;\n",
			)
		);

		$this->assertSame( array( str_replace( '{project}', $project, $shown ) ), $this->reported_files( array() ) );

	}
}
