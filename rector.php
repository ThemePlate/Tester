<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php54\Rector\Array_\LongArrayToShortArrayRector;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;

$root = (string) getcwd();

return RectorConfig::configure()
	->withPaths( array_values( array_filter( array( $root . '/src', $root . '/tests' ), is_dir( ... ) ) ) )
	->withRootFiles()
	->withPhpSets()
	->withSkip(
		array(
			// WPCS reverts every short array it makes.
			LongArrayToShortArrayRector::class,
			// A closure callback no longer matches has_action() or remove_action() called with the array form.
			ArrayToFirstClassCallableRector::class,
			$root . '/rector.php',
			$root . '/vendor',
			$root . '/dependencies',
			$root . '/.cache',
		)
	);
