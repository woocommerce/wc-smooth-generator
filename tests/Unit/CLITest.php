<?php
/**
 * Tests for the WP-CLI commands.
 *
 * @package WC\SmoothGenerator\Tests
 */

namespace WC\SmoothGenerator\Tests;

use WC\SmoothGenerator\CLI;
use WC\SmoothGenerator\Generator\Product;
use WP_CLI;
use WP_UnitTestCase;

/**
 * CLI test case. WP-CLI itself is replaced by the stand-ins in tests/stubs/wp-cli.php.
 */
class CLITest extends WP_UnitTestCase {

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_CLI::$stdout = array();
	}

	/**
	 * Data provider with a run of each command that works without WooCommerce Bookings.
	 *
	 * @return array[]
	 */
	public static function provide_commands() {
		return array(
			// Prints "Initializing..." before generating.
			'products'            => array( 'products', array( 1 ), array( 'type' => 'simple' ) ),
			// The order generator warns when it has to create coupons.
			'orders with coupons' => array( 'orders', array( 2 ), array( 'coupon-ratio' => 1 ) ),
			'customers'           => array( 'customers', array( 1 ), array() ),
			'coupons'             => array( 'coupons', array( 1 ), array() ),
			// Takes the taxonomy as a positional argument.
			'terms'               => array( 'terms', array( 'product_tag', 2 ), array() ),
		);
	}

	/**
	 * Test that --format=json prints a single JSON document with the generated IDs, and nothing else.
	 *
	 * @dataProvider provide_commands
	 *
	 * @param string $command    The command to run.
	 * @param array  $args       Positional arguments.
	 * @param array  $assoc_args Associative arguments.
	 */
	public function test_json_format_prints_only_json( string $command, array $args, array $assoc_args ) {
		Product::batch( 1, array( 'type' => 'simple' ) );
		$amount = end( $args );

		$this->expectOutputString( '' );

		CLI::$command( $args, $assoc_args + array( 'format' => 'json' ) );

		$this->assertCount( 1, WP_CLI::$stdout );

		$result = json_decode( WP_CLI::$stdout[0], true );

		$this->assertSame( array( 'generator', 'requested', 'generated', 'ids' ), array_keys( $result ) );
		$this->assertSame( $command, $result['generator'] );
		$this->assertSame( $amount, $result['requested'] );
		$this->assertSame( $amount, $result['generated'] );
		$this->assertCount( $amount, $result['ids'] );
		$this->assertContainsOnly( 'int', $result['ids'] );
	}

	/**
	 * Test that the default format still reports progress and a summary.
	 *
	 * @dataProvider provide_commands
	 *
	 * @param string $command    The command to run.
	 * @param array  $args       Positional arguments.
	 * @param array  $assoc_args Associative arguments.
	 */
	public function test_text_format_prints_summary( string $command, array $args, array $assoc_args ) {
		Product::batch( 1, array( 'type' => 'simple' ) );
		$amount = end( $args );

		CLI::$command( $args, $assoc_args );

		$this->assertSame( 'products' === $command, in_array( 'Initializing...', WP_CLI::$stdout, true ) );
		$this->assertContains( "Generating {$command}", WP_CLI::$stdout );
		$this->assertMatchesRegularExpression( "/^Success: {$amount} {$command} generated in [\d.]+ seconds$/", end( WP_CLI::$stdout ) );
	}

	/**
	 * Test that the terms command generates terms for the taxonomy given as its first argument.
	 */
	public function test_terms_uses_taxonomy_argument() {
		CLI::terms( array( 'product_tag', 2 ), array( 'format' => 'json' ) );

		$term_ids = json_decode( WP_CLI::$stdout[0], true )['ids'];

		$this->assertCount( 2, $term_ids );
		foreach ( $term_ids as $term_id ) {
			$this->assertSame( 'product_tag', get_term( $term_id )->taxonomy );
		}
	}

	/**
	 * Test that no flag is declared with a "no-" prefix, which WP-CLI reads as the negation of the flag that follows.
	 */
	public function test_no_flag_name_starts_with_no() {
		$this->assertArrayHasKey( 'wc generate bookings', WP_CLI::$commands );

		foreach ( WP_CLI::$commands as $name => $command ) {
			foreach ( $command['synopsis'] as $param ) {
				$this->assertStringStartsNotWith( 'no-', $param['name'], "wp {$name}" );
			}
		}
	}

	/**
	 * Test that a failed job exits with an error instead of printing JSON.
	 */
	public function test_json_format_reports_errors() {
		try {
			CLI::orders( array( 1 ), array( 'format' => 'json' ) );
			$this->fail( 'Generating orders without products should be an error.' );
		} catch ( \WP_CLI\ExitException $e ) {
			$this->assertSame( 'No orders were generated. Make sure there are published products in your store.', $e->getMessage() );
		}

		$this->assertSame( array(), WP_CLI::$stdout );
	}
}
