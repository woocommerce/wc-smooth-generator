<?php

namespace WC\SmoothGenerator;

/**
 * Methods to retrieve and use a particular generator class based on its slug.
 */
class Router {
	/**
	 * @const array Associative array of available generator classes.
	 */
	const GENERATORS = array(
		'bookings'  => Generator\Booking::class,
		'coupons'   => Generator\Coupon::class,
		'customers' => Generator\Customer::class,
		'orders'    => Generator\Order::class,
		'products'  => Generator\Product::class,
		'terms'     => Generator\Term::class,
	);

	/**
	 * Get the classname of a generator via slug.
	 *
	 * @param string $generator_slug The slug of the generator to retrieve.
	 *
	 * @return string|\WP_Error
	 */
	public static function get_generator_class( string $generator_slug ) {
		if ( ! isset( self::GENERATORS[ $generator_slug ] ) ) {
			return new \WP_Error(
				'smoothgenerator_invalid_generator',
				sprintf(
					'A generator class for "%s" can\'t be found.',
					$generator_slug
				)
			);
		}

		return self::GENERATORS[ $generator_slug ];
	}

	/**
	 * Generate a batch of objects using the specified generator.
	 *
	 * @param string $generator_slug The slug identifier of the generator to use.
	 * @param int    $amount         The number of objects to generate.
	 * @param array  $args           Additional args for object generation.
	 *
	 * @return int[]|\WP_Error
	 */
	public static function generate_batch( string $generator_slug, int $amount, array $args = array() ) {
		$generator = self::get_generator_class( $generator_slug );

		if ( is_wp_error( $generator ) ) {
			return $generator;
		}

		// The term generator takes the taxonomy as a separate positional argument.
		if ( Generator\Term::class === $generator ) {
			$taxonomy = $args['taxonomy'] ?? 'product_cat';
			unset( $args['taxonomy'] );

			return $generator::batch( $amount, $taxonomy, $args );
		}

		return $generator::batch( $amount, $args );
	}

	/**
	 * Generate any number of objects, split into batches, and summarize what was created.
	 *
	 * This is the entry point for callers that run a whole job in one go (WP-CLI, abilities).
	 *
	 * @param string $generator_slug The slug identifier of the generator to use.
	 * @param int    $amount         The number of objects to generate.
	 * @param array  $args           Additional args for object generation.
	 *
	 * @return array|\WP_Error {
	 *     Summary of the generated objects.
	 *
	 *     @type string $generator The slug of the generator that was used.
	 *     @type int    $requested The number of objects that were requested.
	 *     @type int    $generated The number of objects that were generated.
	 *     @type int[]  $ids       The IDs of the generated objects.
	 * }
	 */
	public static function generate( string $generator_slug, int $amount, array $args = array() ) {
		$generator = self::get_generator_class( $generator_slug );

		if ( is_wp_error( $generator ) ) {
			return $generator;
		}

		$ids = array();

		for ( $remaining = $amount; $remaining > 0; $remaining -= $batch ) {
			$batch  = min( $remaining, $generator::MAX_BATCH_SIZE );
			$result = self::generate_batch( $generator_slug, $batch, $args );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			// The bookings generator reports a booking it couldn't create as false.
			array_push( $ids, ...array_filter( $result ) );
		}

		if ( 'orders' === $generator_slug && $amount > 0 && ! $ids ) {
			return new \WP_Error(
				'smoothgenerator_no_orders_generated',
				'No orders were generated. Make sure there are published products in your store.'
			);
		}

		return array(
			'generator' => $generator_slug,
			'requested' => $amount,
			'generated' => count( $ids ),
			'ids'       => $ids,
		);
	}
}
