<?php
/**
 * Booking data generation.
 *
 * @package SmoothGenerator\Classes
 */

namespace WC\SmoothGenerator\Generator;

/**
 * Booking data generator.
 *
 * Requires the WooCommerce Bookings extension to be active.
 */
class Booking extends Generator {

	/**
	 * Number of random slots to try for a booking before giving up.
	 */
	const MAX_SLOT_ATTEMPTS = 10;

	/**
	 * Cache of bookable product IDs to avoid repeated queries.
	 *
	 * @var array
	 */
	private static $bookable_product_ids = array();

	/**
	 * Cache of customer IDs.
	 *
	 * @var array
	 */
	private static $customer_ids = array();

	/**
	 * Check whether WooCommerce Bookings is active.
	 *
	 * This is the canonical check used across all generators and admin UI.
	 *
	 * @return bool
	 */
	public static function is_bookings_active() {
		return class_exists( 'WC_Bookings' ) || function_exists( 'create_wc_booking' );
	}

	/**
	 * Check whether the experimental Bookings product types are available.
	 *
	 * The bookable-service and bookable-event types require WC_BOOKINGS_EXPERIMENTAL_ENABLED.
	 *
	 * @return bool
	 */
	public static function is_bookings_experimental_active() {
		return self::is_bookings_active() && class_exists( 'WC_Product_Bookable_Service' );
	}

	/**
	 * Check that WooCommerce Bookings is active, returning WP_Error if not.
	 *
	 * @return true|\WP_Error
	 */
	private static function check_dependencies() {
		if ( ! self::is_bookings_active() ) {
			return new \WP_Error(
				'smoothgenerator_missing_bookings',
				'WooCommerce Bookings extension is not installed or active. Please install and activate it before generating bookings.'
			);
		}

		return true;
	}

	/**
	 * Return a new booking.
	 *
	 * @param bool  $save       Save the object before returning or not.
	 * @param array $assoc_args Arguments passed via the CLI for additional customization.
	 *
	 * @return int|array|false|\WP_Error Booking ID when $save is true, unsaved booking data array when $save is false, false when none of the tried slots was available, or WP_Error on failure.
	 */
	public static function generate( $save = true, array $assoc_args = array() ) {
		$check = self::check_dependencies();
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		parent::maybe_initialize_generators();

		$args = wp_parse_args(
			$assoc_args,
			array(
				'product-id'  => 0,
				'date-start'  => gmdate( 'Y-m-d', strtotime( '-14 days' ) ),
				'date-end'    => gmdate( 'Y-m-d', strtotime( '+42 days' ) ),
				'status'      => '',
				'with-orders' => true,
			)
		);

		// Check the requested product, or that there are bookable products to pick from.
		$product_id = absint( $args['product-id'] );

		if ( $product_id ) {
			$product = wc_get_product( $product_id );
			if ( ! $product || ! $product->is_type( 'booking' ) ) {
				return new \WP_Error(
					'smoothgenerator_invalid_product',
					sprintf( 'Product ID %d is not a valid bookable product.', $product_id )
				);
			}
		} else {
			$random_product_id = self::get_random_bookable_product_id();
			if ( is_wp_error( $random_product_id ) ) {
				return $random_product_id;
			}
		}

		// Get a customer.
		$customer_id = self::get_random_customer_id();

		// Determine status.
		$status = ! empty( $args['status'] ) ? $args['status'] : self::get_random_status();

		$booking = false;

		// A random slot can be taken or closed by the product's availability rules, so try several.
		for ( $attempt = 0; $attempt < self::MAX_SLOT_ATTEMPTS && ! $booking; $attempt++ ) {
			if ( ! $product_id ) {
				$product = wc_get_product( self::get_random_bookable_product_id() );
			}

			$booking_data = self::get_random_booking_data( $product, $customer_id, $args );

			if ( ! $booking_data ) {
				continue;
			}

			if ( ! $save ) {
				return $booking_data;
			}

			$booking = self::create_booking( $booking_data, $status );
		}

		// No slot was available. Going on would save an empty booking and its order.
		if ( ! $booking ) {
			return false;
		}

		$booking_id = is_object( $booking ) ? $booking->get_id() : $booking;

		// Create an associated order if requested.
		if ( ! empty( $args['with-orders'] ) && 'cancelled' !== $status ) {
			$booking_object = is_object( $booking ) ? $booking : get_wc_booking( $booking_id );
			if ( is_object( $booking_object ) ) {
				self::create_associated_order( $booking_object, $product, $customer_id, $status );
			}
		}

		/**
		 * Action: Booking generator returned a new booking.
		 *
		 * @since 1.4.0
		 *
		 * @param int $booking_id The ID of the generated booking.
		 */
		do_action( 'smoothgenerator_booking_generated', $booking_id );

		return $booking_id;
	}

