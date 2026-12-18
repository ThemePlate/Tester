<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

class LintCommand extends Command {

	use RoutesToolOptions;
	use UsesPhpcsRuleset;

	// phpcs:disable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase
	/** @var string */
	protected static $defaultName = 'lint';

	/** @var string */
	protected static $defaultDescription = 'Lint the codes';
	// phpcs:enable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase


	protected function configure(): void {

		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->setName( self::$defaultName );
		$this->setDescription( self::$defaultDescription );
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$this->addArgument( 'path', InputArgument::OPTIONAL, 'Specify the lint path', '.' );
		$this->addArgument( 'extra', InputArgument::IS_ARRAY, 'To be passed to <info>phpcs</info>', array() );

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

		return $this->create_phpcs_arguments(
			'phpcs',
			array(
				$input->getArgument( 'path' ),
				...$input->getArgument( 'extra' ),
			)
		);

	}

}
