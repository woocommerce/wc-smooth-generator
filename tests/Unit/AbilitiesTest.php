<?php
/**
 * Tests for the Abilities API integration.
 *
 * @package WC\SmoothGenerator\Tests
 */

namespace WC\SmoothGenerator\Tests;

use WC\SmoothGenerator\Abilities;
use WC\SmoothGenerator\Generator\Generator;
use WC\SmoothGenerator\Generator\Product;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Abilities test case.
 */
class AbilitiesTest extends WP_UnitTestCase {

	/**
	 * The generators that are exposed when WooCommerce Bookings is not active.
	 */
	const GENERATORS = array( 'products', 'orders', 'customers', 'coupons', 'terms' );

	/**
	 * Set up test fixtures.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API requires WordPress 6.9 or higher.' );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Get the ability of a generator.
	 *
	 * @param string $generator_slug The slug identifier of the generator.
	 *
	 * @return \WP_Ability|null
	 */
	private function get_ability( string $generator_slug ) {
		return wp_get_ability( Abilities::get_ability_name( $generator_slug ) );
	}

	/**
	 * Count the coupons in the store.
	 *
	 * @return int
	 */
	private function count_coupons() {
		return (int) wp_count_posts( 'shop_coupon' )->publish;
	}

	/**
	 * Data provider with the slug of each exposed generator.
	 *
	 * @return array[]
	 */
	public static function provide_generators() {
		return array_map(
			function ( $slug ) {
				return array( $slug );
			},
			array_combine( self::GENERATORS, self::GENERATORS )
		);
	}

	/**
	 * Test that every generator is registered as an ability in the plugin's category, and exposed to MCP.
	 *
	 * @dataProvider provide_generators
	 *
	 * @param string $slug The slug identifier of the generator.
	 */
	public function test_ability_is_registered_and_exposed( string $slug ) {
		$ability = $this->get_ability( $slug );

		$this->assertInstanceOf( \WP_Ability::class, $ability );
		$this->assertSame( "wc-smooth-generator/generate-{$slug}", $ability->get_name() );
		$this->assertSame( Abilities::CATEGORY, $ability->get_category() );
		$this->assertTrue( wp_has_ability_category( Abilities::CATEGORY ) );

		$meta = $ability->get_meta();
		$this->assertTrue( $meta['mcp']['public'] );
		$this->assertFalse( $meta['annotations']['readonly'] );
	}

	/**
	 * Test that bookings can't be generated through an ability when WooCommerce Bookings isn't active.
	 */
	public function test_bookings_ability_requires_bookings() {
		$this->assertFalse( wp_has_ability( Abilities::get_ability_name( 'bookings' ) ) );
		$this->assertNotContains( 'booking', $this->get_ability( 'products' )->get_input_schema()['properties']['type']['enum'] );
	}

	/**
	 * Test that an ability generates objects and reports them in the shape of its output schema.
	 */
	public function test_execute_generates_objects() {
		$result = $this->get_ability( 'coupons' )->execute(
			array(
				'amount'        => 2,
				'discount_type' => 'percent',
			)
		);

		$this->assertSame( array( 'generator', 'requested', 'generated', 'ids' ), array_keys( $result ) );
		$this->assertSame( 'coupons', $result['generator'] );
		$this->assertSame( 2, $result['requested'] );
		$this->assertSame( 2, $result['generated'] );
		$this->assertCount( 2, $result['ids'] );
		foreach ( $result['ids'] as $coupon_id ) {
			$this->assertSame( 'percent', ( new \WC_Coupon( $coupon_id ) )->get_discount_type() );
		}
	}

	/**
	 * Test that input properties reach the generator under its hyphenated arg names, and falsy values with their meaning intact.
	 */
	public function test_execute_passes_args_to_generator() {
		Product::batch( 2, array( 'type' => 'simple' ) );

		$result = $this->get_ability( 'orders' )->execute(
			array(
				'amount'                 => 2,
				'status'                 => 'on-hold',
				'date_start'             => '2026-03-01',
				'date_end'               => '2026-03-02',
				'coupons'                => true,
				'coupon_ratio'           => 0,
				'skip_order_attribution' => false,
			)
		);

		$this->assertSame( 2, $result['generated'] );
		foreach ( $result['ids'] as $order_id ) {
			$order = wc_get_order( $order_id );
			$this->assertSame( 'on-hold', $order->get_status() );
			$this->assertContains( $order->get_date_created()->date( 'Y-m-d' ), array( '2026-03-01', '2026-03-02' ) );
			$this->assertSame( array(), $order->get_coupon_codes() );
			$this->assertNotEmpty( $order->get_meta( '_wc_order_attribution_source_type' ) );
		}
	}

	/**
	 * Test that loosely typed input, which WordPress versions before 7.2 pass on as is, is converted to the types of the schema.
	 */
	public function test_generate_sanitizes_input() {
		Product::batch( 2, array( 'type' => 'simple' ) );

		$result = Abilities::generate(
			'orders',
			array(
				'amount'                 => '2',
				'coupons'                => 'false',
				'skip_order_attribution' => 'false',
			)
		);

		$this->assertSame( 2, $result['generated'] );
		foreach ( $result['ids'] as $order_id ) {
			$order = wc_get_order( $order_id );
			$this->assertSame( array(), $order->get_coupon_codes() );
			$this->assertNotEmpty( $order->get_meta( '_wc_order_attribution_source_type' ) );
		}
	}