	/**
	 * Create multiple bookings.
	 *
	 * @param int   $amount The number of bookings to create.
	 * @param array $args   Additional args for booking creation.
	 *
	 * @return array|\WP_Error Booking IDs, with false in place of each booking that couldn't be created.
	 */
	public static function batch( $amount, array $args = array() ) {
		$check = self::check_dependencies();
		if ( is_wp_error( $check ) ) {
			return $check;
		}

		$amount = self::validate_batch_amount( $amount );
		if ( is_wp_error( $amount ) ) {
			return $amount;
		}

		$booking_ids = array();

		for ( $i = 1; $i <= $amount; $i++ ) {
			$result = self::generate( true, $args );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$booking_ids[] = $result;
		}

		return $booking_ids;
	}

	/**
	 * Get a random bookable product ID.
	 *
	 * @return int|\WP_Error Product ID on success, or WP_Error if no bookable products exist.
	 */
	private static function get_random_bookable_product_id() {
		if ( empty( self::$bookable_product_ids ) ) {
			$existing = wc_get_products(
				array(
					'type'   => 'booking',
					'status' => 'publish',
					'limit'  => 50,
					'return' => 'ids',
				)
			);

			if ( empty( $existing ) ) {
				return new \WP_Error(
					'smoothgenerator_no_bookable_products',
					"No bookable products found. Create at least one bookable product before generating bookings. Example:\n\n    wp wc generate products 5 --type=booking"
				);
			}

			self::$bookable_product_ids = $existing;
		}

		return self::$bookable_product_ids[ array_rand( self::$bookable_product_ids ) ];
	}

	/**
	 * Get a random customer ID, using existing customers or creating one.
	 *
	 * @return int WordPress user ID.
	 */
	private static function get_random_customer_id() {
		if ( empty( self::$customer_ids ) ) {
			$customers = get_users(
				array(
					'role'    => 'customer',
					'fields'  => 'ID',
					'number'  => 50,
					'orderby' => 'rand',
				)
			);

			if ( ! empty( $customers ) ) {
				self::$customer_ids = $customers;
			}
		}

		if ( ! empty( self::$customer_ids ) ) {
			return (int) self::$customer_ids[ array_rand( self::$customer_ids ) ];
		}

		// Create a new customer.
		$customer = Customer::generate( true );
		if ( is_wp_error( $customer ) ) {
			return 0;
		}

		$customer_id          = $customer->get_id();
		self::$customer_ids[] = $customer_id;

		return $customer_id;
	}

	/**
	 * Build the data of a booking in a random slot of a product.
	 *
	 * @param \WC_Product_Booking $product     The bookable product.
	 * @param int                 $customer_id The customer user ID.
	 * @param array               $args        Generator args, with 'date-start' and 'date-end'.
	 *
	 * @return array|null Booking data, or null if the product has no block on the random day.
	 */
	private static function get_random_booking_data( $product, $customer_id, array $args ) {
		$booking_data = array(
			'product_id' => $product->get_id(),
			'user_id'    => $customer_id,
		);

		// Add person counts if the product supports them.
		if ( method_exists( $product, 'get_has_persons' ) && $product->get_has_persons() ) {
			$min_persons             = max( 1, $product->get_min_persons() );
			$max_persons             = max( $min_persons, $product->get_max_persons() );
			$booking_data['persons'] = wp_rand( $min_persons, $max_persons );
		}

		// Add resource if the product has resources.
		if ( method_exists( $product, 'get_has_resources' ) && $product->get_has_resources() ) {
			$resource_ids = $product->get_resource_ids();
			if ( ! empty( $resource_ids ) ) {
				$booking_data['resource_id'] = $resource_ids[ array_rand( $resource_ids ) ];
			}
		}

		$dates = self::get_random_booking_dates( $product, $args['date-start'], $args['date-end'], $booking_data['resource_id'] ?? 0 );

		if ( ! $dates ) {
			return null;
		}

		$booking_data['start_date'] = $dates['start'];
		$booking_data['end_date']   = $dates['end'];
		$booking_data['all_day']    = $dates['all_day'];

		return $booking_data;
	}

	/**
	 * Save a booking, checking availability through WooCommerce Bookings for slots from today on.
	 *
	 * Bookings never finds a day before today available, so a past booking is saved without the check,
	 * the way a booking can be moved into the past in wp-admin.
	 *
	 * @param array  $booking_data Booking data, as built by get_random_booking_data().
	 * @param string $status       The booking status.
	 *
	 * @return \WC_Booking|false The booking, or false if the slot isn't available.
	 */
	private static function create_booking( array $booking_data, $status ) {
		if ( $booking_data['start_date'] >= self::get_today() ) {
			return create_wc_booking( $booking_data['product_id'], $booking_data, $status, true );
		}

		$booking = get_wc_booking( $booking_data );

		if ( $booking ) {
			$booking->create( $status );
		}

		return $booking;
	}

