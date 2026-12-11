<?php
/**
 * Minimal stand-ins for the parts of WP-CLI that the plugin uses, so that the commands can run in PHPUnit.
 *
 * Everything that WP-CLI would write to stdout is collected in WP_CLI::$stdout instead.
 *
 * @package WC\SmoothGenerator\Tests
 */

// These have to mirror the namespaces and names of WP-CLI, which rules out one namespace and one structure per file.
// phpcs:disable Universal.Namespaces, Universal.Files.SeparateFunctionsFromOO, Generic.Files.OneObjectStructurePerFile, Squiz.Commenting, Generic.CodeAnalysis.UnusedFunctionParameter

namespace {
	class WP_CLI_Command {}

	class WP_CLI {
		/**
		 * Lines written to stdout.
		 *
		 * @var string[]
		 */
		public static $stdout = array();

		/**
		 * Registration arguments of each command, keyed by command name.
		 *
		 * @var array[]
		 */
		public static $commands = array();

		public static function add_command( $name, $command, $args = array() ) {
			self::$commands[ $name ] = $args;
		}

		public static function line( $message = '' ) {
			self::$stdout[] = $message;
		}

		public static function log( $message ) {
			self::line( $message );
		}

		public static function success( $message ) {
			self::line( 'Success: ' . $message );
		}

		// The real warnings and debug messages are written to stderr.
		public static function warning( $message ) {}

		public static function debug( $message, $group = false ) {}

		public static function error( $message ) {
			throw new \WP_CLI\ExitException( esc_html( is_wp_error( $message ) ? $message->get_error_message() : $message ) );
		}
	}
}

namespace WP_CLI {
	class ExitException extends \Exception {}

	class NoOp {
		public function __call( $method, $args ) {}
	}
}

namespace WP_CLI\Utils {
	function get_flag_value( $assoc_args, $flag, $default_value = null ) {
		return $assoc_args[ $flag ] ?? $default_value;
	}

	function make_progress_bar( $message, $count ) {
		// The real progress bar writes to stdout.
		\WP_CLI::line( $message );

		return new \WP_CLI\NoOp();
	}
}
