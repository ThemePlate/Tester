<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Commands;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use ThemePlate\Tester\DumpCommand;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class DumpCommandTest extends TestCase {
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
}
