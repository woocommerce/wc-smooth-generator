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
		 * The active logger. Informational messages are dropped while this is the Quiet logger.
		 *
		 * @var object|null
		 */
		public static $logger = null;

		public static function add_command( $name, $command, $args = array() ) {}

		public static function set_logger( $logger ) {
			self::$logger = $logger;
		}

		public static function line( $message = '' ) {
			self::$stdout[] = $message;
		}

		public static function log( $message ) {
			if ( ! self::$logger instanceof \WP_CLI\Loggers\Quiet ) {
				self::$stdout[] = $message;
			}
		}

		public static function success( $message ) {
			self::log( 'Success: ' . $message );
		}

		// The real warning is written to stderr.
		public static function warning( $message ) {}

		public static function error( $message ) {
			throw new \RuntimeException( esc_html( is_wp_error( $message ) ? $message->get_error_message() : $message ) );
		}
	}
}

namespace WP_CLI {
	class NoOp {
		public function __call( $method, $args ) {}
	}
}

namespace WP_CLI\Loggers {
	class Quiet {}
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
