<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester;

/**
 * Runs phpcs or phpcbf on the project's own `phpcs.xml` when it has one, otherwise on Tester's.
 */
trait UsesPhpcsRuleset {

	/**
	 * @param array<int, string> $arguments The paths and options passed on to the tool.
	 * @return array<int, string>
	 */
	protected function create_phpcs_arguments( string $tool, array $arguments ): array {

		$base        = DIRECTORY_SEPARATOR . 'phpcs.xml';
		$has_ruleset = file_exists( getcwd() . $base );

		$args = array(
			'./vendor/bin/' . $tool,
			'--standard=' . ( $has_ruleset ? getcwd() : dirname( __DIR__ ) ) . $base,
			...$arguments,
		);

		if ( ! $has_ruleset ) {
			// Tester's ruleset sets its basepath from its own folder, so phpcbf would write the project's files there. PHP_CodeSniffer keeps the first basepath it reads, so one passed on by the user wins.
			$args[] = '--basepath=.';
		}

		return $args;

	}

}
