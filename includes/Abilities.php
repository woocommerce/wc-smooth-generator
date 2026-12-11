<?php
/**
 * WordPress Abilities API integration.
 *
 * @package SmoothGenerator\Classes
 */

namespace WC\SmoothGenerator;

/**
 * Registers each generator as an ability, so that AI agents and other tools can discover and run them.
 *
 * The Abilities API ships with WordPress 6.9. The hooks used here never fire on older versions.
 */
class Abilities {
	/**
	 * The ability category, which is also the namespace of the ability names.
	 */
	const CATEGORY = 'wc-smooth-generator';

	/**
	 * The number of objects to generate when no amount is specified.
	 */
	const DEFAULT_AMOUNT = 10;

	/**
	 * Set up hooks.
	 */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Register the category for the generator abilities.
	 */
	public static function register_category() {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => 'WooCommerce Smooth Generator',
				'description' => 'Generate randomized WooCommerce data for testing.',
			)
		);
	}

	/**
	 * Register one ability per generator.
	 */
	public static function register_abilities() {
		foreach ( self::get_generators() as $slug => $generator ) {
			wp_register_ability(
				self::get_ability_name( $slug ),
				array(
					'label'               => "Generate {$slug}",
					'description'         => $generator['description'],
					'category'            => self::CATEGORY,
					'input_schema'        => self::get_input_schema( $slug, $generator ),
					'output_schema'       => self::get_output_schema(),
					'execute_callback'    => static function ( $input = array() ) use ( $slug ) {
						return self::generate( $slug, $input );
					},
					'permission_callback' => array( __CLASS__, 'can_generate' ),
					'meta'                => array(
						'show_in_rest' => true,
						'mcp'          => array(
							'public' => true,
							'type'   => 'tool',
						),
						'annotations'  => array(
							'readonly'    => false,
							'destructive' => false,
							'idempotent'  => false,
						),
					),
				)
			);
		}
	}

	/**
	 * Get the name of the ability for a generator.
	 *
	 * @param string $generator_slug The slug identifier of the generator.
	 *
	 * @return string
	 */
	public static function get_ability_name( string $generator_slug ) {
		return self::CATEGORY . '/generate-' . $generator_slug;
	}

	/**
	 * Check whether the current user is allowed to generate data.
	 *
	 * This is the capability that the admin screen requires. The generators don't check any capabilities themselves.
	 *
	 * @return bool
	 */
	public static function can_generate() {
		return current_user_can( 'install_plugins' );
	}

	/**
	 * Run a generator with the input of an ability.
	 *
	 * @param string $generator_slug The slug identifier of the generator to use.
	 * @param mixed  $input          The ability input, already validated against the input schema: the amount, plus the args that the WP-CLI command takes.
	 *
	 * @return array|\WP_Error
	 */
	public static function generate( string $generator_slug, $input ) {
		// A generator that isn't exposed has no args. For a valid amount, the router or the generator reports why it can't run.
		$generator = self::get_generators()[ $generator_slug ] ?? array( 'properties' => array() );

		// WordPress only sanitizes ability input since 7.2. Before that, a value like the string "false" would arrive as is and count as true.
		$input = rest_sanitize_value_from_schema( $input, self::get_input_schema( $generator_slug, $generator ) );

		$amount = $input['amount'] ?? self::DEFAULT_AMOUNT;

		// Back to the arg names that the generators know.
		$args = array();
		foreach ( array_keys( $generator['properties'] ) as $arg ) {
			$property = self::get_property_name( $arg );

			if ( isset( $input[ $property ] ) ) {
				$args[ $arg ] = $input[ $property ];
			}
		}

		// A full batch can take longer than the default time limit of a web request.
		wc_set_time_limit( 0 );

		return Router::generate( $generator_slug, $amount, $args );
	}

	/**
	 * Get the generators to expose, with the args each of them accepts.
	 *
	 * The args use the same names and values as the options of the WP-CLI commands. The input schema lists them with underscores, see get_property_name().
	 *
	 * @return array[] Arrays with a description, properties and optionally required keys, indexed by generator slug.
	 */
	protected static function get_generators() {
		$date = array(
			'type'    => 'string',
			'pattern' => '^\d{4}-\d{2}-\d{2}$',
		);

		$product_types = array( 'simple', 'variable' );
		if ( Generator\Booking::is_bookings_active() ) {
			$product_types[] = 'booking';
		}
		if ( Generator\Booking::is_bookings_experimental_active() ) {
			array_push( $product_types, 'bookable-service', 'bookable-event' );
		}

		$generators = array(
			'products'  => array(
				'description' => 'Generate WooCommerce products with randomized data, for testing.',
				'properties'  => array(
					'type'               => array(
						'type'        => 'string',
						'description' => 'Generate only this type of product. Defaults to a mix of simple and variable products.',
						'enum'        => $product_types,
					),
					'use-existing-terms' => array(
						'type'        => 'boolean',
						'description' => 'Only apply existing categories and tags to products, rather than generating new ones.',
					),
				),
			),
			'orders'    => array(
				'description' => 'Generate WooCommerce orders with randomized data, for testing. Requires at least one published product.',
				'properties'  => array(
					'date-start'             => $date + array( 'description' => 'Randomize the order date using this as the lower limit. Format as YYYY-MM-DD.' ),
					'date-end'               => $date + array( 'description' => 'Randomize the order date using this as the upper limit. Only works in conjunction with date_start. Format as YYYY-MM-DD.' ),
					'status'                 => array(
						'type'        => 'string',
						'description' => 'One status for all the generated orders. Defaults to a mix.',
						'enum'        => array( 'completed', 'processing', 'on-hold', 'failed' ),
					),
					'coupons'                => array(
						'type'        => 'boolean',
						'description' => 'Apply a coupon to each generated order. Equivalent to a coupon-ratio of 1.',
					),
					'coupon-ratio'           => array(
						'type'        => 'number',
						'description' => 'Ratio of orders that should have a coupon applied.',
						'minimum'     => 0,
						'maximum'     => 1,
					),
					'refund-ratio'           => array(
						'type'        => 'number',
						'description' => 'Ratio of completed orders that should be refunded, wholly or partially.',
						'minimum'     => 0,
						'maximum'     => 1,
					),
					'skip-order-attribution' => array(
						'type'        => 'boolean',
						'description' => 'Skip adding order attribution meta to the generated orders.',
					),
				),
			),
			'customers' => array(
				'description' => 'Generate WooCommerce customers with randomized data, for testing.',
				'properties'  => array(
					'country' => array(
						'type'        => 'string',
						'description' => 'ISO 3166-1 alpha-2 country code to localize the customer data for. Defaults to any of the countries the store sells to.',
						'pattern'     => '^[A-Za-z]{2}$',
					),
					'type'    => array(
						'type'        => 'string',
						'description' => 'The type of customer to generate. Defaults to a mix of 70% person and 30% company.',
						'enum'        => array( 'company', 'person' ),
					),
				),
			),
			'coupons'   => array(
				'description' => 'Generate WooCommerce coupons with randomized codes and amounts, for testing.',
				'properties'  => array(
					'min'           => array(
						'type'        => 'integer',
						'description' => 'The minimum discount of each coupon. Defaults to 5.',
						'minimum'     => 1,
					),
					'max'           => array(
						'type'        => 'integer',
						'description' => 'The maximum discount of each coupon. Defaults to 100.',
						'minimum'     => 1,
					),
					'discount_type' => array(
						'type'        => 'string',
						'description' => 'The type of discount. Defaults to fixed_cart.',
						'enum'        => array( 'fixed_cart', 'percent' ),
					),
				),
			),
			'terms'     => array(
				'description' => 'Generate WooCommerce product categories or tags, for testing.',
				'properties'  => array(
					'taxonomy'  => array(
						'type'        => 'string',
						'description' => 'The taxonomy to generate the terms for.',
						'enum'        => array( 'product_cat', 'product_tag' ),
					),
					'max-depth' => array(
						'type'        => 'integer',
						'description' => 'The maximum number of hierarchy levels for the terms. Only applies to categories. Defaults to 1.',
						'minimum'     => 1,
						'maximum'     => 5,
					),
					'parent'    => array(
						'type'        => 'integer',
						'description' => 'ID of an existing term to use as the parent of the new terms. Only applies to categories.',
						'minimum'     => 0,
					),
				),
				'required'    => array( 'taxonomy' ),
			),
		);

		if ( Generator\Booking::is_bookings_active() ) {
			$generators['bookings'] = array(
				'description' => 'Generate WooCommerce Bookings bookings with randomized data, for testing. Requires at least one published bookable product.',
				'properties'  => array(
					'date-start'  => $date + array( 'description' => 'Earliest booking date. Format as YYYY-MM-DD. Defaults to 14 days ago.' ),
					'date-end'    => $date + array( 'description' => 'Latest booking date. Format as YYYY-MM-DD. Defaults to 42 days from now.' ),
					'status'      => array(
						'type'        => 'string',
						'description' => 'One status for all the generated bookings. Defaults to a weighted mix.',
						'enum'        => array( 'unpaid', 'pending-confirmation', 'confirmed', 'paid', 'cancelled', 'complete' ),
					),
					'product-id'  => array(
						'type'        => 'integer',
						'description' => 'ID of the bookable product to generate bookings for. Defaults to a random pick from the available bookable products.',
						'minimum'     => 1,
					),
					'with-orders' => array(
						'type'        => 'boolean',
						'description' => 'Create an order for each booking. Defaults to true.',
					),
				),
			);
		}

		return $generators;
	}

	/**
	 * Get the name of the input property for an arg.
	 *
	 * Args are named like the options of the WP-CLI commands, mostly with hyphens. Input properties use underscores, like those of other abilities.
	 *
	 * @param string $arg The name of the arg.
	 *
	 * @return string
	 */
	protected static function get_property_name( string $arg ) {
		return str_replace( '-', '_', $arg );
	}

	/**
	 * Get the input schema of the ability for a generator.
	 *
	 * @param string $generator_slug The slug identifier of the generator.
	 * @param array  $generator      The generator definition, as returned by get_generators().
	 *
	 * @return array
	 */
	protected static function get_input_schema( string $generator_slug, array $generator ) {
		$properties = array(
			'amount' => array(
				'type'        => 'integer',
				'description' => "The number of {$generator_slug} to generate.",
				'default'     => self::DEFAULT_AMOUNT,
				'minimum'     => 1,
				'maximum'     => Generator\Generator::MAX_BATCH_SIZE,
			),
		);

		foreach ( $generator['properties'] as $arg => $property ) {
			$properties[ self::get_property_name( $arg ) ] = $property;
		}

		$schema = array(
			'type'                 => 'object',
			'properties'           => $properties,
			'additionalProperties' => false,
		);

		if ( empty( $generator['required'] ) ) {
			// Lets the ability run without any input.
			$schema['default'] = array();
		} else {
			$schema['required'] = array_map( array( __CLASS__, 'get_property_name' ), $generator['required'] );
		}

		return $schema;
	}

	/**
	 * Get the output schema shared by all generator abilities.
	 *
	 * @return array
	 */
	protected static function get_output_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'generator' => array(
					'type'        => 'string',
					'description' => 'The generator that was used.',
				),
				'requested' => array(
					'type'        => 'integer',
					'description' => 'The number of objects that were requested.',
				),
				'generated' => array(
					'type'        => 'integer',
					'description' => 'The number of objects that were generated.',
				),
				'ids'       => array(
					'type'        => 'array',
					'description' => 'The IDs of the generated objects.',
					'items'       => array( 'type' => 'integer' ),
				),
			),
			'required'   => array( 'generator', 'requested', 'generated', 'ids' ),
		);
	}
}