	/**
	 * Test that generators that aren't exposed as an ability report an error.
	 *
	 * @testWith ["unicorns", "smoothgenerator_invalid_generator"]
	 *           ["bookings", "smoothgenerator_missing_bookings"]
	 *
	 * @param string $slug The slug identifier of the generator.
	 * @param string $code The expected error code.
	 */
	public function test_generate_rejects_unavailable_generator( string $slug, string $code ) {
		$result = Abilities::generate( $slug, array( 'amount' => 1 ) );

		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
	}

	/**
	 * Test that an ability without required args runs without any input.
	 */
	public function test_execute_without_input_uses_default_amount() {
		$result = $this->get_ability( 'coupons' )->execute();

		$this->assertSame( Abilities::DEFAULT_AMOUNT, $result['generated'] );
	}

	/**
	 * Data provider with input that doesn't match the schema.
	 *
	 * @return array[]
	 */
	public static function provide_invalid_input() {
		return array(
			'amount over the batch size' => array( 'coupons', array( 'amount' => Generator::MAX_BATCH_SIZE + 1 ), 'input[amount]' ),
			'amount of zero'             => array( 'coupons', array( 'amount' => 0 ), 'input[amount]' ),
			'arg name with hyphens'      => array( 'orders', array( 'coupon-ratio' => 0.5 ), 'coupon-ratio is not a valid property' ),
			'unknown option'             => array( 'coupons', array( 'discount_type' => 'fixed_product' ), 'input[discount_type]' ),
			'malformed date'             => array( 'orders', array( 'date_start' => 'yesterday' ), 'input[date_start]' ),
			'ratio over 1'               => array( 'orders', array( 'coupon_ratio' => 50 ), 'input[coupon_ratio]' ),
			'missing taxonomy'           => array( 'terms', array( 'amount' => 1 ), 'taxonomy is a required property' ),
		);
	}

	/**
	 * Test that invalid input is rejected before anything is generated.
	 *
	 * @dataProvider provide_invalid_input
	 *
	 * @param string $slug   The slug identifier of the generator.
	 * @param array  $input  The ability input.
	 * @param string $reason The part of the error message that names the rejected property.
	 */
	public function test_execute_rejects_invalid_input( string $slug, array $input, string $reason ) {
		Product::batch( 1, array( 'type' => 'simple' ) );
		$orders_before = wc_get_orders( array( 'return' => 'ids' ) );

		$result = $this->get_ability( $slug )->execute( $input );

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_input', $result->get_error_code() );
		$this->assertStringContainsString( $reason, $result->get_error_message() );
		$this->assertSame( 0, $this->count_coupons() );
		$this->assertSame( $orders_before, wc_get_orders( array( 'return' => 'ids' ) ) );
	}

	/**
	 * Data provider with roles and whether they are allowed to generate data.
	 *
	 * @return array[]
	 */
	public static function provide_roles() {
		return array(
			'logged out'    => array( '', false ),
			'customer'      => array( 'customer', false ),
			'editor'        => array( 'editor', false ),
			'shop manager'  => array( 'shop_manager', false ),
			'administrator' => array( 'administrator', true ),
		);
	}

	/**
	 * Test that only users who can install plugins, like on the admin screen, are allowed to generate data.
	 *
	 * @dataProvider provide_roles
	 *
	 * @param string $role    The role of the current user, or an empty string when logged out.
	 * @param bool   $allowed Whether the user is expected to be allowed to generate data.
	 */
	public function test_execute_checks_permissions( string $role, bool $allowed ) {
		wp_set_current_user( $role ? self::factory()->user->create( array( 'role' => $role ) ) : 0 );

		$ability = $this->get_ability( 'coupons' );
		$result  = $ability->execute( array( 'amount' => 1 ) );

		$this->assertSame( $allowed, $ability->check_permissions( array( 'amount' => 1 ) ) );
		$this->assertSame( $allowed ? 1 : 0, $this->count_coupons() );
		if ( ! $allowed ) {
			$this->assertWPError( $result );
			$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
		}
	}

	/**
	 * Test running an ability through the REST API.
	 *
	 * @testWith ["editor", false]
	 *           ["administrator", true]
	 *
	 * @param string $role    The role of the current user.
	 * @param bool   $allowed Whether the user is expected to be allowed to generate data.
	 */
	public function test_rest_run( string $role, bool $allowed ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

		$request = new WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/' . Abilities::get_ability_name( 'coupons' ) . '/run' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'input' => array( 'amount' => 1 ) ) ) );

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( $allowed ? 1 : 0, $this->count_coupons() );
		if ( $allowed ) {
			$this->assertSame( 200, $response->get_status() );
			$this->assertSame( 1, $response->get_data()['generated'] );
		} else {
			$this->assertSame( rest_authorization_required_code(), $response->get_status() );
		}
	}
}
