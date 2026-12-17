<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Configs;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;

class PhpcsRulesetTest extends TestCase {

	protected string $root;


	protected function setUp(): void {

		$this->root = sys_get_temp_dir() . '/themeplate-tester-' . bin2hex( random_bytes( 4 ) ) . '/cache';

		foreach ( array( 'cache', '.cache' ) as $folder ) {
			mkdir( $this->root . '/' . $folder, 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			file_put_contents( $this->root . '/' . $folder . '/Bad.php', "<?php\n\$a=1;\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

	}


	protected function tearDown(): void {

		$base  = dirname( $this->root );
		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $base, RecursiveDirectoryIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $files as $fileinfo ) {
			$command = ( $fileinfo->isDir() ? 'rmdir' : 'unlink' );

			$command( $fileinfo->getRealPath() );
		}

		rmdir( $base ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

	}


	public function test_lints_folders_named_cache_and_skips_dot_cache(): void {

		$tester  = dirname( __DIR__, 2 );
		$process = new Process(
			array( PHP_BINARY, $tester . '/vendor/bin/phpcs', '--standard=' . $tester . '/phpcs.xml', '--report=json', '-q', '.' ),
			$this->root
		);

		$process->run();

		/** @var array{files: array<string, mixed>} $report */
		$report = json_decode( $process->getOutput(), true );
		$files  = array_map(
			static function ( string $path ): string {
				return basename( dirname( $path ) ) . '/' . basename( $path );
			},
			array_keys( $report['files'] )
		);

		$this->assertContains( 'cache/Bad.php', $files );
		$this->assertNotContains( '.cache/Bad.php', $files );

	}

}
