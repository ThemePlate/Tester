<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

class DumpCommand extends Command {

	// phpcs:disable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase
	/** @var string */
	protected static $defaultName = 'dump';

	/** @var string */
	protected static $defaultDescription = 'Dump the configs';
	// phpcs:enable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase


	protected function configure(): void {

		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->setName( self::$defaultName );
		$this->setDescription( self::$defaultDescription );
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->addArgument( 'path', InputArgument::OPTIONAL, 'Specify the dump path', '.' );

	}


	protected function execute( InputInterface $input, OutputInterface $output ): int {

		$files = array(
			'phpcs.xml',
			'phpstan.neon',
			'phpunit.xml',
			'tests/bootstrap.php',
		);

		/** @var QuestionHelper $helper */
		$helper = $this->getHelper( 'question' );
		$source = dirname( __DIR__ ) . DIRECTORY_SEPARATOR;

		$destination = rtrim( $input->getArgument( 'path' ), '/\\' ) . DIRECTORY_SEPARATOR;

		if ( ! is_dir( $destination ) && ! mkdir( $destination, 0777, true ) && ! is_dir( $destination ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			$output->writeln( '<error>Could not create dump directory.</error>' );

			return Command::FAILURE;
		}

		if ( ! is_dir( $destination . 'tests' ) && ! mkdir( $destination . 'tests', 0777, true ) && ! is_dir( $destination . 'tests' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			$output->writeln( '<error>Could not create dump tests directory.</error>' );

			return Command::FAILURE;
		}

		$status = Command::SUCCESS;

		foreach ( $files as $file ) {
			if ( file_exists( $destination . $file ) ) {
				$question = new ConfirmationQuestion( 'Overwrite "' . $file . '"? ', false );

				if ( ! $helper->ask( $input, $output, $question ) ) {
					$output->writeln( 'Skipped "' . $file . '"' );
					continue;
				}
			}

			if ( $this->dump_file( $file, $source, $destination ) ) {
				$output->writeln( 'Copied "' . $file . '"' );
			} else {
				$output->writeln( '<error>Could not copy "' . $file . '".</error>' );
				$status = Command::FAILURE;
			}
		}

		return $status;

	}


	/**
	 * Copies a config. The copy of `phpcs.xml` gets the basepath arg that Tester's own ruleset leaves out: an included ruleset's basepath points at Tester's folder and overrides the project's.
	 */
	protected function dump_file( string $file, string $source, string $destination ): bool {

		if ( 'phpcs.xml' !== $file ) {
			return copy( $source . $file, $destination . $file );
		}

		$content = file_get_contents( $source . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$anchor  = "</description>\n\n";

		if ( false === $content || 1 !== substr_count( $content, $anchor ) ) {
			return false;
		}

		$basepath = "\t<!-- Strip the file paths down to the relevant bit. -->\n\t<arg name=\"basepath\" value=\".\" />\n";

		return false !== file_put_contents( $destination . $file, str_replace( $anchor, $anchor . $basepath, $content ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

	}

}
