<?php

/**
 * @package ThemePlate
 */

declare(strict_types=1);

namespace ThemePlate\Tester;

use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use ReflectionProperty;

/**
 * Sends options the command and the console do not define to the tool, as extra arguments after the path.
 */
trait RoutesToolOptions {

	public function run( InputInterface $input, OutputInterface $output ): int {

		return parent::run( $this->route_tool_options( $input ), $output );

	}


	protected function route_tool_options( InputInterface $input ): InputInterface {

		if ( ! $input instanceof ArgvInput ) {
			return $input;
		}

		$property = new ReflectionProperty( ArgvInput::class, 'tokens' );

		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}

		/** @var list<string> $tokens */
		$tokens = $property->getValue( $input );

		$this->mergeApplicationDefinition();

		$definition   = $this->getDefinition();
		$has_name     = $definition->hasArgument( 'command' );
		$command_name = null;
		$routing      = false;
		$kept         = array();
		$arguments    = array();
		$tool_tokens  = array();
		$after_dashes = array();

		for ( $index = 0, $count = count( $tokens ); $index < $count; $index++ ) {
			$token = $tokens[ $index ];

			if ( '--' === $token ) {
				$after_dashes = array_slice( $tokens, $index + 1 );
				break;
			}

			if ( ! $this->is_option_token( $token ) ) {
				if ( $has_name && null === $command_name ) {
					$command_name = $token;
				} elseif ( $routing ) {
					$tool_tokens[] = $token;
				} else {
					$arguments[] = $token;
				}

				continue;
			}

			$takes_next = $this->defined_option_takes_next( $definition, $token );

			if ( null === $takes_next ) {
				$routing       = true;
				$tool_tokens[] = $token;

				continue;
			}

			$kept[] = $token;

			$next = $tokens[ $index + 1 ] ?? null;

			if ( $takes_next && null !== $next && ( '' === $next || '-' !== $next[0] ) ) {
				$kept[] = $next;
				++$index;
			}
		}

		$has_path = array() !== $arguments;

		if ( ! $routing && ( $has_path || array() === $after_dashes || ! $this->is_option_token( $after_dashes[0] ) ) ) {
			return $input;
		}

		if ( ! $has_path ) {
			/** @var string $default_path */
			$default_path = $definition->getArgument( 'path' )->getDefault();
			$arguments[]  = $default_path;
		}

		// The command name goes first, so a kept option left without its value cannot take it.
		$name = $has_name ? array( $command_name ?? (string) $this->getName() ) : array();

		// ArgvInput drops the first element as the script name.
		$routed = new ArgvInput( array_merge( array( 'themeplate' ), $name, $kept, array( '--' ), $arguments, $tool_tokens, $after_dashes ) );

		$routed->setInteractive( $input->isInteractive() );

		return $routed;

	}


	protected function is_option_token( string $token ): bool {

		return '' !== $token && '-' === $token[0] && '-' !== $token;

	}


	/**
	 * Whether a defined option takes the next token as its value, as ArgvInput reads it, or null for a token the definition cannot fully parse.
	 */
	protected function defined_option_takes_next( InputDefinition $definition, string $token ): ?bool {

		if ( 0 === strpos( $token, '--' ) ) {
			$name     = substr( $token, 2 );
			$position = strpos( $name, '=' );

			if ( false !== $position ) {
				$name = substr( $name, 0, $position );

				return $definition->hasOption( $name ) || $definition->hasNegation( $name ) ? false : null;
			}

			if ( $definition->hasOption( $name ) ) {
				return $definition->getOption( $name )->acceptValue();
			}

			return $definition->hasNegation( $name ) ? false : null;
		}

		$shortcuts = substr( $token, 1 );
		$length    = strlen( $shortcuts );

		for ( $index = 0; $index < $length; $index++ ) {
			if ( ! $definition->hasShortcut( $shortcuts[ $index ] ) ) {
				return null;
			}

			if ( $definition->getOptionForShortcut( $shortcuts[ $index ] )->acceptValue() ) {
				return $length - 1 === $index;
			}
		}

		return false;

	}

}
