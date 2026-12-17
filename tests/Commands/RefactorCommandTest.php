<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Commands;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Process\Process;
use ThemePlate\Tester\RefactorCommand;
use PHPUnit\Framework\TestCase;

class RefactorCommandTest extends TestCase {
	/**
	 * @param list<string> $tokens
	 * @return array<int, string>
	 */
	protected function rector_arguments( array $tokens ): array {

		$command = new class() extends RefactorCommand {
			use CapturesProcessArguments;
		};

		return $command->run_in_application( array_merge( array( 'refactor' ), $tokens ) );

	}


	/** @param list<array{int, string}> $results Exit code and captured output of each process. */
	protected function command_with_results( array $results ): RecordedRefactorCommand {

		$command = new RecordedRefactorCommand( $results );

		( new Application() )->add( $command );

		return $command;

	}


	/**
	 * @param array<string, mixed> $input
	 * @param list<array{int, string}> $results
	 * @return array{int, string, list<array{array<int, string>, bool}>} Exit code, display and process calls.
	 */
	protected function execute_with_results( array $input, array $results ): array {

		$command = $this->command_with_results( $results );
		$tester  = new CommandTester( $command );
		$status  = $tester->execute( $input );

		return array( $status, $tester->getDisplay(), $command->calls );

	}


	public function test_real_run_without_changes_succeeds_and_skips_phpcbf(): void {

		$json = '{"totals":{"changed_files":0,"errors":0}}';

		[ $status, , $calls ] = $this->execute_with_results( array(), array( array( 0, $json ) ) );

		$this->assertSame( 0, $status );
		$this->assertCount( 1, $calls );
		$this->assertTrue( $calls[0][1] );

	}


	/** @return array<string, array{int, int}> */
	public function phpcbf_statuses(): array {

		return array(
			'nothing to fix' => array( 0, 0 ),
			'all fixed'      => array( 1, 0 ),
			'some unfixable' => array( 2, 1 ),
			'phpcbf failed'  => array( 3, 1 ),
		);

	}


	/** @dataProvider phpcbf_statuses */
	public function test_real_run_fixes_exactly_the_changed_files( int $phpcbf_status, int $expected ): void {

		$json = '{"totals":{"changed_files":2,"errors":0},"changed_files":["src/A.php","tests/B Test.php"]}';

		[ $status, $display, $calls ] = $this->execute_with_results( array(), array( array( 0, $json ), array( $phpcbf_status, '' ) ) );

		$this->assertSame( $expected, $status );
		$this->assertSame(
			array( array( './vendor/bin/phpcbf', '--standard=' . getcwd() . '/phpcs.xml', 'src/A.php', 'tests/B Test.php' ), false ),
			$calls[1]
		);
		$this->assertStringContainsString( 'src/A.php', $display );
		$this->assertStringContainsString( 'tests/B Test.php', $display );

	}


	public function test_no_fix_skips_phpcbf(): void {

		$json = '{"totals":{"changed_files":1,"errors":0},"changed_files":["src/A.php"]}';

		[ $status, , $calls ] = $this->execute_with_results( array( '--no-fix' => true ), array( array( 0, $json ) ) );

		$this->assertSame( 0, $status );
		$this->assertCount( 1, $calls );

	}


	public function test_dry_run_returns_rector_status_and_skips_phpcbf(): void {

		[ $status, , $calls ] = $this->execute_with_results( array( '--dry-run' => true ), array( array( 2, '' ) ) );

		$this->assertSame( 2, $status );
		$this->assertCount( 1, $calls );
		$this->assertFalse( $calls[0][1] );

	}


	public function test_rector_failure_returns_its_status_with_its_errors(): void {

		$json = '{"totals":{"changed_files":1,"errors":1},"changed_files":["src/A.php"],"errors":[{"message":"Syntax error <here>","file":"src/B.php","line":3}]}';

		[ $status, $display, $calls ] = $this->execute_with_results( array(), array( array( 1, $json ) ) );

		$this->assertSame( 1, $status );
		$this->assertCount( 1, $calls );
		$this->assertStringContainsString( 'src/A.php', $display );
		$this->assertStringContainsString( 'src/B.php:3: Syntax error <here>', $display );

	}


	/** @return array<string, array{string}> */
	public function unreadable_reports(): array {

		return array(
			'not JSON'                      => array( 'PHP Warning: <oops>' ),
			'no totals'                     => array( '{"changed_files":["src/A.php"]}' ),
			'changes counted but not given' => array( '{"totals":{"changed_files":1,"errors":0}}' ),
			'list is a string'              => array( '{"totals":{"changed_files":1,"errors":0},"changed_files":"src/A.php"}' ),
			'list holds a non-string'       => array( '{"totals":{"changed_files":1,"errors":0},"changed_files":[1]}' ),
			'list is a map'                 => array( '{"totals":{"changed_files":1,"errors":0},"changed_files":{"a":"src/A.php"}}' ),
		);

	}


	/** @dataProvider unreadable_reports */
	public function test_unreadable_report_after_success_fails_and_skips_phpcbf( string $json ): void {

		[ $status, $display, $calls ] = $this->execute_with_results( array(), array( array( 0, $json ) ) );

		$this->assertSame( 1, $status );
		$this->assertCount( 1, $calls );
		$this->assertStringContainsString( $json, $display );
		$this->assertStringContainsString( 'Rector may already have changed files', $display );

	}


