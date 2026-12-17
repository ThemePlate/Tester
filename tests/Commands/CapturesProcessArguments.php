<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Commands;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;

trait CapturesProcessArguments {

	/** @var array<int, string> */
	public array $process_arguments = array();


	protected function execute( InputInterface $input, OutputInterface $output ): int { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed

		$this->process_arguments = $this->create_process_arguments( $input );

		return Command::SUCCESS;

	}


	/**
	 * @param list<string> $tokens
	 * @return array<int, string>
	 */
	public function run_in_application( array $tokens ): array {

		$application = new Application();

		$application->setAutoExit( false );
		$application->setCatchExceptions( false );
		$application->add( $this );
		$application->run( new ArgvInput( array_merge( array( 'themeplate' ), $tokens ) ), new NullOutput() );

		return $this->process_arguments;

	}


	/**
	 * @param list<string> $argv
	 * @return array<int, string>
	 */
	public function run_directly( array $argv ): array {

		$this->run( new ArgvInput( $argv ), new NullOutput() );

		return $this->process_arguments;

	}

}
