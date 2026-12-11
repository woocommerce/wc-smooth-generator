<?php
/**
 * Tests for the Router class.
 *
 * @package WC\SmoothGenerator\Tests
 */

namespace WC\SmoothGenerator\Tests;

use WC\SmoothGenerator\Generator\Coupon;
use WC\SmoothGenerator\Router;
use WP_UnitTestCase;

/**
 * Router test case.
 */
class RouterTest extends WP_UnitTestCase {

	/**
	 * Test that a job larger than one batch is split up and summarized.
	 */
	public function test_generate_splits_job_into_batches() {
		$amount = Coupon::MAX_BATCH_SIZE + 1;
		$result = Router::generate( 'coupons', $amount, array( 'discount_type' => 'percent' ) );

		$this->assertSame( 'coupons', $result['generator'] );
		$this->assertSame( $amount, $result['requested'] );
		$this->assertSame( $amount, $result['generated'] );
		$this->assertCount( $amount, array_unique( $result['ids'] ) );
		$this->assertSame( 'percent', ( new \WC_Coupon( end( $result['ids'] ) ) )->get_discount_type() );
	}

	/**
	 * Test that the taxonomy reaches the term generator.
	 */
	public function test_generate_terms_uses_taxonomy_arg() {
		$result = Router::generate( 'terms', 3, array( 'taxonomy' => 'product_tag' ) );

		$this->assertSame( 3, $result['generated'] );
		foreach ( $result['ids'] as $term_id ) {
			$this->assertSame( 'product_tag', get_term( $term_id )->taxonomy );
		}
	}

	/**
	 * Test that errors from a generator are passed through.
	 */
	public function test_generate_returns_generator_error() {
		$result = Router::generate(
			'coupons',
			2,
			array(
				'min' => 50,
				'max' => 10,
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'smoothgenerator_coupon_invalid_min_max', $result->get_error_code() );
	}

	/**
	 * Test that an unknown generator slug is an error.
	 */
	public function test_generate_rejects_unknown_generator() {
		$this->assertWPError( Router::generate( 'unicorns', 1 ) );
	}

	/**
	 * Test that orders without any products to add to them are reported as an error.
	 */
	public function test_generate_orders_without_products_is_an_error() {
		$result = Router::generate( 'orders', 1 );

		$this->assertWPError( $result );
		$this->assertSame( 'smoothgenerator_no_orders_generated', $result->get_error_code() );
	}
}
