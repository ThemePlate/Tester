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
	use TemporaryProject;

	protected const CHECK_FAILED = "The changed files did not pass phpcs; see its report above. They keep Rector's and phpcbf's changes.";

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


	/** @return array<string, array{int, ?int, int}> */
	public function phpcbf_statuses(): array {

		return array(
			'nothing to fix, phpcs passes' => array( 0, 0, 0 ),
			'all fixed, phpcs passes'      => array( 1, 0, 0 ),
			'nothing to fix, phpcs fails'  => array( 0, 1, 1 ),
			'all fixed, phpcs fails'       => array( 1, 2, 1 ),
			'some unfixable'               => array( 2, null, 1 ),
			'phpcbf failed'                => array( 3, null, 1 ),
		);

	}


	/** @dataProvider phpcbf_statuses */
	public function test_real_run_fixes_exactly_the_changed_files( int $phpcbf_status, ?int $phpcs_status, int $expected ): void {

		$json    = '{"totals":{"changed_files":2,"errors":0},"changed_files":["src/A.php","tests/B Test.php"]}';
		$results = array( array( 0, $json ), array( $phpcbf_status, '' ) );

		if ( null !== $phpcs_status ) {
			$results[] = array( $phpcs_status, '' );
		}

		[ $status, $display, $calls ] = $this->execute_with_results( array(), $results );

		$this->assertSame( $expected, $status );
		$this->assertSame(
			array( array( './vendor/bin/phpcbf', '--standard=' . getcwd() . '/phpcs.xml', 'src/A.php', 'tests/B Test.php' ), false ),
			$calls[1]
		);
		$this->assertStringContainsString( 'src/A.php', $display );
		$this->assertStringContainsString( 'tests/B Test.php', $display );

		if ( null === $phpcs_status ) {
			$this->assertCount( 2, $calls );

			return;
		}

		$this->assertCount( 3, $calls );
		$this->assertSame(
			array( array( './vendor/bin/phpcs', '--standard=' . getcwd() . '/phpcs.xml', 'src/A.php', 'tests/B Test.php' ), false ),
			$calls[2]
		);

		if ( 0 === $phpcs_status ) {
			$this->assertStringNotContainsString( self::CHECK_FAILED, $display );
		} else {
			$this->assertStringContainsString( self::CHECK_FAILED, $display );
		}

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


	/** @return array<string, array{?string}> */
	public function project_rulesets(): array {

		return array(
			'own phpcs.xml'                 => array( (string) file_get_contents( dirname( __DIR__, 2 ) . '/phpcs.xml' ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			'no phpcs.xml'                  => array( null ),
			'phpcs.xml including Tester\'s' => array( $this->rulesets_including_testers()['no basepath'][0] ),
		);

	}


	/** @dataProvider project_rulesets */
	public function test_refactors_a_project_to_a_fixed_point( ?string $ruleset ): void {

		$changed   = "<?php\n\nclass Holder {\n\n\tprotected string \$name;\n\n\n\tpublic function __construct( string \$name ) {\n\n\t\t\$this->name = \$name;\n\n\t}\n}\n";
		$untouched = "<?php\n\n\$untouched=array( 1 );\n";
		$project   = $this->enter_project(
			array(
				'composer.json'     => '{"require":{"php":"^8.2"}}',
				'src/changed.php'   => $changed,
				'src/untouched.php' => $untouched,
			) + ( null === $ruleset ? array() : array( 'phpcs.xml' => $ruleset ) )
		);

		$statuses = array();

		foreach ( array( array( '--dry-run' => true ), array(), array( '--dry-run' => true ), array() ) as $index => $input ) {
			$statuses[] = ( new CommandTester( new RefactorCommand() ) )->execute( $input + array( 'extra' => array( '--clear-cache' ) ) );

			if ( 0 === $index ) {
				$this->assertStringEqualsFile( $project . '/src/changed.php', $changed );
			}
		}

		$lint = new Process( array( './vendor/bin/phpcs', '--standard=' . dirname( __DIR__, 2 ) . '/phpcs.xml', 'src/changed.php' ) );

		$this->assertSame( array( 2, 0, 0, 0 ), $statuses );
		$this->assertStringNotEqualsFile( $project . '/src/changed.php', $changed );
		$this->assertSame( 0, $lint->run(), $lint->getOutput() );
		$this->assertStringEqualsFile( $project . '/src/untouched.php', $untouched );

	}


	/** @return array<string, array{bool, bool}> */
	public function phpcs_checks(): array {

		return array(
			'own phpcs.xml, warning left' => array( true, true ),
			'no phpcs.xml, warning left'  => array( false, true ),
			'own phpcs.xml, clean'        => array( true, false ),
			'no phpcs.xml, clean'         => array( false, false ),
		);

	}


	/** @dataProvider phpcs_checks */
	public function test_checks_the_changed_files_with_phpcs( bool $has_ruleset, bool $has_violation ): void {

		$removal   = $has_violation ? "\n\n\tpublic function remove( string \$path ): void {\n\n\t\tunlink( \$path );\n\n\t}\n" : '';
		$changed   = "<?php\n\nclass Holder {\n\n\tprotected string \$name;\n\n\n\tpublic function __construct( string \$name ) {\n\n\t\t\$this->name = \$name;\n\n\t}\n" . $removal . "}\n";
		$untouched = "<?php\n\n\$untouched=array( 1 );\n";
		$project   = $this->enter_project(
			array(
				'composer.json'     => '{"require":{"php":"^8.2"}}',
				'src/changed.php'   => $changed,
				'src/untouched.php' => $untouched,
			)
		);

		if ( $has_ruleset ) {
			copy( dirname( __DIR__, 2 ) . '/phpcs.xml', $project . '/phpcs.xml' );
		}

		$tester  = new CommandTester( new RefactorCommand() );
		$status  = $tester->execute( array( 'extra' => array( '--clear-cache' ) ) );
		$display = (string) preg_replace( '/\e\[[0-9;]*m/', '', $tester->getDisplay() );
		$again   = ( new CommandTester( new RefactorCommand() ) )->execute( array( '--dry-run' => true ) );
		$lint    = new Process( array( './vendor/bin/phpcs', '--standard=' . dirname( __DIR__, 2 ) . '/phpcs.xml', 'src/changed.php' ) );

		$this->assertSame( 0, $again );
		$this->assertStringContainsString( 'WERE FIXED IN 1 FILE', $display );
		$this->assertStringNotEqualsFile( $project . '/src/changed.php', $changed );
		$this->assertStringEqualsFile( $project . '/src/untouched.php', $untouched );
		$this->assertStringNotContainsString( 'untouched.php', (string) strstr( $display, 'Rector changed' ) );

		if ( ! $has_violation ) {
			$this->assertSame( 0, $status, $display );
			$this->assertStringNotContainsString( self::CHECK_FAILED, $display );
			$this->assertSame( 0, $lint->run(), $lint->getOutput() );

			return;
		}

		$this->assertSame( 1, $status, $display );
		$this->assertStringContainsString( 'FOUND 0 ERRORS AND 1 WARNING AFFECTING 1 LINE', $display );
		$this->assertStringContainsString( '(WordPress.WP.AlternativeFunctions.unlink_unlink)', $display );
		$this->assertStringEndsWith( self::CHECK_FAILED . "\n", $display );
		$this->assertLessThan( strpos( $display, self::CHECK_FAILED ), strpos( $display, 'unlink_unlink' ) );
		$this->assertStringContainsString( "\t\tunlink( \$path );\n", (string) file_get_contents( $project . '/src/changed.php' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		// phpcs exits 1, not 2, when nothing it finds is fixable: phpcbf's fixes stayed in the file.
		$this->assertSame( 1, $lint->run(), $lint->getOutput() );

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

		$this->enter_project( array() );

		$command = $this->command_with_results( array( array( 0, '{"totals":{"changed_files":1,"errors":0},"changed_files":["src/A.php"]}' ) ) );

		( new CommandTester( $command ) )->execute( array() );

		$this->assertSame( $tester_root . '/rector.php', $command->calls[0][0][3] );
		$this->assertSame( array( './vendor/bin/phpcbf', '--standard=' . $tester_root . '/phpcs.xml', 'src/A.php', '--basepath=.' ), $command->calls[1][0] );
		$this->assertSame( array( './vendor/bin/phpcs', '--standard=' . $tester_root . '/phpcs.xml', 'src/A.php', '--basepath=.' ), $command->calls[2][0] );

	}


	public function test_dry_run_shows_rector_diff_on_a_path(): void {

		$this->assertSame(
			array( './vendor/bin/rector', 'process', '--config', getcwd() . '/rector.php', '--dry-run', 'src', '--clear-cache' ),
			$this->rector_arguments( array( 'src', '--dry-run', '--', '--clear-cache' ) )
		);

	}
}
