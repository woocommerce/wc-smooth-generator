<?php
/**
 * Tests for the Router class.
 *
 * @package WC\SmoothGenerator\Tests
 */

namespace WC\SmoothGenerator\Tests;

use WC\SmoothGenerator\Router;
use WP_UnitTestCase;

/**
 * Router test case.
 */
class RouterTest extends WP_UnitTestCase {

	/**
	 * Test generating a batch of tags through the router, with the taxonomy passed in args.
	 */
	public function test_generate_batch_terms_tags() {
		$term_ids = Router::generate_batch( 'terms', 3, array( 'taxonomy' => 'product_tag' ) );

		$this->assertIsArray( $term_ids );
		$this->assertCount( 3, $term_ids );

		foreach ( $term_ids as $term_id ) {
			$term = get_term( $term_id );
			$this->assertInstanceOf( \WP_Term::class, $term );
			$this->assertSame( 'product_tag', $term->taxonomy );
		}
	}

	/**
	 * Test generating a batch of categories under a parent through the router.
	 */
	public function test_generate_batch_terms_categories_with_parent() {
		$parent = wp_insert_term( 'Router Test Parent', 'product_cat' );

		$term_ids = Router::generate_batch(
			'terms',
			2,
			array(
				'taxonomy' => 'product_cat',
				'parent'   => $parent['term_id'],
			)
		);

		$this->assertIsArray( $term_ids );
		$this->assertCount( 2, $term_ids );

		foreach ( $term_ids as $term_id ) {
			$term = get_term( $term_id );
			$this->assertSame( 'product_cat', $term->taxonomy );
			$this->assertSame( $parent['term_id'], $term->parent );
		}
	}

	/**
	 * Test that the taxonomy defaults to product categories when it isn't in args.
	 */
	public function test_generate_batch_terms_default_taxonomy() {
		$term_ids = Router::generate_batch( 'terms', 1 );

		$this->assertIsArray( $term_ids );
		$this->assertCount( 1, $term_ids );
		$this->assertSame( 'product_cat', get_term( $term_ids[0] )->taxonomy );
	}
}
