<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester\Tests\Commands;

use Symfony\Component\Console\Output\OutputInterface;
use ThemePlate\Tester\RefactorCommand;

/**
 * Runs no process: each one returns the next given result, and its arguments are recorded.
 */
class RecordedRefactorCommand extends RefactorCommand {

	/** @var list<array{int, string}> */
	public array $results;

	/** @var list<array{array<int, string>, bool}> */
	public array $calls = array();


	/** @param list<array{int, string}> $results Exit code and captured output of each process. */
	public function __construct( array $results ) {

		$this->results = $results;

		parent::__construct();

	}


	/**
	 * @param array<int, string> $arguments
	 * @return array{int, string}
	 */
	protected function run_process( array $arguments, OutputInterface $output, bool $capture ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInExtendedClassBeforeLastUsed

		$this->calls[] = array( $arguments, $capture );

		return array_shift( $this->results ) ?? array( 0, '' );

	}

}
