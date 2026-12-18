<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

class RefactorCommand extends Command {

	use UsesPhpcsRuleset;

	// phpcs:disable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase
	/** @var string */
	protected static $defaultName = 'refactor';

	/** @var string */
	protected static $defaultDescription = 'Refactor the codes';
	// phpcs:enable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase


	protected function configure(): void {

		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->setName( self::$defaultName );
		$this->setDescription( self::$defaultDescription );
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->addArgument( 'path', InputArgument::OPTIONAL, 'Specify the refactor path, in place of the config paths' );
		$this->addArgument( 'extra', InputArgument::IS_ARRAY, 'To be passed to <info>rector</info>', array() );
		$this->addOption( 'dry-run', null, InputOption::VALUE_NONE, 'Show the changes without applying them' );
		$this->addOption( 'no-fix', null, InputOption::VALUE_NONE, 'Skip <info>phpcbf</info> on the changed files' );

	}


	protected function execute( InputInterface $input, OutputInterface $output ): int {

		foreach ( $this->forwarded_arguments( $input ) as $token ) {
			if ( $this->is_owned_flag( $token ) ) {
				$output->writeln( '<error>' . OutputFormatter::escape( sprintf( 'Do not pass "%s" to Rector: refactor sets its mode, output format and config itself.', $token ) ) . '</error>' );

				return Command::FAILURE;
			}
		}

		if ( $input->getOption( 'dry-run' ) ) {
			return $this->run_process( $this->create_process_arguments( $input ), $output, false )[0];
		}

		[ $status, $stdout ] = $this->run_process( $this->create_process_arguments( $input ), $output, true );

		$report = json_decode( $stdout, true );
		$files  = $this->changed_files( $report );

		if ( null !== $files ) {
			$output->writeln( sprintf( 'Rector changed %d file(s)%s', count( $files ), array() === $files ? '.' : ':' ) );

			foreach ( $files as $file ) {
				$output->writeln( ' - ' . OutputFormatter::escape( $file ) );
			}

			$this->write_errors( $report['errors'] ?? array(), $output );
		} else {
			$output->write( $stdout, false, OutputInterface::OUTPUT_RAW );
		}

		if ( 0 !== $status ) {
			return $status;
		}

		if ( null === $files ) {
			$output->writeln( '<error>Could not read the changed files from the Rector output above. Rector may already have changed files; phpcbf did not run.</error>' );

			return Command::FAILURE;
		}

		if ( array() === $files || $input->getOption( 'no-fix' ) ) {
			return Command::SUCCESS;
		}

		[ $status ] = $this->run_process( $this->create_fix_arguments( $files ), $output, false );

		if ( $status >= 2 ) {
			return Command::FAILURE;
		}

		// phpcbf exits 0 or 1 also when violations it cannot fix remain, so only phpcs tells whether the changed files pass.
		[ $status ] = $this->run_process( $this->create_phpcs_arguments( 'phpcs', $files ), $output, false );

		if ( 0 !== $status ) {
			$output->writeln( "<error>The changed files did not pass phpcs; see its report above. They keep Rector's and phpcbf's changes.</error>" );

			return Command::FAILURE;
		}

		return Command::SUCCESS;

	}


	/**
	 * Whether Rector would read the token as its `--dry-run`, `--output-format` or `--config` option, in long, short or `=value` form.
	 */
	protected function is_owned_flag( string $token ): bool {

		if ( str_starts_with( $token, '--' ) ) {
			$name = explode( '=', ltrim( $token, '-' ), 2 )[0];

			return in_array( $name, array( 'dry-run', 'output-format', 'config' ), true );
		}

		return '' !== $token && '-' === $token[0] && in_array( substr( $token, 1, 1 ), array( 'n', 'c' ), true );

	}


	/** @param mixed $errors */
	protected function write_errors( $errors, OutputInterface $output ): void {

		if ( ! is_array( $errors ) ) {
			return;
		}

		foreach ( $errors as $error ) {
			if ( ! is_array( $error ) ) {
				continue;
			}

			$location = implode( ':', array_filter( array( $error['file'] ?? null, $error['line'] ?? null ), is_scalar( ... ) ) );
			$message  = is_string( $error['message'] ?? null ) ? $error['message'] : 'Unknown error';

			$output->writeln( '<error>' . OutputFormatter::escape( ( '' === $location ? '' : $location . ': ' ) . $message ) . '</error>' );
		}

	}


	/**
	 * The files Rector's JSON report lists as changed, or null when the report cannot be read. Rector leaves the list out when nothing changed.
	 *
	 * @param mixed $report
	 * @return ?list<string>
	 */
	protected function changed_files( $report ): ?array {

		if ( ! is_array( $report ) || ! is_array( $report['totals'] ?? null ) ) {
			return null;
		}

		if ( ! array_key_exists( 'changed_files', $report ) ) {
			return 0 === ( $report['totals']['changed_files'] ?? null ) ? array() : null;
		}

		$files = $report['changed_files'];

		if ( ! is_array( $files ) || ! array_is_list( $files ) ) {
			return null;
		}

		foreach ( $files as $file ) {
			if ( ! is_string( $file ) || '' === $file ) {
				return null;
			}
		}

		return $files;

	}


	/**
	 * Runs a process and returns its exit code with its captured standard output. Without capture, the process gets a PTY when one is supported, and all its output is shown as it comes.
	 *
	 * @param array<int, string> $arguments
	 * @return array{int, string}
	 */
	protected function run_process( array $arguments, OutputInterface $output, bool $capture ): array {

		$captured = '';
		$status   = ( new Process( $arguments ) )
			->setPty( ! $capture && Process::isPtySupported() )
			->setTimeout( null )
			->run(
				function ( $type, $buffer ) use ( $output, $capture, &$captured ): void {
					if ( $capture && Process::OUT === $type ) {
						$captured .= $buffer;
					} else {
						$output->write( $buffer );
					}
				}
			);

		return array( $status, $captured );

	}


	/** @return array<int, string> */
	protected function create_process_arguments( InputInterface $input ): array {

		return array(
			'./vendor/bin/rector',
			'process',
			'--config',
			$this->config_path( 'rector.php' ),
			$input->getOption( 'dry-run' ) ? '--dry-run' : '--output-format=json',
			...$this->forwarded_arguments( $input ),
		);

	}


	/**
	 * @param list<string> $files
	 * @return array<int, string>
	 */
	protected function create_fix_arguments( array $files ): array {

		return $this->create_phpcs_arguments( 'phpcbf', $files );

	}


	/**
	 * The project's own config file when it has one, otherwise Tester's.
	 */
	protected function config_path( string $file ): string {

		$base = DIRECTORY_SEPARATOR . $file;

		if ( file_exists( getcwd() . $base ) ) {
			return getcwd() . $base;
		}

		return dirname( __DIR__ ) . $base;

	}


	/**
	 * The path and the extra arguments in the given order: with no path, the first token after `--` lands in `path`.
	 *
	 * @return array<int, string>
	 */
	protected function forwarded_arguments( InputInterface $input ): array {

		/** @var ?string $path */
		$path = $input->getArgument( 'path' );
		/** @var array<int, string> $extra */
		$extra = $input->getArgument( 'extra' );

		return null === $path ? $extra : array( $path, ...$extra );

	}

}
