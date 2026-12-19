<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Commands;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use ThemePlate\Tester\DumpCommand;
use ThemePlate\Tester\FixCommand;
use ThemePlate\Tester\LintCommand;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class DumpCommandTest extends TestCase {
	use TemporaryProject;

	protected string $path = './tester';


	protected function tearDown(): void {

		if ( ! is_dir( $this->path ) ) {
			return;
		}

		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator(
				$this->path,
				RecursiveDirectoryIterator::SKIP_DOTS
			),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $files as $fileinfo ) {
			$command = ( $fileinfo->isDir() ? 'rmdir' : 'unlink' );

			$command( $fileinfo->getRealPath() );
		}

		rmdir( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

	}


	public function testExecute(): void {
		$command = new DumpCommand();
		$tester  = new CommandTester( $command );

		( new Application() )->add( $command );

		$path = $this->path;

		for ( $i = 1; $i <= 2; $i++ ) {
			ob_start();
			$tester->execute( compact( 'path' ) );
			$this->assertIsString( ob_get_clean() );
			$tester->assertCommandIsSuccessful();
		}

	}


	public function test_creates_nested_destination(): void {

		$command = new DumpCommand();
		$tester  = new CommandTester( $command );
		$path    = $this->path . '/nested/path';

		( new Application() )->add( $command );
		$tester->execute( compact( 'path' ) );

		$tester->assertCommandIsSuccessful();
		$this->assertFileExists( $path . '/phpcs.xml' );

	}


	public function test_dumps_phpcs_xml_with_a_basepath_and_the_rest_as_shipped(): void {

		$command = new DumpCommand();
		$tester  = new CommandTester( $command );
		$path    = $this->path;
		$root    = dirname( __DIR__, 2 );
		$block   = "\t<!-- Strip the file paths down to the relevant bit. -->\n\t<arg name=\"basepath\" value=\".\" />\n";

		( new Application() )->add( $command );
		$tester->execute( compact( 'path' ) );

		$tester->assertCommandIsSuccessful();

		$dumped  = (string) file_get_contents( $path . '/phpcs.xml' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$shipped = (string) file_get_contents( $root . '/phpcs.xml' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertStringNotContainsString( 'basepath', $shipped );
		$this->assertSame( 1, substr_count( $dumped, 'basepath' ) );
		$this->assertStringContainsString( "</description>\n\n" . $block, $dumped );
		$this->assertSame( $shipped, str_replace( $block, '', $dumped ) );

		foreach ( array( 'phpstan.neon', 'phpunit.xml', 'tests/bootstrap.php' ) as $file ) {
			$this->assertFileEquals( $root . '/' . $file, $path . '/' . $file );
		}

	}


	public function test_dumped_phpcs_xml_shows_and_fixes_project_paths(): void {

		$this->enter_project( array( 'src/style.php' => "<?php\n\$x=1;\n" ) );

		$command = new DumpCommand();

		( new Application() )->add( $command );
		( new CommandTester( $command ) )->execute( array() );

		$lint = new CommandTester( new LintCommand() );

		$lint->execute(
			array(
				'path'  => 'src/style.php',
				'extra' => array( '--report=json', '-q' ),
			)
		);

		$report = json_decode( trim( $lint->getDisplay() ), true );

		$this->assertIsArray( $report, $lint->getDisplay() );
		$this->assertIsArray( $report['files'] ?? null, $lint->getDisplay() );
		$this->assertSame( array( 'src/style.php' ), array_keys( $report['files'] ) );

		$fix = new CommandTester( new FixCommand() );

		$this->assertSame( 0, $fix->execute( array( 'path' => 'src/style.php' ) ), $fix->getDisplay() );
		$this->assertStringEqualsFile( 'src/style.php', "<?php\n\$x = 1;\n" );

	}
}
