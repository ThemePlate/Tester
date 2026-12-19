<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Commands;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Runs a test from a temporary project that links Tester's vendor folder, and removes the project after the test.
 */
trait TemporaryProject {

	protected ?string $project = null;

	protected string $previous_directory = '';


	/**
	 * Creates the project with the given files and makes it the working directory.
	 *
	 * @param array<string, string> $files Contents by path relative to the project.
	 * @return string The project's real path.
	 */
	protected function enter_project( array $files ): string {

		$tester_root = dirname( __DIR__, 2 );
		$project     = sys_get_temp_dir() . '/themeplate-project-' . uniqid();

		mkdir( $project ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		symlink( $tester_root . '/vendor', $project . '/vendor' );

		foreach ( $files as $path => $content ) {
			if ( ! is_dir( dirname( $project . '/' . $path ) ) ) {
				mkdir( dirname( $project . '/' . $path ), 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			}

			file_put_contents( $project . '/' . $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$this->previous_directory = (string) getcwd();
		$this->project            = (string) realpath( $project );

		chdir( $this->project );

		return $this->project;

	}


	/**
	 * Project rulesets that include Tester's, with the path phpcs shows for `src/style.php` under each.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function rulesets_including_testers(): array {

		$include = '<rule ref="' . dirname( __DIR__, 2 ) . '/phpcs.xml" />';
		$ruleset = static fn( string $rules ): string => '<?xml version="1.0"?><ruleset name="Project">' . $rules . '</ruleset>';

		return array(
			'no basepath'                => array( $ruleset( $include ), '{project}/src/style.php' ),
			'basepath . before include'  => array( $ruleset( '<arg name="basepath" value="." />' . $include ), 'src/style.php' ),
			'basepath . after include'   => array( $ruleset( $include . '<arg name="basepath" value="." />' ), 'src/style.php' ),
			'basepath src after include' => array( $ruleset( $include . '<arg name="basepath" value="src" />' ), 'style.php' ),
		);

	}


	/** @after */
	public function leave_project(): void {

		if ( null !== $this->project ) {
			chdir( $this->previous_directory );

			$entries = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $this->project, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::CHILD_FIRST
			);

			/** @var SplFileInfo $entry */
			foreach ( $entries as $entry ) {
				if ( $entry->isDir() && ! $entry->isLink() ) {
					rmdir( $entry->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
				} else {
					unlink( $entry->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				}
			}

			rmdir( $this->project ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

			$this->project = null;
		}

	}

}
