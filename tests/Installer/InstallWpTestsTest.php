<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Installer;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;

class InstallWpTestsTest extends TestCase {

	protected const VERSION_CHECK = 'https://api.wordpress.org/core/version-check/1.7/';

	protected string $base;


	protected function setUp(): void {

		$this->base = sys_get_temp_dir() . '/themeplate-installer-' . bin2hex( random_bytes( 4 ) );

		foreach ( array( 'work', 'tmp', 'bin', 'fixtures/core/wordpress/wp-content', 'fixtures/develop/wordpress-develop/tests/phpunit/includes', 'fixtures/develop/wordpress-develop/tests/phpunit/data' ) as $folder ) {
			mkdir( $this->base . '/' . $folder, 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		}

		$this->write( 'fixtures/core/wordpress/wp-content/index.php', "<?php\n" );
		$this->write( 'fixtures/develop/wordpress-develop/tests/phpunit/includes/functions.php', "<?php\n" );
		$this->write( 'fixtures/develop/wordpress-develop/tests/phpunit/data/.gitkeep', '' );
		$this->write( 'fixtures/develop/wordpress-develop/wp-tests-config-sample.php', "<?php\ndefine( 'DB_NAME', 'youremptytestdbnamehere' );\n" );

		foreach ( array(
			'core'    => 'wordpress',
			'develop' => 'wordpress-develop',
		) as $archive => $folder ) {
			( new Process( array( 'tar', '-czf', '../' . $archive . '.tar.gz', $folder ), $this->base . '/fixtures/' . $archive ) )->mustRun();
		}

		$this->write(
			'bin/curl',
			<<<'BASH'
			#!/usr/bin/env bash
			url="${!#}"
			echo "$url" >> "$STUB_LOG"
			case "$url" in
				https://api.wordpress.org/core/version-check/1.7/) cat "$STUB_FIXTURES/version-check.json" ;;
				https://wordpress.org/wordpress-*.tar.gz) cat "$STUB_FIXTURES/core.tar.gz" ;;
				https://github.com/WordPress/wordpress-develop/archive/refs/tags/*.tar.gz) cat "$STUB_FIXTURES/develop.tar.gz" ;;
				*) exit 22 ;;
			esac
			BASH
		);
		chmod( $this->base . '/bin/curl', 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod

	}


	protected function tearDown(): void {

		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $this->base, RecursiveDirectoryIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $files as $fileinfo ) {
			$command = ( $fileinfo->isDir() && ! $fileinfo->isLink() ? 'rmdir' : 'unlink' );

			$command( $fileinfo->getPathname() );
		}

		rmdir( $this->base ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

	}


	protected function write( string $path, string $content ): void {

		file_put_contents( $this->base . '/' . $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

	}


	/** @param array<int, array{response: string, version: string}> $offers */
	protected function serve_offers( array $offers ): void {

		$this->write( 'fixtures/version-check.json', (string) json_encode( array( 'offers' => $offers ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode

	}


	protected function install( string $version ): Process {

		$process = new Process(
			array( 'bash', dirname( __DIR__, 2 ) . '/bin/install-wp-tests.sh', 'wptests', 'user', 'pass', 'localhost', $version, 'false' ),
			$this->base . '/work',
			array(
				'PATH'          => $this->base . '/bin:' . getenv( 'PATH' ),
				'TMPDIR'        => $this->base . '/tmp',
				'STUB_LOG'      => $this->base . '/requests.log',
				'STUB_FIXTURES' => $this->base . '/fixtures',
				'WP_TESTS_DIR'  => false,
				'WP_CORE_DIR'   => false,
			)
		);

		$process->run();

		return $process;

	}


	/** @return array<int, string> */
	protected function requests(): array {

		$log   = $this->base . '/requests.log';
		$lines = file_exists( $log ) ? file( $log, FILE_IGNORE_NEW_LINES ) : false;

		return false === $lines ? array() : $lines;

	}


	/** @return array<string, array{0: string, 1: string, 2: string}> */
	public static function latest_releases(): array {

		return array(
			'two-part release'   => array( '7.2', 'https://wordpress.org/wordpress-7.2.tar.gz', 'https://github.com/WordPress/wordpress-develop/archive/refs/tags/7.2.0.tar.gz' ),
			'three-part release' => array( '7.1.5', 'https://wordpress.org/wordpress-7.1.5.tar.gz', 'https://github.com/WordPress/wordpress-develop/archive/refs/tags/7.1.5.tar.gz' ),
		);

	}


	/** @dataProvider latest_releases */
	public function test_latest_installs_the_single_upgrade_offer( string $version, string $core, string $library ): void {

		$this->serve_offers(
			array(
				array(
					'response' => 'upgrade',
					'version'  => $version,
				),
				array(
					'response' => 'autoupdate',
					'version'  => $version,
				),
				array(
					'response' => 'autoupdate',
					'version'  => '6.9.4',
				),
			)
		);

		$process = $this->install( 'latest' );

		$this->assertSame( 0, $process->getExitCode(), $process->getErrorOutput() );
		$this->assertSame( array( self::VERSION_CHECK, $core, $library ), $this->requests() );
		$this->assertFileExists( $this->base . '/work/.cache/wordpress-tests-lib/includes/functions.php' );
		$this->assertFileDoesNotExist( $this->base . '/work/.cache/wordpress/wp-content/db.php' );

	}


	/** @return array<string, array{0: array<int, array{response: string, version: string}>}> */
	public static function unusable_offers(): array {

		return array(
			'no upgrade offer'      => array(
				array(
					array(
						'response' => 'autoupdate',
						'version'  => '7.2',
					),
				),
			),
			'two upgrade offers'    => array(
				array(
					array(
						'response' => 'upgrade',
						'version'  => '7.2',
					),
					array(
						'response' => 'upgrade',
						'version'  => '7.1.5',
					),
				),
			),
			'invalid offer version' => array(
				array(
					array(
						'response' => 'upgrade',
						'version'  => '7.2-RC1',
					),
				),
			),
		);

	}


	/**
	 * @dataProvider unusable_offers
	 *
	 * @param array<int, array{response: string, version: string}> $offers
	 */
	public function test_latest_fails_without_a_usable_upgrade_offer( array $offers ): void {

		$this->serve_offers( $offers );

		$process = $this->install( 'latest' );

		$this->assertNotSame( 0, $process->getExitCode() );
		$this->assertSame( array( self::VERSION_CHECK ), $this->requests() );
		$this->assertDirectoryDoesNotExist( $this->base . '/work/.cache/wordpress' );

	}


	public function test_failed_download_leaves_no_archive_behind(): void {

		$this->serve_offers(
			array(
				array(
					'response' => 'upgrade',
					'version'  => '7.2',
				),
			)
		);
		unlink( $this->base . '/fixtures/core.tar.gz' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink

		// a concurrent setup's transfer of the same archive, still in progress
		$other = $this->base . '/tmp/wordpress-7.2.tar.gz.part';
		file_put_contents( $other, 'other transfer' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$process = $this->install( 'latest' );

		$this->assertNotSame( 0, $process->getExitCode() );
		$this->assertFileDoesNotExist( $this->base . '/tmp/wordpress-7.2.tar.gz' );
		$this->assertSame( array( $other ), glob( $this->base . '/tmp/wordpress-7.2.tar.gz*' ) );
		$this->assertStringEqualsFile( $other, 'other transfer' );

	}


	public function test_explicit_first_release_keeps_its_mapping(): void {

		$process = $this->install( '6.5.0' );

		$this->assertSame( 0, $process->getExitCode(), $process->getErrorOutput() );
		$this->assertSame(
			array( 'https://wordpress.org/wordpress-6.5.tar.gz', 'https://github.com/WordPress/wordpress-develop/archive/refs/tags/6.5.0.tar.gz' ),
			$this->requests()
		);
		$this->assertFileDoesNotExist( $this->base . '/work/.cache/wordpress/wp-content/db.php' );

	}

}