	/**
	 * Pick a random booking slot that lines up with the product's blocks.
	 *
	 * @param \WC_Product_Booking $product     The bookable product.
	 * @param string              $date_start  Lower bound date string (Y-m-d).
	 * @param string              $date_end    Upper bound date string (Y-m-d).
	 * @param int                 $resource_id The resource to book, or 0.
	 *
	 * @return array|null Array with 'start' and 'end' as timestamps and 'all_day', or null if the product has no block on the random day.
	 */
	private static function get_random_booking_dates( $product, $date_start, $date_end, $resource_id = 0 ) {
		$start_bound = strtotime( $date_start );
		$end_bound   = strtotime( $date_end );

		if ( ! $start_bound || ! $end_bound || $start_bound >= $end_bound ) {
			$start_bound = strtotime( '-14 days' );
			$end_bound   = strtotime( '+42 days' );
		}

		// Treat date-end as inclusive of the full day so random day selection can land on that date.
		$end_bound += DAY_IN_SECONDS - 1;

		$day = strtotime( 'midnight', wp_rand( $start_bound, $end_bound ) );

		// Let Bookings lay out the day's blocks from the product's duration, first block time and availability rules.
		// From today on, it also leaves out hour and minute blocks that have started or fall outside the product's booking window.
		$blocks = array_keys( $product->get_blocks_in_range( $day, $day + DAY_IN_SECONDS - 1, array(), $resource_id, array(), $day < self::get_today() ) );

		// A month block starts on the 1st, which can fall before the range.
		$range_start = strtotime( 'midnight', $start_bound );
		$blocks      = array_filter(
			$blocks,
			function ( $block ) use ( $range_start ) {
				return $block >= $range_start;
			}
		);

		// Prefer blocks that start within business hours, 8 AM to 6 PM.
		$business_blocks = array_filter(
			$blocks,
			function ( $block ) {
				$hour = (int) gmdate( 'G', $block );
				return $hour >= 8 && $hour < 18;
			}
		);

		if ( $business_blocks ) {
			$blocks = $business_blocks;
		}

		if ( ! $blocks ) {
			return null;
		}

		$start_timestamp = $blocks[ array_rand( $blocks ) ];
		$duration        = max( 1, $product->get_duration() );
		$duration_unit   = $product->get_duration_unit();

		// Like the Bookings booking form, book whole days and months as all-day bookings that end a second before the next block.
		$all_day = in_array( $duration_unit, array( 'day', 'month' ), true );

		return array(
			'start'   => $start_timestamp,
			'end'     => strtotime( "+{$duration} {$duration_unit}" . ( $all_day ? ' -1 second' : '' ), $start_timestamp ),
			'all_day' => $all_day,
		);
	}

	/**
	 * Get the start of today, as a timestamp of the site's local time like the ones Bookings stores.
	 *
	 * @return int
	 */
	private static function get_today() {
		return strtotime( 'midnight', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
	}

	/**
	 * Get a random booking status using weighted distribution.
	 *
	 * @return string Booking status slug.
	 */
	private static function get_random_status() {
		return self::random_weighted_element(
			array(
				'paid'                 => 35,
				'confirmed'            => 25,
				'complete'             => 20,
				'unpaid'               => 10,
				'pending-confirmation' => 5,
				'cancelled'            => 5,
			)
		);
	}

	/**
	 * Create an associated WooCommerce order for a booking.
	 *
	 * @param \WC_Booking         $booking     The booking object.
	 * @param \WC_Product_Booking $product     The bookable product.
	 * @param int                 $customer_id The customer user ID.
	 * @param string              $status      The booking status.
	 *
	 * @return int|null Order ID on success, null on failure.
	 */
	private static function create_associated_order( $booking, $product, $customer_id, $status ) {
		if ( ! is_object( $booking ) ) {
			return null;
		}

		$order = wc_create_order(
			array(
				'customer_id' => $customer_id,
				'status'      => self::map_booking_status_to_order_status( $status ),
			)
		);

		if ( is_wp_error( $order ) ) {
			return null;
		}

		// Add the booking product as a line item.
		$cost = $booking->get_cost();
		if ( ! $cost ) {
			$cost = $product->get_price();
		}

		$item = new \WC_Order_Item_Product();
		$item->set_product( $product );
		$item->set_quantity( 1 );
		$item->set_subtotal( $cost );
		$item->set_total( $cost );
		$order->add_item( $item );

		$order->calculate_totals( false );
		$order->save();

		// Link the booking to the order.
		$booking->set_order_id( $order->get_id() );
		$booking->save();

		return $order->get_id();
	}

	/**
	 * Map a booking status to an appropriate WooCommerce order status.
	 *
	 * @param string $booking_status The booking status.
	 *
	 * @return string WooCommerce order status.
	 */
	private static function map_booking_status_to_order_status( $booking_status ) {
		$map = array(
			'paid'                 => 'completed',
			'confirmed'            => 'processing',
			'complete'             => 'completed',
			'unpaid'               => 'pending',
			'pending-confirmation' => 'on-hold',
			'cancelled'            => 'cancelled',
		);

		return isset( $map[ $booking_status ] ) ? $map[ $booking_status ] : 'processing';
	}
}