	/** @return array<string, array{list<string>, string}> */
	public function owned_flags(): array {

		return array(
			'dry run'                  => array( array( '--', '--dry-run' ), '--dry-run' ),
			'dry run with a value'     => array( array( '--', '--dry-run=1' ), '--dry-run=1' ),
			'dry run short'            => array( array( '--', '-n' ), '-n' ),
			'output format'            => array( array( '--', '--output-format', 'console' ), '--output-format' ),
			'output format with value' => array( array( 'src', '--', '--output-format=console' ), '--output-format=console' ),
			'config'                   => array( array( 'src', '--', '--clear-cache', '--config', 'other.php' ), '--config' ),
			'config with a value'      => array( array( '--', '--config=other.php' ), '--config=other.php' ),
			'config short'             => array( array( '--', '-c', 'other.php' ), '-c' ),
			'config short with value'  => array( array( '--', '-c=other.php' ), '-c=other.php' ),
		);

	}


	/**
	 * @dataProvider owned_flags
	 * @param list<string> $tokens
	 */
	public function test_rejects_forwarded_copy_of_a_wrapper_flag( array $tokens, string $flag ): void {

		$command = $this->command_with_results( array() );
		$output  = new BufferedOutput();
		$status  = $command->run( new ArgvInput( array_merge( array( 'themeplate', 'refactor' ), $tokens ) ), $output );

		$this->assertSame( 1, $status );
		$this->assertSame( array(), $command->calls );
		$this->assertStringContainsString( '"' . $flag . '"', $output->fetch() );

	}


	public function test_refactors_a_project_to_a_fixed_point(): void {

		$tester_root = dirname( __DIR__, 2 );
		$project     = sys_get_temp_dir() . '/themeplate-refactor-' . uniqid();
		$changed     = "<?php\n\nclass Holder {\n\n\tprotected string \$name;\n\n\n\tpublic function __construct( string \$name ) {\n\n\t\t\$this->name = \$name;\n\n\t}\n}\n";
		$untouched   = "<?php\n\n\$untouched=array( 1 );\n";

		mkdir( $project . '/src', 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		symlink( $tester_root . '/vendor', $project . '/vendor' );
		copy( $tester_root . '/phpcs.xml', $project . '/phpcs.xml' );
		file_put_contents( $project . '/composer.json', '{"require":{"php":"^8.2"}}' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $project . '/src/changed.php', $changed ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $project . '/src/untouched.php', $untouched ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		chdir( $project );

		try {
			$statuses = array();

			foreach ( array( array( '--dry-run' => true ), array(), array( '--dry-run' => true ), array() ) as $index => $input ) {
				$statuses[] = ( new CommandTester( new RefactorCommand() ) )->execute( $input + array( 'extra' => array( '--clear-cache' ) ) );

				if ( 0 === $index ) {
					$this->assertStringEqualsFile( $project . '/src/changed.php', $changed );
				}
			}

			$lint = new Process( array( './vendor/bin/phpcs', '--standard=' . $project . '/phpcs.xml', 'src/changed.php' ) );

			$this->assertSame( array( 2, 0, 0, 0 ), $statuses );
			$this->assertStringNotEqualsFile( $project . '/src/changed.php', $changed );
			$this->assertSame( 0, $lint->run(), $lint->getOutput() );
			$this->assertStringEqualsFile( $project . '/src/untouched.php', $untouched );
		} finally {
			chdir( $tester_root );
			unlink( $project . '/vendor' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			array_map( unlink( ... ), array( $project . '/composer.json', $project . '/phpcs.xml', $project . '/src/changed.php', $project . '/src/untouched.php' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			rmdir( $project . '/src' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			rmdir( $project ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}

	}


	public function test_forwards_rector_options_without_a_path(): void {

		$this->assertSame(
			array( './vendor/bin/rector', 'process', '--config', getcwd() . '/rector.php', '--output-format=json', '--clear-cache' ),
			$this->rector_arguments( array( '--', '--clear-cache' ) )
		);

	}


	public function test_forwards_other_rector_options(): void {

		$this->assertSame(
			array( '-a', 'bootstrap.php', '--no-diffs', '--clear-cache', 'src' ),
			array_slice( $this->rector_arguments( array( '--', '-a', 'bootstrap.php', '--no-diffs', '--clear-cache', 'src' ) ), 5 )
		);

	}


	public function test_uses_tester_configs_when_the_project_has_none(): void {

		$tester_root = dirname( __DIR__, 2 );
		$project     = sys_get_temp_dir() . '/themeplate-refactor-' . uniqid();

		mkdir( $project ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		chdir( $project );

		try {
			$command = $this->command_with_results( array( array( 0, '{"totals":{"changed_files":1,"errors":0},"changed_files":["src/A.php"]}' ) ) );

			( new CommandTester( $command ) )->execute( array() );
		} finally {
			chdir( $tester_root );
			rmdir( $project ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}

		$this->assertSame( $tester_root . '/rector.php', $command->calls[0][0][3] );
		$this->assertSame( '--standard=' . $tester_root . '/phpcs.xml', $command->calls[1][0][1] );

	}


	public function test_dry_run_shows_rector_diff_on_a_path(): void {

		$this->assertSame(
			array( './vendor/bin/rector', 'process', '--config', getcwd() . '/rector.php', '--dry-run', 'src', '--clear-cache' ),
			$this->rector_arguments( array( 'src', '--dry-run', '--', '--clear-cache' ) )
		);

	}
}
