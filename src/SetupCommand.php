<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

class SetupCommand extends Command {

	// phpcs:disable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase
	/** @var string */
	protected static $defaultName = 'setup';

	/** @var string */
	protected static $defaultDescription = 'Setup the tests';
	// phpcs:enable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase


	protected function configure(): void {

		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->setName( self::$defaultName );
		$this->setDescription( self::$defaultDescription );
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->addOption( 'db-name', null, InputOption::VALUE_OPTIONAL, 'Name of the database', 'local' );
		$this->addOption( 'db-user', null, InputOption::VALUE_OPTIONAL, 'DB Authentication: Username', 'root' );
		$this->addOption( 'db-pass', null, InputOption::VALUE_OPTIONAL, 'DB Authentication: Password', 'root' );
		$this->addOption( 'db-host', null, InputOption::VALUE_OPTIONAL, 'Hostname to connect to DB', 'localhost' );
		$this->addOption( 'wp-version', null, InputOption::VALUE_OPTIONAL, 'WordPress version to install', 'latest' );
		$this->addOption( 'db-creation', null, InputOption::VALUE_OPTIONAL, 'Database creation [true|false|force]', 'true' );

	}


	protected function execute( InputInterface $input, OutputInterface $output ): int {

		return ( new Process( $this->create_process_arguments( $input ) ) )
			->setPty( Process::isPtySupported() )
			->setTimeout( null )
			->run(
				function ( $type, $buffer ) use ( $output ): void {
					$output->write( $buffer );
				}
			);

	}


	/** @return array<int, string> */
	protected function create_process_arguments( InputInterface $input ): array {

		return array(
			'bash',
			dirname( __DIR__ ) . '/bin/install-wp-tests.sh',
			$input->getOption( 'db-name' ) ?? 'local',
			$input->getOption( 'db-user' ) ?? 'root',
			$input->getOption( 'db-pass' ) ?? 'root',
			$input->getOption( 'db-host' ) ?? 'localhost',
			$input->getOption( 'wp-version' ) ?? 'latest',
			$input->getOption( 'db-creation' ) ?? 'true',
		);

	}

}
